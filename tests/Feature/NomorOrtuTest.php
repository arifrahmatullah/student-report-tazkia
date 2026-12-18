<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NomorOrtuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['siakad.api_key' => 'kunci-uji', 'siakad.base_url' => 'https://siakad.test']);
        foreach (['admin', 'akademik', 'orangtua'] as $r) {
            Role::findOrCreate($r);
        }
    }

    private function pengguna(string $peran): User
    {
        return User::factory()->create()->assignRole($peran);
    }

    public function test_orang_tua_tidak_boleh_membuka_halaman_maupun_pemeriksaan(): void
    {
        $u = $this->pengguna('orangtua');

        $this->actingAs($u)->get('/akademik/nomor-ortu')->assertForbidden();
        $this->actingAs($u)->getJson('/akademik/nomor-ortu/periksa?nim[]=100001')->assertForbidden();
    }

    public function test_daftar_hanya_memuat_mahasiswa_aktif_jenjang_terpilih(): void
    {
        Http::fake([
            '*/tahun-akademik/aktif' => Http::response(['id' => 't1', 'nama' => 'Ganjil 2026/2027', 'tahun' => '2026/2027', 'semester' => 'GASAL']),
            '*/prodi' => Http::response([['id' => 'p1', 'nama' => 'Akuntansi Syariah', 'jenjang' => 'S1'], ['id' => 'p2', 'nama' => 'Magister Ekonomi', 'jenjang' => 'S2']]),
            '*/integrasi/mahasiswa?*' => Http::response(['totalPages' => 1, 'content' => [
                ['nim' => '100001', 'nama' => 'Ani Lestari', 'prodiId' => 'p1', 'status' => 'AKTIF'],
                ['nim' => '100002', 'nama' => 'Budi Cuti', 'prodiId' => 'p1', 'status' => 'CUTI'],
                ['nim' => '100003', 'nama' => 'Citra Magister', 'prodiId' => 'p2', 'status' => 'AKTIF'],
            ]]),
        ]);

        $this->actingAs($this->pengguna('akademik'))->get('/akademik/nomor-ortu')
            ->assertOk()
            ->assertSee('Ani Lestari')
            ->assertDontSee('Budi Cuti')
            ->assertDontSee('Citra Magister');
    }

    public function test_pemeriksaan_membedakan_ada_belum_ada_dan_gagal(): void
    {
        Http::fake([
            '*/mahasiswa/100001/orang-tua' => Http::response(['ayah' => ['nama' => 'A', 'noHp' => '081234567890'], 'noHpMahasiswa' => '081111111111']),
            '*/mahasiswa/100002/orang-tua' => Http::response(['ayah' => ['nama' => 'B'], 'noHpMahasiswa' => '081222222222']),
            '*/mahasiswa/100003/orang-tua' => Http::response(['message' => 'tidak ada'], 404),
            '*/mahasiswa/100004/orang-tua' => Http::response(['message' => 'galat'], 500),
        ]);

        $r = $this->actingAs($this->pengguna('admin'))
            ->getJson('/akademik/nomor-ortu/periksa?nim[]=100001&nim[]=100002&nim[]=100003&nim[]=100004')
            ->assertOk();

        $r->assertJsonPath('100001.ada', true)
            ->assertJsonPath('100002.ada', false)
            ->assertJsonPath('100002.hp', '0812-2222-2222')
            ->assertJsonPath('100003.ada', false)
            ->assertJsonPath('100004.galat', true);
    }

    public function test_pemeriksaan_mengirim_nomor_ayah_ibu_wali_dan_isian_tidak_valid(): void
    {
        Http::fake([
            '*/mahasiswa/100001/orang-tua' => Http::response([
                'ayah' => ['nama' => 'Ahmad', 'noHp' => '081234567890'],
                'ibu' => ['nama' => 'Siti', 'noHp' => '+62 857-1111-2222'],
                'wali' => ['nama' => 'Paman', 'noHp' => '12345'],
            ]),
            '*/mahasiswa/100002/orang-tua' => Http::response(['ayah' => ['nama' => 'B']]),
        ]);

        $this->actingAs($this->pengguna('akademik'))
            ->getJson('/akademik/nomor-ortu/periksa?nim[]=100001&nim[]=100002')
            ->assertOk()
            ->assertJsonPath('100001.ayah', ['nama' => 'Ahmad', 'hp' => '0812-3456-7890', 'mentah' => null])
            ->assertJsonPath('100001.ibu', ['nama' => 'Siti', 'hp' => '0857-1111-2222', 'mentah' => null])
            ->assertJsonPath('100001.wali', ['nama' => 'Paman', 'hp' => null, 'mentah' => '12345'])
            ->assertJsonPath('100002.ayah', ['nama' => 'B', 'hp' => null, 'mentah' => null])
            ->assertJsonPath('100002.ibu', ['nama' => null, 'hp' => null, 'mentah' => null]);
    }

    public function test_detail_mahasiswa_hanya_untuk_admin_dan_tanpa_tombol_hapus(): void
    {
        Http::fake([
            '*/mahasiswa/100001' => Http::response(['nim' => '100001', 'nama' => 'Ani Lestari', 'ipk' => 3.5, 'totalSks' => 20, 'status' => 'AKTIF']),
            '*' => Http::response(['message' => 'galat'], 500),
        ]);

        foreach (['orangtua', 'akademik'] as $peran) {
            $this->actingAs($this->pengguna($peran))->get('/admin/mahasiswa/100001')->assertForbidden();
        }

        $this->actingAs($this->pengguna('admin'))->get('/admin/mahasiswa/100001')
            ->assertOk()
            ->assertSee('Ani Lestari')
            ->assertSee('NIM 100001')
            ->assertSee('3,50')
            ->assertDontSee('Hapus dari daftar saya');
    }

    public function test_menu_admin_dikelompokkan_dan_memuat_nomor_orang_tua(): void
    {
        Http::fake(['*' => Http::response(['message' => 'galat'], 500)]);

        $this->actingAs($this->pengguna('admin'))->get('/akademik/nomor-ortu')
            ->assertOk()
            ->assertSee('Komunikasi')
            ->assertSee('Nomor Orang Tua')
            ->assertSee('Data SIAKAD belum bisa diambil.');
    }
}
