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
 * Pesan WhatsApp berisi ajakan memakai portal (template Meta berisi tombol Panduan dan Buka Aplikasi).
 * Saat ini hanya tes kirim ke satu nomor.
 */
class InfoAksesController extends Controller
{
    private const JENIS_LOG = 'tes_info_akses';

    public function index(WhatsAppClient $wa): View
    {
        $template = config('whatsapp.template_info_akses');

        return view('akademik.info-akses.index', [
            'template' => $template,
            'info' => $wa->infoTemplate($template),
            'waSiap' => $wa->aktif($template),
            'modeUji' => $wa->modeUji(),
        ]);
    }

    public function tes(Request $request, WhatsAppClient $wa): RedirectResponse
    {
        $d = $request->validate([
            'nomor' => ['required', 'string', 'max:30'],
            'nama' => ['required', 'string', 'max:100'],
            'nim' => ['required', 'string', 'max:20'],
            'prodi' => ['required', 'string', 'max:100'],
        ], [], ['nomor' => 'nomor WhatsApp', 'nama' => 'nama mahasiswa', 'nim' => 'NIM', 'prodi' => 'program studi']);

        $template = config('whatsapp.template_info_akses');
        if (! $wa->aktif($template)) {
            throw ValidationException::withMessages(['nomor' => 'WhatsApp belum dikonfigurasi (WA_TOKEN dan WA_PHONE_NUMBER_ID di .env).']);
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

        // Nama variabel mengikuti template yang disetujui Meta: {{name}}, {{nim}}, {{prodi}}.
        $variabel = ['name' => $d['nama'], 'nim' => $d['nim'], 'prodi' => $d['prodi']];

        try {
            $respons = $wa->kirimTemplate($normal, $template, $variabel);
            $status = 'terkirim';
        } catch (PengirimanDiblokir $e) {
            [$status, $respons] = ['diblokir', $e->getMessage()];
        } catch (\RuntimeException $e) {
            [$status, $respons] = ['gagal', $e->getMessage()];
        }

        DB::table('whatsapp_logs')->insert([
            'jenis' => self::JENIS_LOG,
            'nim' => $d['nim'],
            'nama_mahasiswa' => $d['nama'],
            'tipe' => 'tes',
            'nama_penerima' => $request->user()->name,
            'no_hp' => $normal,
            'template' => $template,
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
