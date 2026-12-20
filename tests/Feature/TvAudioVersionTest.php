<?php

namespace Tests\Feature;

use Tests\TestCase;

class TvAudioVersionTest extends TestCase
{
    public function test_halaman_tv_memuat_versi_rekaman_suara_dari_berkas_terbaru()
    {
        $expected = max(array_map('filemtime', glob(public_path('audio/*'))));

        $this->get('/tv')->assertOk()->assertSee('data-audio-v="' . $expected . '"', false);
    }

    public function test_versi_berubah_bila_satu_rekaman_diganti()
    {
        $file = public_path('audio/meja.mp3');
        $asli = filemtime($file);
        $baru = max(array_map('filemtime', glob(public_path('audio/*')))) + 100;

        try {
            touch($file, $baru);
            $this->get('/tv')->assertSee('data-audio-v="' . $baru . '"', false);
        } finally {
            touch($file, $asli);
        }
    }

    public function test_tv_js_menambahkan_versi_pada_alamat_rekaman()
    {
        $js = file_get_contents(public_path('js/tv.js'));

        $this->assertStringContainsString("body.dataset.audioV", $js);
        $this->assertStringContainsString("'.mp3' + AUDIO_V", $js);
        $this->assertStringContainsString("'/pengumuman.mpeg' + AUDIO_V", $js);
    }
}
