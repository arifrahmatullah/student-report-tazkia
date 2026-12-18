<?php

namespace App\Http\Controllers\Akademik;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Pesan\Jenjang;
use App\Services\Pesan\ReminderKrs;
use App\Services\Siakad\SiakadClient;
use App\Services\Siakad\SiakadException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Mahasiswa aktif yang belum punya nomor HP orang tua/wali di SIAKAD, untuk dilengkapi bagian akademik.
 * Daftar mahasiswa tampil dulu; nomornya diperiksa bertahap dari halaman karena SIAKAD hanya menyediakan
 * kontak per mahasiswa dan menolak panggilan paralel.
 */
class NomorOrtuController extends Controller
{
    public function index(Request $request, SiakadClient $siakad): View
    {
        $filter = $request->validate([
            'jenjang' => ['nullable', Rule::in(Jenjang::DAFTAR)],
            'angkatan' => ['nullable', 'integer', 'between:1,2100'],
            'prodi_id' => ['nullable', 'string', 'max:64'],
        ]);
        $data = ['gagal' => false, 'prodi' => collect(), 'daftar' => collect(), 'jenjang' => $filter['jenjang'] ?? 'S1',
            'angkatan' => null, 'prodiId' => $filter['prodi_id'] ?? null,
            // Hanya admin yang bisa membuka detail mahasiswa.
            'urlDetail' => $request->user()->hasRole(User::ROLE_ADMIN) ? url('admin/mahasiswa') : null];

        try {
            // Bawaan: angkatan tahun akademik berjalan.
            $tahunIni = Jenjang::tahunMinimal($siakad->tahunAkademikAktif()) + (int) config('pesan.tahun_ke_belakang');
            $data['angkatan'] = Jenjang::normalisasiAngkatan((int) ($filter['angkatan'] ?? $tahunIni), $data['jenjang']);

            $prodi = collect($siakad->prodi());
            $data['prodi'] = $prodi->sortBy('nama')->values();
            $nama = $prodi->pluck('nama', 'id');
            $peta = Jenjang::peta($siakad);

            $data['daftar'] = collect($siakad->mahasiswaList(array_filter([
                'angkatan' => $data['angkatan'], 'prodiId' => $data['prodiId'], 'status' => 'AKTIF',
            ])))
                ->filter(fn ($m) => ($m['status'] ?? null) === 'AKTIF' && ($peta[$m['prodiId'] ?? ''] ?? null) === $data['jenjang'])
                ->map(fn ($m) => ['nim' => (string) $m['nim'], 'nama' => $m['nama'] ?? '', 'prodi' => $nama[$m['prodiId'] ?? ''] ?? '-'])
                ->sortBy([['prodi', 'asc'], ['nama', 'asc']])->values();
        } catch (SiakadException) {
            $data['gagal'] = true;
        }

        return view('akademik.nomor-ortu.index', $data);
    }

    /** Per NIM: apakah ada nomor orang tua/wali yang valid, dan nomor mahasiswanya (untuk ditindaklanjuti). */
    public function periksa(Request $request, SiakadClient $siakad): JsonResponse
    {
        $d = $request->validate(['nim' => ['required', 'array', 'max:25'], 'nim.*' => ['string', 'regex:/^[0-9]{4,20}$/']]);

        $hasil = [];
        foreach ($d['nim'] as $nim) {
            try {
                $k = $siakad->orangTua($nim);
            } catch (SiakadException $e) {
                if (! $e->isNotFound()) {
                    $hasil[$nim] = ['galat' => true];

                    continue;
                }
                $k = [];
            }
            $mhs = ReminderKrs::nomorMahasiswa($k);
            $hasil[$nim] = ['galat' => false, 'ada' => ReminderKrs::pilihKontak($k) !== null, 'hp' => $mhs['ada'] ? $mhs['nomor'] : null];
            foreach (ReminderKrs::URUTAN as $peran) {
                $o = is_array($k[$peran] ?? null) ? $k[$peran] : [];
                $n = ReminderKrs::nomorLokal($o['noHp'] ?? null);
                // Nomor yang tidak valid tetap dikirim mentah supaya staf bisa melihat apa yang perlu dibetulkan.
                $hasil[$nim][$peran] = ['nama' => $o['nama'] ?? null, 'hp' => $n['nomor'] ?? null, 'mentah' => $n['mentah'] ?? null];
            }
        }

        return response()->json($hasil);
    }
}
