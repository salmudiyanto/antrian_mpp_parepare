<?php

namespace Tests\Feature;

use App\Models\OnlineRegistration;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\Setting;
use App\Models\WaInbox;
use App\Models\WaOutbox;
use App\Services\Queue\Registrations;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WaInboundTest extends TestCase
{
    use RefreshDatabase;

    private $service;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Asia/Makassar'));
        config(['wa.webhook_secret' => 'rahasia-uji']);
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

    private function kirim(array $data, $secret = 'rahasia-uji')
    {
        return $this->postJson('/wa/webhook', $data, $secret === null ? [] : ['X-Webhook-Secret' => $secret]);
    }

    public function test_pendaftaran_mendapat_kode_pendek_unik_tanpa_karakter_membingungkan()
    {
        $a = $this->daftar('081234567890');
        $b = $this->daftar('081234567891');

        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{6}$/', $a->wa_code);
        $this->assertNotSame($a->wa_code, $b->wa_code);
        $this->assertSame(0, (int) $a->fresh()->wa_replies);
    }

    public function test_rahasia_salah_atau_kosong_ditolak_dan_tidak_memproses()
    {
        $reg = $this->daftar();
        $body = ['sender' => '6281234567890', 'message' => 'QR ' . $reg->wa_code];

        $this->kirim($body, 'salah')->assertStatus(403);
        $this->kirim($body, null)->assertStatus(403);
        $this->assertSame(0, WaInbox::count());
        $this->assertSame(0, WaOutbox::count());

        config(['wa.webhook_secret' => '']);
        $this->kirim($body)->assertStatus(503);
    }

    public function test_rahasia_boleh_lewat_parameter_key()
    {
        $reg = $this->daftar();
        $this->postJson('/wa/webhook?key=rahasia-uji', ['sender' => '6281234567890', 'message' => 'QR ' . $reg->wa_code])
            ->assertOk()->assertJson(['aksi' => 'MATCHED']);
    }

    public function test_kode_benar_dan_nomor_cocok_membuat_satu_balasan_qr()
    {
        $reg = $this->daftar();

        $this->kirim(['sender' => '6281234567890', 'message' => ' qr ' . strtolower($reg->wa_code) . ' ', 'inboxid' => '77'])
            ->assertOk()->assertJson(['status' => true, 'aksi' => 'MATCHED']);

        $out = WaOutbox::first();
        $this->assertSame('QR_REQUEST', $out->message_type);
        $this->assertSame('6281234567890', $out->phone);
        $this->assertSame($reg->id, (int) $out->registration_id);
        $this->assertNull($out->ticket_id);
        $this->assertStringContainsString('/daftar/' . $reg->token, $out->body);
        $this->assertStringContainsString('Budi', $out->body);
        $this->assertSame(1, (int) $reg->fresh()->wa_replies);
        $this->assertSame('MATCHED', WaInbox::first()->result);
    }

    public function test_pesan_di_luar_format_tidak_dibalas()
    {
        $this->daftar();
        foreach (['halo', 'menu', 'QR', 'QR ABC', 'QR ABCDEFG', 'tolong kirim QR ABCDEF ya'] as $teks) {
            $this->kirim(['sender' => '6281234567890', 'message' => $teks])->assertOk()->assertJson(['aksi' => 'NO_CODE']);
        }
        $this->assertSame(0, WaOutbox::count());
    }

    public function test_nomor_berbeda_dan_kode_salah_dijawab_sama_tanpa_membocorkan_qr()
    {
        $reg = $this->daftar('081234567890');

        $this->kirim(['sender' => '6289999999999', 'message' => 'QR ' . $reg->wa_code])->assertJson(['aksi' => 'PHONE_MISMATCH']);
        $salah = $reg->wa_code === 'ZZZZZZ' ? 'YYYYYY' : 'ZZZZZZ';
        $this->kirim(['sender' => '6289999999998', 'message' => 'QR ' . $salah])->assertJson(['aksi' => 'UNKNOWN_CODE']);

        $rows = WaOutbox::orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame($rows[0]->body, $rows[1]->body);
        foreach ($rows as $r) {
            $this->assertStringNotContainsString($reg->token, $r->body);
            $this->assertNull($r->registration_id);
        }
        $this->assertSame(0, (int) $reg->fresh()->wa_replies);
    }

    public function test_pesan_ganda_dengan_id_sama_tidak_membalas_dua_kali()
    {
        $reg = $this->daftar();
        $data = ['sender' => '6281234567890', 'message' => 'QR ' . $reg->wa_code, 'inboxid' => 'abc'];

        $this->kirim($data)->assertJson(['aksi' => 'MATCHED']);
        $this->kirim($data)->assertJson(['aksi' => 'DUPLICATE']);
        $this->assertSame(1, WaOutbox::count());
        $this->assertSame(1, WaInbox::count());
    }

    public function test_batas_tiga_balasan_qr_per_pendaftaran()
    {
        $reg = $this->daftar();
        foreach ([1, 2, 3] as $i) {
            $this->kirim(['sender' => '6281234567890', 'message' => 'QR ' . $reg->wa_code, 'inboxid' => "m$i"])->assertJson(['aksi' => 'MATCHED']);
        }
        $this->assertSame(3, WaOutbox::where('registration_id', $reg->id)->count());

        Carbon::setTestNow(now()->addMinutes(2)); // lewat batas satu balasan penjelasan per menit
        $this->kirim(['sender' => '6281234567890', 'message' => 'QR ' . $reg->wa_code, 'inboxid' => 'm4'])->assertJson(['aksi' => 'LIMIT']);
        $this->assertSame(3, (int) $reg->fresh()->wa_replies);
        $this->assertSame(3, WaOutbox::where('body', 'like', 'QR pendaftaran antrean%')->count());
        $this->assertSame(1, WaOutbox::where('body', 'like', 'QR sudah dikirim 3 kali%')->count());
    }

    public function test_qr_kedaluwarsa_dan_sudah_dipakai_dijawab_singkat()
    {
        $reg = $this->daftar();
        $reg->update(['expires_at' => now()->subMinute()]);
        $this->kirim(['sender' => '6281234567890', 'message' => 'QR ' . $reg->wa_code])->assertJson(['aksi' => 'EXPIRED']);
        $this->assertStringContainsString('kedaluwarsa', WaOutbox::first()->body);

        Carbon::setTestNow(now()->addMinutes(2));
        $reg->update(['status' => OnlineRegistration::STATUS_CLAIMED, 'expires_at' => now()->addHour()]);
        $this->kirim(['sender' => '6281234567890', 'message' => 'QR ' . $reg->wa_code])->assertJson(['aksi' => 'CLAIMED']);
        $this->assertSame(2, WaOutbox::count());
        $this->assertSame(0, (int) $reg->fresh()->wa_replies);
    }

    public function test_kode_kemarin_tidak_berlaku_hari_ini()
    {
        $reg = $this->daftar();
        $reg->update(['queue_date' => now()->subDay()->toDateString()]);

        $this->kirim(['sender' => '6281234567890', 'message' => 'QR ' . $reg->wa_code])->assertJson(['aksi' => 'UNKNOWN_CODE']);
    }

    public function test_grup_nomor_bot_sendiri_dan_pesan_kosong_diabaikan()
    {
        $reg = $this->daftar();
        $msg = 'QR ' . $reg->wa_code;

        $this->kirim(['sender' => '6281234567890', 'message' => $msg, 'member' => '628111'])->assertJson(['aksi' => 'diabaikan']);
        $this->kirim(['sender' => '12345@g.us', 'message' => $msg])->assertJson(['aksi' => 'diabaikan']);
        $this->kirim(['sender' => '6281234567890', 'message' => $msg, 'device' => '6281234567890'])->assertJson(['aksi' => 'diabaikan']);
        $this->kirim(['sender' => '6281234567890', 'message' => '  '])->assertJson(['aksi' => 'diabaikan']);
        $this->assertSame(0, WaInbox::count());
        $this->assertSame(0, WaOutbox::count());
    }

    public function test_pengirim_bukan_nomor_seluler_tidak_diproses()
    {
        $this->daftar();
        $this->kirim(['sender' => 'abc123', 'message' => 'QR ABCDEF'])->assertJson(['aksi' => 'INVALID_SENDER']);
        $this->assertSame(0, WaInbox::count());
    }

    public function test_gateway_null_tidak_membuat_balasan()
    {
        Setting::where('key', 'wa_gateway')->update(['value' => 'null']);
        $reg = $this->daftar();

        $this->kirim(['sender' => '6281234567890', 'message' => 'QR ' . $reg->wa_code])->assertJson(['aksi' => 'nonaktif']);
        $this->assertSame(0, WaOutbox::count());
        $this->assertSame(0, (int) $reg->fresh()->wa_replies);
    }

    public function test_pengirim_dibatasi_lima_pesan_per_menit()
    {
        $this->daftar();
        foreach (range(1, 5) as $i) {
            $this->kirim(['sender' => '6281234567890', 'message' => 'QR ABCDEF', 'inboxid' => "x$i"]);
        }
        $this->kirim(['sender' => '6281234567890', 'message' => 'QR ABCDEF', 'inboxid' => 'x6'])->assertJson(['aksi' => 'RATE']);
    }

    public function test_penjelasan_paling_banyak_satu_per_pengirim_per_menit()
    {
        $this->daftar();
        $this->kirim(['sender' => '6281234567890', 'message' => 'QR AAAAAA', 'inboxid' => '1']);
        $this->kirim(['sender' => '6281234567890', 'message' => 'QR BBBBBB', 'inboxid' => '2']);

        $this->assertSame(1, WaOutbox::count());
    }

    public function test_balasan_qr_dikirim_worker_sebagai_teks()
    {
        $reg = $this->daftar();
        $this->kirim(['sender' => '6281234567890', 'message' => 'QR ' . $reg->wa_code]);

        $gw = new class implements \App\Services\Wa\WhatsAppGateway {
            public $sent = [];
            public function send($phone, $body) { $this->sent[] = [$phone, $body]; return 'ok'; }
        };
        $stats = (new \App\Services\Wa\OutboxWorker($gw))->runBatch();

        $this->assertSame(1, $stats['sent']);
        $this->assertSame('6281234567890', $gw->sent[0][0]);
        $this->assertSame('SENT', WaOutbox::first()->status);
    }
}
