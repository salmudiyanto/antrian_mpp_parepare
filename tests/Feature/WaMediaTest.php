<?php

namespace Tests\Feature;

use App\Models\OnlineRegistration;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\Setting;
use App\Models\WaOutbox;
use App\Services\Queue\Registrations;
use App\Services\Wa\GatewayException;
use App\Services\Wa\HttpGateway;
use App\Services\Wa\Links;
use App\Services\Wa\OutboxWorker;
use App\Services\Wa\SendsMedia;
use App\Services\Wa\WhatsAppGateway;
use App\Support\Qr;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Carbon\Carbon;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MediaFakeGateway implements WhatsAppGateway, SendsMedia
{
    public $texts = [];
    public $media = [];
    public $mediaFails = false;
    public $textFails = false;

    public function send($phone, $body)
    {
        if ($this->textFails) {
            throw new GatewayException('teks gagal', false);
        }
        $this->texts[] = [$phone, $body];

        return 't1';
    }

    public function sendMedia($phone, $caption, $mediaUrl)
    {
        if ($this->mediaFails) {
            throw new GatewayException('gambar ditolak', false);
        }
        $this->media[] = [$phone, $caption, $mediaUrl];

        return 'm1';
    }
}

class TextOnlyGateway implements WhatsAppGateway
{
    public $texts = [];

    public function send($phone, $body)
    {
        $this->texts[] = [$phone, $body];

        return 't1';
    }
}

class WaMediaTest extends TestCase
{
    use RefreshDatabase;

    private $service;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Asia/Makassar'));
        config(['wa.webhook_secret' => 'rahasia-uji', 'wa.public_url' => 'https://publik.example/antrian']);
        Setting::create(['key' => 'wa_gateway', 'value' => 'http']);
        $this->service = Service::create(['code' => 'A', 'name' => 'Layanan A', 'priority_ratio' => 3, 'is_active' => true]);
        ServiceSchedule::create(['service_id' => $this->service->id, 'weekday' => 4, 'open_time' => '08:00:00', 'close_time' => '15:00:00']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function daftar()
    {
        return (new Registrations())->create($this->service, 'Budi', '081234567890');
    }

    private function minta(OnlineRegistration $reg)
    {
        return $this->postJson('/wa/webhook', ['sender' => '6281234567890', 'message' => 'QR ' . $reg->wa_code, 'inboxid' => 'x' . uniqid()], ['X-Webhook-Secret' => 'rahasia-uji']);
    }

    public function test_qr_png_valid_dan_isinya_sama_dengan_matriks_qr()
    {
        $payload = 'MPPABCDEF0123456789ABCDEF0123456';
        $png = Qr::png($payload, 10);

        $this->assertSame("\x89PNG", substr($png, 0, 4));
        $matrix = Encoder::encode($payload, ErrorCorrectionLevel::M(), Encoder::DEFAULT_BYTE_MODE_ECODING)->getMatrix();
        $n = $matrix->getWidth();
        $info = getimagesizefromstring($png);
        $this->assertSame(($n + 8) * 10, $info[0]);
        $this->assertSame($info[0], $info[1]);
        $this->assertSame('image/png', $info['mime']);

        $im = imagecreatefromstring($png);
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                $rgb = imagecolorat($im, ($x + 4) * 10 + 5, ($y + 4) * 10 + 5) & 0xFFFFFF;
                $this->assertSame($matrix->get($x, $y) === 1 ? 0x000000 : 0xFFFFFF, $rgb, "modul $x,$y");
            }
        }
        $this->assertSame(0xFFFFFF, imagecolorat($im, 3, 3) & 0xFFFFFF); // zona tenang putih
    }

    public function test_rute_qr_png_hanya_untuk_qr_yang_masih_berlaku()
    {
        $reg = $this->daftar();
        $url = route('pemohon.daftar.qrpng', $reg->token);

        $res = $this->get($url);
        $res->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertSame("\x89PNG", substr($res->getContent(), 0, 4));

        $this->get(route('pemohon.daftar.qrpng', str_repeat('a', 32)))->assertNotFound();

        $reg->update(['expires_at' => now()->subMinute()]);
        $this->get($url)->assertNotFound();

        $reg->update(['status' => OnlineRegistration::STATUS_CLAIMED, 'expires_at' => now()->addHour()]);
        $this->get($url)->assertNotFound();
    }

    public function test_balasan_qr_memuat_alamat_gambar_dan_tautan_publik_bukan_alamat_internal()
    {
        $reg = $this->daftar();
        $this->minta($reg)->assertJson(['aksi' => 'MATCHED']);

        $out = WaOutbox::where('message_type', 'QR_REQUEST')->first();
        $this->assertSame('https://publik.example/antrian/daftar/' . $reg->token . '/qr.png', $out->media_url);
        $this->assertStringContainsString('https://publik.example/antrian/daftar/' . $reg->token, $out->body);
        $this->assertStringNotContainsString('localhost', $out->body . $out->media_url);
    }

    public function test_links_memakai_app_url_bila_public_url_kosong()
    {
        config(['wa.public_url' => null, 'app.url' => 'https://contoh.test/antrian/']);
        $this->assertSame('https://contoh.test/antrian/daftar/x', Links::url('/daftar/x'));
        $this->assertSame('https://contoh.test/antrian/', Links::url('/'));
    }

    public function test_worker_mengirim_gambar_dengan_keterangan_bila_gateway_mendukung()
    {
        $reg = $this->daftar();
        $this->minta($reg);
        $gw = new MediaFakeGateway();

        $this->assertSame(1, (new OutboxWorker($gw))->runBatch()['sent']);
        $this->assertCount(1, $gw->media);
        $this->assertCount(0, $gw->texts);
        $this->assertSame('6281234567890', $gw->media[0][0]);
        $this->assertStringContainsString('Budi', $gw->media[0][1]);
        $this->assertStringEndsWith('/qr.png', $gw->media[0][2]);
        $row = WaOutbox::where('message_type', 'QR_REQUEST')->first();
        $this->assertSame('SENT', $row->status);
        $this->assertSame('m1', $row->gateway_message_id);
        $this->assertNull($row->last_error);
    }

    public function test_gambar_gagal_jatuh_ke_teks_dan_alasannya_dicatat()
    {
        $reg = $this->daftar();
        $this->minta($reg);
        $gw = new MediaFakeGateway();
        $gw->mediaFails = true;

        $this->assertSame(1, (new OutboxWorker($gw))->runBatch()['sent']);
        $this->assertCount(1, $gw->texts);
        $this->assertStringContainsString('/daftar/' . $reg->token, $gw->texts[0][1]);
        $row = WaOutbox::where('message_type', 'QR_REQUEST')->first();
        $this->assertSame('SENT', $row->status);
        $this->assertStringContainsString('Gambar gagal, dikirim sebagai teks', $row->last_error);
    }

    public function test_gambar_dan_teks_sama_sama_gagal_ditandai_gagal()
    {
        $reg = $this->daftar();
        $this->minta($reg);
        $gw = new MediaFakeGateway();
        $gw->mediaFails = true;
        $gw->textFails = true;

        $this->assertSame(1, (new OutboxWorker($gw))->runBatch()['failed']);
        $this->assertSame('FAILED', WaOutbox::where('message_type', 'QR_REQUEST')->first()->status);
    }

    public function test_gateway_hanya_teks_tetap_mengirim_teks()
    {
        $reg = $this->daftar();
        $this->minta($reg);
        $gw = new TextOnlyGateway();

        $this->assertSame(1, (new OutboxWorker($gw))->runBatch()['sent']);
        $this->assertCount(1, $gw->texts);
    }

    private function http(array $responses, array &$history, array $cfg = [])
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($history));

        return new HttpGateway($cfg + [
            'url' => 'https://gw.example/send', 'token' => 'RAHASIA', 'auth_header' => 'Authorization', 'auth_prefix' => '',
            'target_field' => 'target', 'message_field' => 'message', 'format' => 'form', 'timeout' => 5,
        ], new Client(['handler' => $stack, 'http_errors' => false]));
    }

    public function test_http_gateway_mengirim_alamat_gambar_pada_isian_url()
    {
        $h = [];
        $id = $this->http([new Response(200, [], '{"status":true,"id":["77"]}')], $h)
            ->sendMedia('6281234567890', 'Keterangan', 'https://publik.example/qr.png');

        $this->assertSame('77', $id);
        parse_str((string) $h[0]['request']->getBody(), $form);
        $this->assertSame(['target' => '6281234567890', 'message' => 'Keterangan', 'url' => 'https://publik.example/qr.png'], $form);
        $this->assertSame('RAHASIA', $h[0]['request']->getHeaderLine('Authorization'));
    }

    public function test_http_gateway_isian_gambar_dan_nama_berkas_bisa_diatur()
    {
        $h = [];
        $this->http([new Response(200, [], '{"status":true}')], $h, ['media_field' => 'image', 'media_filename_field' => 'filename'])
            ->sendMedia('6281234567890', 'K', 'https://publik.example/qr.png');

        parse_str((string) $h[0]['request']->getBody(), $form);
        $this->assertSame('https://publik.example/qr.png', $form['image']);
        $this->assertSame('qr-antrean.png', $form['filename']);
        $this->assertArrayNotHasKey('url', $form);
    }

    public function test_http_gateway_galat_pengiriman_gambar_dipetakan_sama_seperti_teks()
    {
        $h = [];
        $this->expectException(GatewayException::class);
        $this->http([new Response(200, [], '{"status":false,"reason":"url tidak valid"}')], $h)->sendMedia('6281234567890', 'K', 'x');
    }
}
