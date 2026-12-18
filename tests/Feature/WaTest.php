<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\Setting;
use App\Models\User;
use App\Models\WaOutbox;
use App\Services\Queue\CounterSessions;
use App\Services\Queue\TicketCaller;
use App\Services\Queue\TicketIssuer;
use App\Services\Wa\GatewayException;
use App\Services\Wa\HttpGateway;
use App\Services\Wa\OutboxWorker;
use App\Services\Wa\WhatsAppGateway;
use Carbon\Carbon;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FakeGateway implements WhatsAppGateway
{
    public $sent = [];
    public $failWith = null;

    public function send($phone, $body)
    {
        if ($this->failWith) {
            throw $this->failWith;
        }
        $this->sent[] = [$phone, $body];

        return 'msg-' . count($this->sent);
    }
}

class WaTest extends TestCase
{
    use RefreshDatabase;

    private $service;
    private $counter;
    private $op;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Asia/Makassar'));
        $this->service = Service::create(['code' => 'A', 'name' => 'Layanan A', 'priority_ratio' => 3, 'is_active' => true]);
        ServiceSchedule::create(['service_id' => $this->service->id, 'weekday' => 4, 'open_time' => '08:00:00', 'close_time' => '15:00:00']);
        $this->counter = Counter::create(['service_id' => $this->service->id, 'number' => 1, 'name' => 'Loket 1', 'is_active' => true]);
        $this->op = User::create(['name' => 'Op', 'username' => 'op', 'password' => Hash::make('x'), 'role' => 'operator', 'is_active' => true]);
        $this->op->services()->attach($this->service->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function online($phone = '081234567890')
    {
        return (new TicketIssuer())->issue($this->service, 'online', ['name' => 'Budi', 'phone' => $phone]);
    }

    public function test_worker_mengirim_dan_menandai_terkirim()
    {
        $t = $this->online();
        $gw = new FakeGateway();
        $stats = (new OutboxWorker($gw))->runBatch();

        $this->assertSame(1, $stats['sent']);
        $this->assertSame('6281234567890', $gw->sent[0][0]);
        $this->assertStringContainsString($t->ticket_number, $gw->sent[0][1]);
        $row = WaOutbox::first();
        $this->assertSame('SENT', $row->status);
        $this->assertSame('msg-1', $row->gateway_message_id);
        $this->assertNotNull($row->sent_at);

        // Putaran kedua tidak mengirim ulang.
        $this->assertSame(0, (new OutboxWorker($gw))->runBatch()['sent']);
        $this->assertCount(1, $gw->sent);
    }

    public function test_gagal_sementara_dicoba_ulang_dengan_jeda_lalu_gagal_permanen()
    {
        $this->online();
        $gw = new FakeGateway();
        $gw->failWith = new GatewayException('Gateway sibuk', true);
        $w = new OutboxWorker($gw);

        $this->assertSame(1, $w->runBatch()['retry']);
        $row = WaOutbox::first();
        $this->assertSame('PENDING', $row->status);
        $this->assertSame(1, (int) $row->retry_count);
        $this->assertSame(0, array_sum($w->runBatch())); // belum jatuh tempo

        Carbon::setTestNow(now()->addSeconds(31));
        $this->assertSame(1, $w->runBatch()['retry']);
        Carbon::setTestNow(now()->addSeconds(121));
        $this->assertSame(1, $w->runBatch()['failed']);
        $this->assertSame('FAILED', WaOutbox::first()->status);
        $this->assertStringContainsString('Gateway sibuk', WaOutbox::first()->last_error);
    }

    public function test_gagal_permanen_tidak_dicoba_ulang()
    {
        $this->online();
        $gw = new FakeGateway();
        $gw->failWith = new GatewayException('Token ditolak', false);
        $this->assertSame(1, (new OutboxWorker($gw))->runBatch()['failed']);
    }

    public function test_pesan_basi_tidak_dikirim()
    {
        $this->online();
        Carbon::setTestNow(now()->addMinutes(121));
        $gw = new FakeGateway();
        $this->assertSame(1, (new OutboxWorker($gw))->runBatch()['expired']);
        $this->assertCount(0, $gw->sent);
        $this->assertStringContainsString('Kedaluwarsa', WaOutbox::first()->last_error);
    }

    public function test_pesan_dipanggil_basi_lebih_cepat()
    {
        $this->online();
        (new CounterSessions())->start($this->op, $this->counter);
        (new TicketCaller())->callNext($this->op, $this->counter);
        (new OutboxWorker(new FakeGateway()))->runBatch(); // TICKET_ISSUED + CALLED terkirim sekarang

        $this->online('081200000009');
        Carbon::setTestNow(now()->addMinutes(11));
        $this->assertSame(0, (new OutboxWorker(new FakeGateway()))->runBatch()['expired']); // TICKET_ISSUED 120 menit
    }

    public function test_klaim_atomik_tidak_mengirim_pesan_yang_sedang_diproses()
    {
        $this->online();
        WaOutbox::query()->update(['status' => 'PROCESSING', 'locked_at' => now()]);
        $gw = new FakeGateway();
        $this->assertSame(0, array_sum((new OutboxWorker($gw))->runBatch()));

        // PROCESSING yang macet lebih dari 5 menit dikembalikan, lalu dikirim.
        Carbon::setTestNow(now()->addMinutes(6));
        WaOutbox::query()->update(['next_attempt_at' => now()]);
        $this->assertSame(1, (new OutboxWorker($gw))->runBatch()['sent']);
    }

    public function test_antrean_tetap_jalan_saat_gateway_mati()
    {
        $this->online();
        (new CounterSessions())->start($this->op, $this->counter);
        $gw = new FakeGateway();
        $gw->failWith = new GatewayException('mati', true);
        (new OutboxWorker($gw))->runBatch();

        $t = (new TicketCaller())->callNext($this->op, $this->counter);
        $this->assertSame('CALLED', $t->status);
    }

    private function http(array $responses, &$history = [], $cfg = [])
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $client = new Client(['handler' => $stack, 'http_errors' => false]);

        return new HttpGateway($cfg + [
            'url' => 'https://gw.example/send', 'token' => 'RAHASIA', 'auth_header' => 'Authorization', 'auth_prefix' => '',
            'target_field' => 'target', 'message_field' => 'message', 'format' => 'form', 'timeout' => 5,
        ], $client);
    }

    public function test_http_gateway_mengirim_token_dan_isian_dan_membaca_id()
    {
        $h = [];
        $id = $this->http([new Response(200, [], '{"status":true,"id":"abc123"}')], $h)->send('6281234567890', 'Halo');

        $this->assertSame('abc123', $id);
        $req = $h[0]['request'];
        $this->assertSame('RAHASIA', $req->getHeaderLine('Authorization'));
        parse_str((string) $req->getBody(), $form);
        $this->assertSame(['target' => '6281234567890', 'message' => 'Halo'], $form);
    }

    public function test_http_gateway_pemetaan_galat()
    {
        $cases = [
            [new Response(401), false], [new Response(429), true], [new Response(503), true],
            [new Response(200, [], '{"status":false,"reason":"device disconnected"}'), false],
            [new Response(400, [], 'bad'), false],
        ];
        foreach ($cases as $i => $c) {
            try {
                $this->http([$c[0]])->send('628123', 'x');
                $this->fail('kasus ' . $i . ' seharusnya gagal');
            } catch (GatewayException $e) {
                $this->assertSame($c[1], $e->retryable, 'kasus ' . $i . ': ' . $e->getMessage());
            }
        }
    }

    public function test_http_gateway_tanpa_url_gagal_jelas()
    {
        try {
            $h = []; $this->http([], $h, ['url' => ''])->send('628123', 'x');
            $this->fail();
        } catch (GatewayException $e) {
            $this->assertFalse($e->retryable);
            $this->assertStringContainsString('WA_GATEWAY_URL', $e->getMessage());
        }
    }

    public function test_perintah_wa_work_menghormati_gateway_nonaktif()
    {
        $this->online();
        $this->artisan('wa:work', ['--once' => true])->expectsOutput('Gateway WA nonaktif (Pengaturan > wa_gateway). Pesan tetap menunggu.')->assertExitCode(0);
        $this->assertSame('PENDING', WaOutbox::first()->status);
    }

    public function test_admin_melihat_log_dan_kirim_ulang_hanya_untuk_gagal()
    {
        $admin = User::create(['name' => 'A', 'username' => 'adm', 'password' => Hash::make('x'), 'role' => 'admin', 'is_active' => true]);
        $this->online();
        $row = WaOutbox::first();

        $this->actingAs($admin)->get('/admin/walog')->assertOk()->assertSee('Tiket terbit')->assertSee('6281******890');
        $this->actingAs($admin)->post('/admin/walog/' . $row->id . '/ulang')->assertSessionHas('galat');

        $row->update(['status' => 'FAILED', 'last_error' => 'x']);
        $this->actingAs($admin)->post('/admin/walog/' . $row->id . '/ulang')->assertSessionHas('info');
        $row = $row->fresh();
        $this->assertSame('PENDING', $row->status);
        $this->assertSame(0, (int) $row->retry_count);
    }
}
