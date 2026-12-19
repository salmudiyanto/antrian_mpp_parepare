<?php

namespace Tests\Feature;

use App\Models\OnlineRegistration;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\Setting;
use App\Models\WaOutbox;
use App\Services\Queue\Registrations;
use App\Services\Wa\OutboxWorker;
use App\Services\Wa\WhatsAppGateway;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WaQrPageTest extends TestCase
{
    use RefreshDatabase;

    private $service;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Asia/Makassar'));
        config(['wa.webhook_secret' => 'rahasia-uji', 'wa.gateway_number' => '6281100000000']);
        Setting::create(['key' => 'wa_gateway', 'value' => 'http']);
        $this->service = Service::create(['code' => 'A', 'name' => 'Layanan A', 'priority_ratio' => 3, 'is_active' => true]);
        ServiceSchedule::create(['service_id' => $this->service->id, 'weekday' => 4, 'open_time' => '08:00:00', 'close_time' => '15:00:00']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function daftar($phone = '081234567890')
    {
        return (new Registrations())->create($this->service, 'Budi', $phone);
    }

    private function pesan(OnlineRegistration $reg, $id, $sender = '6281234567890')
    {
        return $this->postJson('/wa/webhook', ['sender' => $sender, 'message' => 'QR ' . $reg->fresh()->wa_code, 'inboxid' => $id], ['X-Webhook-Secret' => 'rahasia-uji']);
    }

    private function kirimWorker()
    {
        $gw = new class implements WhatsAppGateway {
            public function send($phone, $body) { return 'ok'; }
        };

        return (new OutboxWorker($gw))->runBatch();
    }

    public function test_tombol_wa_tampil_dengan_tautan_berisi_kode()
    {
        $reg = $this->daftar();

        $this->get(route('pemohon.daftar', $reg->token))->assertOk()
            ->assertSee('Kirim QR ke WhatsApp saya')
            ->assertSee('https://wa.me/6281100000000?text=QR%20' . $reg->wa_code, false)
            ->assertSee('6281******890')
            ->assertSee('Salah nomor WhatsApp?');
    }

    public function test_tombol_wa_hilang_bila_gateway_null_atau_nomor_kosong()
    {
        $reg = $this->daftar();

        config(['wa.gateway_number' => '']);
        $this->get(route('pemohon.daftar', $reg->token))->assertOk()->assertDontSee('Kirim QR ke WhatsApp saya');

        config(['wa.gateway_number' => '6281100000000']);
        Setting::where('key', 'wa_gateway')->update(['value' => 'null']);
        $this->get(route('pemohon.daftar', $reg->token))->assertOk()->assertDontSee('Kirim QR ke WhatsApp saya');
    }

    public function test_status_wa_berubah_dari_none_ke_queued_ke_sent()
    {
        $reg = $this->daftar();
        $data = route('pemohon.daftar.data', $reg->token);

        $this->getJson($data)->assertJson(['wa_status' => 'NONE', 'wa_resend' => false]);

        $this->pesan($reg, 'a1')->assertJson(['aksi' => 'MATCHED']);
        $this->getJson($data)->assertJson(['wa_status' => 'QUEUED', 'wa_resend' => true]);

        $this->kirimWorker();
        $this->getJson($data)->assertJson(['wa_status' => 'SENT', 'wa_resend' => true]);
        $this->get(route('pemohon.daftar', $reg->token))->assertSee('QR sudah dikirim ke WhatsApp Anda.')->assertSee('Kirim ulang');
    }

    public function test_kirim_ulang_ditolak_sebelum_pemohon_mengirim_kode()
    {
        $reg = $this->daftar();

        $this->post(route('pemohon.daftar.kirim-ulang', $reg->token))->assertRedirect(route('pemohon.daftar', $reg->token))
            ->assertSessionHas('galat');
        $this->assertSame(0, WaOutbox::count());
        $this->assertSame(0, (int) $reg->fresh()->wa_replies);
    }

    public function test_kirim_ulang_menghitung_dalam_batas_tiga()
    {
        $reg = $this->daftar();
        $this->pesan($reg, 'a1'); // jatah 1
        $this->kirimWorker();

        $this->post(route('pemohon.daftar.kirim-ulang', $reg->token))->assertSessionHas('ok'); // 2
        $this->post(route('pemohon.daftar.kirim-ulang', $reg->token))->assertSessionHas('ok'); // 3
        $this->post(route('pemohon.daftar.kirim-ulang', $reg->token))->assertSessionHas('galat'); // habis

        $this->assertSame(3, WaOutbox::where('message_type', 'QR_REQUEST')->count());
        $this->assertSame(3, (int) $reg->fresh()->wa_replies);
        $this->getJson(route('pemohon.daftar.data', $reg->token))->assertJson(['wa_resend' => false]);
    }

    public function test_ubah_nomor_mengganti_nomor_dan_kode_dan_kode_lama_tidak_berlaku()
    {
        $reg = $this->daftar('081234567890');
        $kodeLama = $reg->wa_code;

        $this->post(route('pemohon.daftar.nomor', $reg->token), ['phone' => '0899 9999 9999'])
            ->assertRedirect(route('pemohon.daftar', $reg->token))->assertSessionHas('ok');

        $reg = $reg->fresh();
        $this->assertSame('6289999999999', $reg->phone);
        $this->assertSame(1, (int) $reg->phone_changes);
        $this->assertNotSame($kodeLama, $reg->wa_code);

        // Kode lama dan nomor lama sudah tidak cocok.
        $this->postJson('/wa/webhook', ['sender' => '6281234567890', 'message' => 'QR ' . $reg->wa_code, 'inboxid' => 'b1'], ['X-Webhook-Secret' => 'rahasia-uji'])
            ->assertJson(['aksi' => 'PHONE_MISMATCH']);
        $this->pesan($reg, 'b2', '6289999999999')->assertJson(['aksi' => 'MATCHED']);
        $this->assertSame('6289999999999', WaOutbox::where('message_type', 'QR_REQUEST')->first()->phone);
    }

    public function test_ubah_nomor_mencabut_hak_kirim_ulang_nomor_lama_dan_tidak_mereset_jatah()
    {
        $reg = $this->daftar('081234567890');
        $this->pesan($reg, 'a1');
        $this->assertTrue($reg->fresh()->canResendQr());

        $this->post(route('pemohon.daftar.nomor', $reg->token), ['phone' => '089999999999']);
        $reg = $reg->fresh();

        $this->assertFalse($reg->canResendQr());
        $this->assertSame(1, (int) $reg->wa_replies);
        $this->post(route('pemohon.daftar.kirim-ulang', $reg->token))->assertSessionHas('galat');
        $this->assertSame(1, WaOutbox::where('message_type', 'QR_REQUEST')->count());
    }

    public function test_ubah_nomor_menolak_nomor_tidak_valid_sama_dan_sudah_terdaftar()
    {
        $reg = $this->daftar('081234567890');
        $this->daftar('089999999999');

        foreach (['12345', '081234567890', '089999999999'] as $bad) {
            $this->post(route('pemohon.daftar.nomor', $reg->token), ['phone' => $bad])->assertSessionHasErrors('phone');
        }
        $this->assertSame('6281234567890', $reg->fresh()->phone);
        $this->assertSame(0, (int) $reg->fresh()->phone_changes);
    }

    public function test_ubah_nomor_dibatasi_dua_kali()
    {
        $reg = $this->daftar('081234567890');
        $this->post(route('pemohon.daftar.nomor', $reg->token), ['phone' => '089999999991'])->assertSessionHas('ok');
        $this->post(route('pemohon.daftar.nomor', $reg->token), ['phone' => '089999999992'])->assertSessionHas('ok');
        $this->post(route('pemohon.daftar.nomor', $reg->token), ['phone' => '089999999993'])->assertSessionHas('galat');

        $this->assertSame('6289999999992', $reg->fresh()->phone);
        $this->assertSame(2, (int) $reg->fresh()->phone_changes);
        $this->get(route('pemohon.daftar', $reg->token))->assertDontSee('Salah nomor WhatsApp?');
    }

    public function test_ubah_nomor_ditolak_bila_qr_sudah_dipakai_atau_kedaluwarsa()
    {
        $reg = $this->daftar();
        $reg->update(['expires_at' => now()->subMinute()]);
        $this->post(route('pemohon.daftar.nomor', $reg->token), ['phone' => '089999999999'])->assertSessionHas('galat');

        $reg->update(['status' => OnlineRegistration::STATUS_CLAIMED, 'expires_at' => now()->addHour()]);
        $this->post(route('pemohon.daftar.nomor', $reg->token), ['phone' => '089999999999'])->assertSessionHas('galat');
        $this->assertSame('6281234567890', $reg->fresh()->phone);
    }
}
