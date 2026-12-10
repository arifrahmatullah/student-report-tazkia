<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InfoAksesTest extends TestCase
{
    use RefreshDatabase;

    private array $isian = ['nomor' => '081234567890', 'nama' => 'Ani Lestari', 'nim' => '100001', 'prodi' => 'Akuntansi Syariah'];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'whatsapp.token' => 'token-uji', 'whatsapp.phone_number_id' => '111', 'whatsapp.waba_id' => '222',
            'whatsapp.api_url' => 'https://wa.test', 'whatsapp.nomor_uji' => '*',
        ]);
        foreach (['admin', 'akademik', 'orangtua'] as $r) {
            Role::findOrCreate($r);
        }
    }

    private function pengguna(string $peran): User
    {
        return User::factory()->create()->assignRole($peran);
    }

    public function test_orang_tua_tidak_boleh_membuka_atau_mengirim(): void
    {
        Http::fake();
        $u = $this->pengguna('orangtua');

        $this->actingAs($u)->get('/akademik/info-akses')->assertForbidden();
        $this->actingAs($u)->post('/akademik/info-akses/tes', $this->isian)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_tes_mengirim_template_ke_satu_nomor_dan_tercatat(): void
    {
        Http::fake(['wa.test/111/messages' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

        $this->actingAs($this->pengguna('admin'))->post('/akademik/info-akses/tes', $this->isian)
            ->assertSessionHas('hasil_tes.status', 'terkirim');

        Http::assertSent(fn (Request $r) => $r['to'] === '6281234567890'
            && $r['template']['name'] === 'info_akses_laporan_mahasiswa'
            && collect($r['template']['components'][0]['parameters'])->pluck('text', 'parameter_name')->all()
                === ['name' => 'Ani Lestari', 'nim' => '100001', 'prodi' => 'Akuntansi Syariah']);
        $this->assertSame('terkirim', DB::table('whatsapp_logs')->where('jenis', 'tes_info_akses')->value('status'));
    }

    public function test_lebih_dari_satu_nomor_ditolak_tanpa_mengirim(): void
    {
        Http::fake();

        $this->actingAs($this->pengguna('akademik'))->post('/akademik/info-akses/tes', ['nomor' => '081234567890,081298765432'] + $this->isian)
            ->assertSessionHasErrors('nomor');
        Http::assertNothingSent();
    }

    public function test_halaman_menampilkan_isi_template(): void
    {
        Http::fake(['wa.test/222/message_templates*' => Http::response(['data' => [[
            'name' => 'info_akses_laporan_mahasiswa', 'status' => 'APPROVED', 'components' => [['type' => 'BODY', 'text' => 'Yth. Orang Tua {{name}}']],
        ]]])]);

        $this->actingAs($this->pengguna('akademik'))->get('/akademik/info-akses')
            ->assertOk()->assertSee('Yth. Orang Tua')->assertSee('APPROVED')->assertSee('Kirim tes');
    }
}
