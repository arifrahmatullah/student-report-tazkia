<?php

namespace App\Http\Controllers\Akademik;

use App\Http\Controllers\Controller;
use App\Services\WhatsApp\PengirimanDiblokir;
use App\Services\WhatsApp\WhatsAppClient;
use App\Support\NomorHp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Kirim template WhatsApp pilihan (daftarnya diambil dari Meta). Saat ini hanya tes kirim ke satu nomor.
 */
class InfoAksesController extends Controller
{
    private const JENIS_LOG = 'tes_info_akses';

    /** Isian awal untuk variabel yang umum. */
    private const CONTOH = ['name' => 'Nama Mahasiswa', 'nama' => 'Nama Mahasiswa', 'nim' => '12345678', 'prodi' => 'Akuntansi Syariah'];

    public function index(Request $request, WhatsAppClient $wa): View
    {
        $daftar = collect($wa->daftarTemplate());
        $pilihan = (string) $request->query('template', config('whatsapp.template_info_akses'));
        $dipilih = $daftar->firstWhere('nama', $pilihan) ?? $daftar->first();

        return view('akademik.info-akses.index', [
            'daftar' => $daftar,
            'dipilih' => $dipilih,
            'contoh' => self::CONTOH,
            'waSiap' => $dipilih !== null && $wa->aktif($dipilih['nama']),
            'modeUji' => $wa->modeUji(),
        ]);
    }

    public function tes(Request $request, WhatsAppClient $wa): RedirectResponse
    {
        $d = $request->validate([
            'nomor' => ['required', 'string', 'max:30'],
            'template' => ['required', 'string', 'max:200'],
            'var' => ['nullable', 'array'],
        ], [], ['nomor' => 'nomor WhatsApp']);

        $template = collect($wa->daftarTemplate())->firstWhere('nama', $d['template']);
        if (! $template || ! $wa->aktif($template['nama'])) {
            throw ValidationException::withMessages(['nomor' => 'Template tidak tersedia, atau WhatsApp belum dikonfigurasi.']);
        }

        // Hanya variabel milik template yang diteruskan, dalam urutan template.
        $variabel = [];
        foreach ($template['variabel'] as $kunci) {
            $nilai = trim((string) ($d['var'][$kunci] ?? ''));
            if ($nilai === '' || mb_strlen($nilai) > 200 || preg_match('/[\r\n\t]/', $nilai)) {
                throw ValidationException::withMessages(["var.{$kunci}" => 'Wajib diisi, satu baris, maksimal 200 karakter.']);
            }
            $variabel[$kunci] = $nilai;
        }

        $normal = NomorHp::normalisasi($d['nomor']);
        if ($normal === null) {
            throw ValidationException::withMessages(['nomor' => 'Isi satu nomor HP Indonesia yang valid.']);
        }

        $kunci = 'tes-info-akses:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($kunci, 10)) {
            throw ValidationException::withMessages(['nomor' => 'Terlalu banyak tes kirim. Coba lagi dalam '.ceil(RateLimiter::availableIn($kunci) / 60).' menit.']);
        }
        RateLimiter::hit($kunci, 3600);

        try {
            $respons = $wa->kirimTemplate($normal, $template['nama'], $variabel, $template['bahasa']);
            $status = 'terkirim';
        } catch (PengirimanDiblokir $e) {
            [$status, $respons] = ['diblokir', $e->getMessage()];
        } catch (\RuntimeException $e) {
            [$status, $respons] = ['gagal', $e->getMessage()];
        }

        $nama = $variabel['name'] ?? $variabel['nama'] ?? null;
        DB::table('whatsapp_logs')->insert([
            'jenis' => self::JENIS_LOG,
            'nim' => isset($variabel['nim']) ? mb_substr($variabel['nim'], 0, 20) : null,
            'nama_mahasiswa' => $nama,
            'tipe' => 'tes',
            'nama_penerima' => $request->user()->name,
            'no_hp' => $normal,
            'template' => $template['nama'],
            'parameter' => json_encode($variabel, JSON_UNESCAPED_UNICODE),
            'status' => $status,
            'respons' => $respons,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->withInput()->with('hasil_tes', [
            'nomor' => $normal, 'status' => $status, 'keterangan' => $status === 'terkirim' ? 'Diterima WhatsApp. Cek pesannya di HP tujuan.' : $respons,
        ]);
    }
}
