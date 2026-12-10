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

    private array $isian = ['nomor' => '081234567890', 'template' => 'info_akses_laporan_mahasiswa',
        'var' => ['name' => 'Ani Lestari', 'nim' => '100001', 'prodi' => 'Akuntansi Syariah']];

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

    private function palsukanMeta(): void
    {
        $t = fn ($nama, $isi, $extra = [], $status = 'APPROVED') => ['name' => $nama, 'status' => $status, 'language' => 'id',
            'category' => 'MARKETING', 'components' => [...$extra, ['type' => 'BODY', 'text' => $isi]]];
        Http::fake([
            'wa.test/222/message_templates*' => Http::response(['data' => [
                $t('info_akses_laporan_mahasiswa', 'Yth. Orang Tua {{name}} ({{nim}}) prodi {{prodi}}'),
                $t('nomor_resmi', 'Ini nomor resmi.'),
                $t('masih_ditinjau', 'Belum disetujui', [], 'PENDING'),
                $t('pakai_dokumen', 'Lampiran', [['type' => 'HEADER', 'format' => 'DOCUMENT']]),
            ]]),
            'wa.test/111/messages' => Http::response(['messages' => [['id' => 'wamid.1']]]),
        ]);
    }

    public function test_orang_tua_tidak_boleh_membuka_atau_mengirim(): void
    {
        Http::fake();
        $u = $this->pengguna('orangtua');

        $this->actingAs($u)->get('/akademik/info-akses')->assertForbidden();
        $this->actingAs($u)->post('/akademik/info-akses/tes', $this->isian)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_daftar_hanya_template_disetujui_yang_didukung_dan_isian_mengikuti_variabel(): void
    {
        $this->palsukanMeta();

        $this->actingAs($this->pengguna('akademik'))->get('/akademik/info-akses')
            ->assertOk()
            ->assertSee('Yth. Orang Tua')->assertSee('var[prodi]', false)->assertSee('nomor_resmi')
            ->assertDontSee('masih_ditinjau')->assertDontSee('pakai_dokumen');

        $this->get('/akademik/info-akses?template=nomor_resmi')->assertOk()->assertSee('Ini nomor resmi.')->assertDontSee('var[', false);
    }

    public function test_tes_mengirim_template_pilihan_dan_tercatat(): void
    {
        $this->palsukanMeta();

        $this->actingAs($this->pengguna('admin'))->post('/akademik/info-akses/tes', $this->isian)
            ->assertSessionHas('hasil_tes.status', 'terkirim');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/111/messages')
            && $r['to'] === '6281234567890'
            && $r['template']['name'] === 'info_akses_laporan_mahasiswa'
            && collect($r['template']['components'][0]['parameters'])->pluck('text', 'parameter_name')->all()
                === ['name' => 'Ani Lestari', 'nim' => '100001', 'prodi' => 'Akuntansi Syariah']);
        $this->assertSame('terkirim', DB::table('whatsapp_logs')->where('jenis', 'tes_info_akses')->value('status'));
    }

    public function test_isian_salah_ditolak_tanpa_mengirim(): void
    {
        $this->palsukanMeta();
        $this->actingAs($this->pengguna('akademik'));

        $this->post('/akademik/info-akses/tes', ['nomor' => '081234567890,081298765432'] + $this->isian)->assertSessionHasErrors('nomor');
        $this->post('/akademik/info-akses/tes', ['var' => ['name' => 'Ani']] + $this->isian)->assertSessionHasErrors('var.nim');
        $this->post('/akademik/info-akses/tes', ['template' => 'masih_ditinjau'] + $this->isian)->assertSessionHasErrors('nomor');
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/messages'));
    }
}
