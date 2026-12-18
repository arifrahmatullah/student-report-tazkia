<?php

namespace Tests\Feature;

use App\Jobs\KirimWaPesanJob;
use App\Models\Pesan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KirimTemplateTest extends TestCase
{
    use RefreshDatabase;

    private array $isian = ['template' => 'info_jadwal', 'jenjang' => 'S1', 'angkatan' => 2026, 'jumlah' => 2, 'setuju' => '1', 'tujuan' => 'satu_ortu',
        'var' => ['date' => '20 Desember', 'name' => 'diabaikan']];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'siakad.api_key' => 'kunci-uji', 'siakad.base_url' => 'https://siakad.test',
            'whatsapp.token' => 'token-uji', 'whatsapp.phone_number_id' => '111', 'whatsapp.waba_id' => '222',
            'whatsapp.api_url' => 'https://wa.test', 'whatsapp.nomor_uji' => '*', 'whatsapp.jeda_ms' => 0,
        ]);
        foreach (['admin', 'akademik', 'orangtua'] as $r) {
            Role::findOrCreate($r);
        }
        Http::fake([
            'wa.test/222/message_templates*' => Http::response(['data' => [['name' => 'info_jadwal', 'status' => 'APPROVED', 'language' => 'id',
                'category' => 'UTILITY', 'components' => [['type' => 'BODY', 'text' => 'Ananda {{name}} ({{nim}}) {{prodi}} paling lambat {{date}}']]]]]),
            'wa.test/111/messages' => Http::response(['messages' => [['id' => 'wamid.1']]]),
            '*/tahun-akademik/aktif' => Http::response(['id' => 't1', 'tahun' => '2026/2027', 'semester' => 'GASAL']),
            '*/prodi' => Http::response([['id' => 'p1', 'nama' => 'Akuntansi Syariah', 'jenjang' => 'S1']]),
            '*/integrasi/mahasiswa?*' => Http::response(['totalPages' => 1, 'content' => [
                ['nim' => '100001', 'nama' => 'Ani', 'prodiId' => 'p1', 'status' => 'AKTIF'],
                ['nim' => '100002', 'nama' => 'Budi', 'prodiId' => 'p1', 'status' => 'AKTIF'],
                ['nim' => '100003', 'nama' => 'Cuti', 'prodiId' => 'p1', 'status' => 'CUTI'],
            ]]),
            '*/mahasiswa/100001/orang-tua' => Http::response(['ayah' => ['nama' => 'Pak A', 'noHp' => '081234567890'], 'ibu' => ['noHp' => '081299999999']]),
            '*/mahasiswa/100002/orang-tua' => Http::response(['ayah' => ['nama' => 'Pak B'], 'noHpMahasiswa' => '085700000002']),
        ]);
    }

    private function pengguna(string $peran): User
    {
        return User::factory()->create()->assignRole($peran);
    }

    public function test_orang_tua_tidak_boleh_membuka_atau_mengirim(): void
    {
        Queue::fake();
        $u = $this->pengguna('orangtua');

        $this->actingAs($u)->get('/akademik/kirim-template')->assertForbidden();
        $this->actingAs($u)->post('/akademik/kirim-template', $this->isian)->assertForbidden();
        Queue::assertNothingPushed();
    }

    public function test_pratinjau_hanya_menghitung_mahasiswa_aktif(): void
    {
        $this->actingAs($this->pengguna('akademik'))->get('/akademik/kirim-template?template=info_jadwal&angkatan=2026')
            ->assertOk()->assertSee('Kirim untuk 2 mahasiswa')->assertSee('Ayah dan ibu')->assertSee('Mahasiswa saja')->assertSee('Ani')->assertDontSee('100003')->assertSee('var[date]', false)->assertDontSee('var[name]', false);
    }

    public function test_tanpa_persetujuan_atau_jumlah_berbeda_tidak_mengirim(): void
    {
        Queue::fake();
        $this->actingAs($this->pengguna('admin'));

        $this->post('/akademik/kirim-template', ['setuju' => null] + $this->isian)->assertSessionHasErrors('setuju');
        $this->post('/akademik/kirim-template', ['jumlah' => 9] + $this->isian)->assertSessionHasErrors('kirim');
        $this->post('/akademik/kirim-template', ['var' => []] + $this->isian)->assertSessionHasErrors('kirim');
        $this->post('/akademik/kirim-template', ['tujuan' => 'tetangga'] + $this->isian)->assertSessionHasErrors('tujuan');
        Queue::assertNothingPushed();
        $this->assertSame(0, Pesan::count());
    }

    public function test_kirim_sekali_saja_dan_job_mengisi_variabel_per_mahasiswa(): void
    {
        Queue::fake();
        $this->actingAs($this->pengguna('admin'));

        $this->post('/akademik/kirim-template', $this->isian)->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/akademik/kirim-template', $this->isian)->assertSessionHasErrors('kirim');
        Queue::assertPushed(KirimWaPesanJob::class, 1);

        $pesan = Pesan::sole();
        app()->call([new KirimWaPesanJob($pesan->id), 'handle']);

        $kirim = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/111/messages'))->values();
        $this->assertCount(1, $kirim);
        $this->assertSame('6281234567890', $kirim[0][0]['to']);
        $this->assertSame(['name' => 'Ani', 'nim' => '100001', 'prodi' => 'Akuntansi Syariah', 'date' => '20 Desember'],
            collect($kirim[0][0]['template']['components'][0]['parameters'])->pluck('text', 'parameter_name')->all());
        $this->assertSame(['tanpa_nomor' => 1, 'terkirim' => 1], DB::table('whatsapp_logs')->where('jenis', 'template')->pluck('status')->countBy()->sortKeys()->all());
        $this->assertSame('selesai', $pesan->fresh()->status);

        $this->get(route('akademik.pesan.show', $pesan))->assertOk()->assertSee('Terkirim: 1')->assertDontSee('Inbox portal');
    }

    /** @return array<string,string> nomor tujuan => nim */
    private function kirimDenganTujuan(string $tujuan): array
    {
        Queue::fake();
        $this->actingAs($this->pengguna('admin'));
        $this->post('/akademik/kirim-template', ['tujuan' => $tujuan] + $this->isian)->assertSessionHasNoErrors();

        $pesan = Pesan::sole();
        app()->call([new KirimWaPesanJob($pesan->id), 'handle']);

        return Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/111/messages'))
            ->mapWithKeys(fn ($x) => [$x[0]['to'] => collect($x[0]['template']['components'][0]['parameters'])->firstWhere('parameter_name', 'nim')['text']])
            ->all();
    }

    public function test_tujuan_ibu_saja(): void
    {
        $this->assertSame(['6281299999999' => '100001'], $this->kirimDenganTujuan('ibu'));
        $this->assertSame(['ibu' => 2], DB::table('whatsapp_logs')->pluck('tipe')->countBy()->all());
    }

    public function test_tujuan_ayah_dan_ibu(): void
    {
        $this->assertSame(['6281234567890' => '100001', '6281299999999' => '100001'], $this->kirimDenganTujuan('ayah_ibu'));
    }

    public function test_tujuan_mahasiswa_dan_semua(): void
    {
        $this->assertSame(['6281234567890' => '100001', '6281299999999' => '100001', '6285700000002' => '100002'], $this->kirimDenganTujuan('semua'));
        $this->assertTrue(Pesan::sole()->ke_mahasiswa);
    }
}
