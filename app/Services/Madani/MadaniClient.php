<?php

namespace App\Services\Madani;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Klien baca-saja untuk API ibadah & hafalan aplikasi matrikulasi MADANI (docs/api-ortu-ibadah.md di repo MADANI).
 * Bearer token hanya dari .env (MADANI_API_TOKEN).
 */
class MadaniClient
{
    private const BUKAN_PESERTA = 'bukan-peserta';

    public function aktif(): bool
    {
        return filled(config('madani.api_token'));
    }

    /**
     * Ibadah & hafalan satu mahasiswa. Null bila NIM bukan peserta matrikulasi (404).
     * Galat lain (koneksi, 401, 5xx) melempar MadaniException dan tidak di-cache.
     *
     * @return array<string,mixed>|null
     */
    public function ibadah(string $nim): ?array
    {
        $kunci = 'madani:ibadah:'.$nim;
        $tersimpan = Cache::get($kunci);
        if ($tersimpan !== null) {
            return $tersimpan === self::BUKAN_PESERTA ? null : $tersimpan;
        }

        try {
            $res = Http::baseUrl(rtrim(config('madani.base_url'), '/').'/api/ortu/v1')
                ->withToken((string) config('madani.api_token'))
                ->acceptJson()
                ->timeout(config('madani.timeout'))
                ->get("/mahasiswa/{$nim}/ibadah");
        } catch (ConnectionException $e) {
            throw new MadaniException('MADANI tidak dapat dihubungi.');
        }

        if ($res->status() === 404) {
            Cache::put($kunci, self::BUKAN_PESERTA, config('madani.ttl_bukan_peserta'));

            return null;
        }
        if ($res->failed()) {
            throw new MadaniException('Permintaan ke MADANI gagal.', $res->status());
        }

        $data = $res->json('data') ?? [];
        Cache::put($kunci, $data, config('madani.ttl'));

        return $data;
    }
}
