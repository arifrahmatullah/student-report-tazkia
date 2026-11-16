<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KartuIbadahTest extends TestCase
{
    use RefreshDatabase;

    private const NIM = '2510101078';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'siakad.api_key' => 'kunci-uji', 'siakad.base_url' => 'https://siakad.test',
            'madani.api_token' => 'token-madani-uji', 'madani.base_url' => 'https://madani.test',
        ]);
        foreach (['admin', 'akademik', 'orangtua'] as $r) {
            Role::findOrCreate($r);
        }
    }

    private function ortuDenganAnak(): User
    {
        $u = User::factory()->create()->assignRole('orangtua');
        $u->anak()->create(['nim' => self::NIM, 'nama_mahasiswa' => 'Wildan']);

        return $u;
    }

    private function fakeSiakad(array $tambahan = []): void
    {
        Http::fake($tambahan + [
            'siakad.test/*' => Http::response(['nim' => self::NIM, 'nama' => 'Wildan', 'ipk' => 3.3, 'totalSks' => 39, 'status' => 'AKTIF']),
        ]);
    }

    private function dataMadani(): array
    {
        return ['data' => [
            'nim' => self::NIM, 'status' => 'aktif', 'program' => 'Reguler',
            'periode' => ['nama' => 'Ganjil 2026/2027', 'tanggal_mulai' => '2026-08-24', 'tanggal_selesai' => '2027-01-31', 'aktif' => true],
            'ibadah' => ['shalat_persen' => 92, 'subuh_persen' => 85, 'tahsin_persen' => 100, 'talim_persen' => 55, 'skor' => 91, 'grade' => 'A', 'lulus' => true, 'ambang_lulus' => 80],
            'pekan' => [['mulai' => '2026-10-19', 'selesai' => '2026-10-25', 'shalat_persen' => 90, 'tahsin_persen' => 100, 'talim_persen' => 75]],
            'hafalan' => ['juz_setoran' => 3, 'juz_mutqin' => 2, 'jumlah_setoran' => 41, 'setoran_terakhir' => ['juz' => 3, 'surat' => 'Ali Imran', 'ayat_dari' => 1, 'ayat_sampai' => 20, 'tanggal' => '2026-10-26']],
            'ujian_tahfidz' => [['target' => 'Juz 1', 'status' => 'lulus', 'nilai' => 88, 'predikat' => 'Mumtaz', 'tanggal' => '2026-09-14']],
        ]];
    }

    public function test_peserta_matrikulasi_melihat_kartu_ibadah_dan_hafalan(): void
    {
        $this->fakeSiakad(['madani.test/*' => Http::response($this->dataMadani())]);

        $this->actingAs($this->ortuDenganAnak())->get('/orangtua/anak/'.self::NIM)
            ->assertOk()
            ->assertSee('Ibadah dan hafalan')
            ->assertSee('92%')
            ->assertSee('91 · A')
            ->assertSee('Memenuhi ambang')
            ->assertSee('Ali Imran 1–20')
            ->assertSee('Juz 1');

        Http::assertSent(fn ($r) => str_contains($r->url(), 'madani.test/api/ortu/v1/mahasiswa/'.self::NIM.'/ibadah') && $r->hasHeader('Authorization', 'Bearer token-madani-uji'));
    }

    public function test_bukan_peserta_matrikulasi_kartu_disembunyikan_dan_404_disimpan_sementara(): void
    {
        $this->fakeSiakad(['madani.test/*' => Http::response(['message' => 'tidak ada'], 404)]);
        $u = $this->ortuDenganAnak();

        $this->actingAs($u)->get('/orangtua/anak/'.self::NIM)->assertOk()->assertDontSee('Ibadah dan hafalan');
        $this->actingAs($u)->get('/orangtua/anak/'.self::NIM)->assertOk()->assertDontSee('Ibadah dan hafalan');

        // Dua kali buka halaman, tetapi MADANI hanya ditanya sekali (jawaban 404 disimpan sementara).
        $this->assertCount(1, Http::recorded(fn ($r) => str_contains($r->url(), 'madani.test')));
    }

    public function test_madani_gagal_halaman_tetap_tampil_dengan_pesan_belum_tersedia(): void
    {
        $this->fakeSiakad(['madani.test/*' => Http::response(['message' => 'galat'], 500)]);

        $this->actingAs($this->ortuDenganAnak())->get('/orangtua/anak/'.self::NIM)
            ->assertOk()
            ->assertSee('3,30')
            ->assertSee('Ibadah dan hafalan')
            ->assertSee('Data ibadah belum tersedia saat ini.');
    }

    public function test_tanpa_token_madani_tidak_ada_panggilan_dan_kartu_tidak_tampil(): void
    {
        config(['madani.api_token' => null]);
        $this->fakeSiakad();

        $this->actingAs($this->ortuDenganAnak())->get('/orangtua/anak/'.self::NIM)->assertOk()->assertDontSee('Ibadah dan hafalan');

        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'madani.test'));
    }
}
