<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PanduanTest extends TestCase
{
    public function test_panduan_publik_tampil_di_browser(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('panduan.pdf', '%PDF-1.4 uji');

        $r = $this->get('/panduan')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $r->headers->get('Content-Disposition'));
    }

    public function test_tanpa_berkas_dijawab_404(): void
    {
        Storage::fake('local');

        $this->get('/panduan')->assertNotFound();
    }
}
