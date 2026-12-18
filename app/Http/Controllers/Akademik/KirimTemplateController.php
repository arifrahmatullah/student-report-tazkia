<?php

namespace App\Http\Controllers\Akademik;

use App\Http\Controllers\Controller;
use App\Jobs\KirimWaPesanJob;
use App\Models\Pesan;
use App\Services\Pesan\Jenjang;
use App\Services\Pesan\ReminderKrs;
use App\Services\Siakad\SiakadClient;
use App\Services\Siakad\SiakadException;
use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Kirim satu template WhatsApp ke orang tua mahasiswa aktif satu angkatan. Variabel data diri diisi
 * per mahasiswa; variabel lain diisi staf dan sama untuk semua penerima.
 */
class KirimTemplateController extends Controller
{
    public const OTOMATIS = ['name', 'nama', 'nim', 'prodi'];

    /**
     * Pilihan penerima: kunci => [label, peran orang tua yang dikirimi, ikut ke mahasiswa].
     * 'satu_ortu' = perilaku lama: satu kontak per mahasiswa (ayah, lalu ibu, lalu wali yang pertama bernomor valid).
     */
    public const TUJUAN = [
        'satu_ortu' => ['Satu orang tua (ayah, bila tidak ada ibu, lalu wali)', null, false],
        'ayah' => ['Ayah saja', ['ayah'], false],
        'ibu' => ['Ibu saja', ['ibu'], false],
        'mahasiswa' => ['Mahasiswa saja', [], true],
        'ayah_ibu' => ['Ayah dan ibu', ['ayah', 'ibu'], false],
        'semua' => ['Ayah, ibu, dan mahasiswa', ['ayah', 'ibu'], true],
    ];

    private const MAKS_MAHASISWA = 1000;

    public function index(Request $request, SiakadClient $siakad, WhatsAppClient $wa): View
    {
        $f = $request->validate($this->aturanSaringan());
        $daftarTemplate = collect($wa->daftarTemplate());
        $dipilih = $daftarTemplate->firstWhere('nama', (string) ($f['template'] ?? config('whatsapp.template_info_akses'))) ?? $daftarTemplate->first();

        $data = ['daftarTemplate' => $daftarTemplate, 'dipilih' => $dipilih, 'jenjang' => $f['jenjang'] ?? 'S1',
            'angkatan' => $f['angkatan'] ?? null, 'prodiId' => $f['prodi_id'] ?? null, 'prodi' => collect(), 'penerima' => null,
            'bawaan' => [], 'gagal' => false, 'otomatis' => self::OTOMATIS, 'modeUji' => $wa->modeUji(), 'tujuan' => self::TUJUAN,
            'waSiap' => $dipilih !== null && $wa->aktif($dipilih['nama'])];

        try {
            $data['prodi'] = collect($siakad->prodi())->sortBy('nama')->values();
            $ta = $siakad->tahunAkademikAktif();
            $data['bawaan'] = $ta ? ReminderKrs::parameter($ta) : [];
            if ($data['angkatan'] !== null) {
                $data['penerima'] = $this->penerima($siakad, $data['jenjang'], (int) $data['angkatan'], $data['prodiId']);
            }
        } catch (SiakadException) {
            $data['gagal'] = true;
        }

        return view('akademik.kirim-template.index', $data);
    }

    public function kirim(Request $request, SiakadClient $siakad, WhatsAppClient $wa): RedirectResponse
    {
        $d = $request->validate([
            'template' => ['required', 'string', 'max:200'],
            'angkatan' => ['required', 'integer', 'between:1,2100'],
            'jumlah' => ['required', 'integer'],
            'setuju' => ['accepted'],
            'tujuan' => ['required', Rule::in(array_keys(self::TUJUAN))],
            'var' => ['nullable', 'array'],
        ] + $this->aturanSaringan(), ['setuju.accepted' => 'Centang persetujuan sebelum mengirim.']);

        $template = collect($wa->daftarTemplate())->firstWhere('nama', $d['template']);
        if (! $template || ! $wa->aktif($template['nama'])) {
            $this->tolak('Template tidak tersedia, atau WhatsApp belum dikonfigurasi.');
        }
        $mode = $wa->modeUji();
        if ($mode['terbatas'] && $mode['nomor'] === []) {
            $this->tolak($wa->alasanDiblokir());
        }

        $tetap = [];
        foreach (array_diff($template['variabel'], self::OTOMATIS) as $kunci) {
            $nilai = trim((string) ($d['var'][$kunci] ?? ''));
            if ($nilai === '' || mb_strlen($nilai) > 200 || preg_match('/[\r\n\t]/', $nilai)) {
                $this->tolak("Variabel {$kunci} wajib diisi, satu baris, maksimal 200 karakter.");
            }
            $tetap[$kunci] = $nilai;
        }

        $jenjang = $d['jenjang'] ?? 'S1';
        $angkatan = Jenjang::normalisasiAngkatan((int) $d['angkatan'], $jenjang);
        try {
            $daftar = $this->penerima($siakad, $jenjang, $angkatan, $d['prodi_id'] ?? null);
        } catch (SiakadException) {
            $this->tolak('SIAKAD tidak dapat dihubungi. Coba lagi beberapa saat.');
        }

        if ($daftar->isEmpty()) {
            $this->tolak('Tidak ada mahasiswa aktif untuk pilihan ini.');
        }
        if ($daftar->count() > self::MAKS_MAHASISWA) {
            $this->tolak('Penerima lebih dari '.self::MAKS_MAHASISWA.' mahasiswa. Persempit per program studi.');
        }
        if ($daftar->count() !== (int) $d['jumlah']) {
            $this->tolak("Daftar penerima berubah menjadi {$daftar->count()} mahasiswa. Periksa lagi, lalu kirim.");
        }

        // Cegah kiriman ganda (klik dua kali atau formulir dikirim ulang).
        if (! Cache::add('kirim-template:'.md5(implode('|', [$template['nama'], $jenjang, $angkatan, $d['prodi_id'] ?? '', $d['tujuan']])), 1, 600)) {
            $this->tolak('Template ini baru saja dikirim ke pilihan yang sama. Tunggu 10 menit bila memang ingin mengirim ulang.');
        }

        $isi = $template['isi'];
        foreach ($tetap as $kunci => $nilai) {
            $isi = str_replace('{{'.$kunci.'}}', $nilai, $isi);
        }

        $pesan = Pesan::create([
            'pengirim_id' => $request->user()->id,
            'jenis' => 'template',
            'judul' => 'WhatsApp: '.$template['nama'],
            'isi' => $isi,
            'target' => [
                'mode' => 'template',
                'label' => Jenjang::label($jenjang, $angkatan),
                'template' => ['nama' => $template['nama'], 'bahasa' => $template['bahasa'], 'variabel' => $template['variabel'], 'tetap' => $tetap],
                'tujuan' => $d['tujuan'],
                'tujuan_label' => self::TUJUAN[$d['tujuan']][0],
            ],
            'daftar_nim' => $daftar->all(),
            'jumlah_mahasiswa' => $daftar->count(),
            'ke_orangtua' => self::TUJUAN[$d['tujuan']][1] !== [],
            'ke_mahasiswa' => self::TUJUAN[$d['tujuan']][2],
            'kirim_wa' => true,
            'status' => 'diproses',
        ]);
        KirimWaPesanJob::dispatch($pesan->id);

        return redirect()->route('akademik.pesan.show', $pesan)->with('status', 'Pesan masuk antrean WhatsApp dan sedang dikirim di latar belakang.');
    }

    private function aturanSaringan(): array
    {
        return [
            'template' => ['nullable', 'string', 'max:200'],
            'jenjang' => ['nullable', Rule::in(Jenjang::DAFTAR)],
            'angkatan' => ['nullable', 'integer', 'between:1,2100'],
            'prodi_id' => ['nullable', 'string', 'max:64'],
        ];
    }

    private function tolak(string $pesan): never
    {
        throw ValidationException::withMessages(['kirim' => $pesan]);
    }

    /** @return Collection<int,array{nim:string,nama:string,prodi:string}> */
    private function penerima(SiakadClient $siakad, string $jenjang, int $angkatan, ?string $prodiId): Collection
    {
        $angkatan = Jenjang::normalisasiAngkatan($angkatan, $jenjang);
        $nama = collect($siakad->prodi())->pluck('nama', 'id');
        $peta = Jenjang::peta($siakad);

        return collect($siakad->mahasiswaList(array_filter(['angkatan' => $angkatan, 'prodiId' => $prodiId, 'status' => 'AKTIF'])))
            ->filter(fn ($m) => ($m['status'] ?? null) === 'AKTIF' && ($peta[$m['prodiId'] ?? ''] ?? null) === $jenjang)
            ->map(fn ($m) => ['nim' => (string) $m['nim'], 'nama' => (string) ($m['nama'] ?? ''), 'prodi' => (string) ($nama[$m['prodiId'] ?? ''] ?? '-')])
            ->sortBy('nama')->values();
    }
}
