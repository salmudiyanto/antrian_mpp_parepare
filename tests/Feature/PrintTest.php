<?php

namespace Tests\Feature;

use App\Models\PrintJob;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\Setting;
use App\Models\Ticket;
use App\Services\Printing\EscposReceipt;
use App\Services\Printing\PrintWorker;
use App\Support\Receipt;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mike42\Escpos\PrintConnectors\PrintConnector;
use Tests\TestCase;

/** Menampung byte yang dicetak (DummyPrintConnector bersifat final dan mengosongkan buffer saat ditutup). */
class SpyConnector implements PrintConnector
{
    public $data = '';

    public function write($data)
    {
        $this->data .= $data;
    }

    public function read($len)
    {
        return false;
    }

    public function finalize()
    {
    }

    public function __destruct()
    {
    }
}

class PrintTest extends TestCase
{
    use RefreshDatabase;

    private $service;
    private $key = 'kunci-uji-123';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Asia/Makassar'));
        Setting::updateOrCreate(['key' => 'kiosk_key'], ['value' => $this->key]);
        $this->service = Service::create(['code' => 'A', 'name' => 'Layanan A', 'priority_ratio' => 3, 'is_active' => true]);
        ServiceSchedule::create(['service_id' => $this->service->id, 'weekday' => 4, 'open_time' => '08:00:00', 'close_time' => '15:00:00', 'break_start' => '12:00:00', 'break_end' => '13:00:00']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function ambil($query = '')
    {
        return $this->post('/kiosk/layanan/' . $this->service->id . '?key=' . $this->key . $query, ['category' => '']);
    }

    private function dummyWorker(&$connector)
    {
        $connector = new SpyConnector();
        $c = $connector;

        return new PrintWorker(function () use ($c) {
            return $c;
        });
    }

    public function test_tanpa_penanda_struk_masuk_antrean_escpos_dan_halaman_tidak_mencetak()
    {
        $this->ambil()->assertRedirect();
        $t = Ticket::first();
        $this->assertSame(1, PrintJob::count());
        $this->assertSame(PrintJob::STATUS_PENDING, PrintJob::first()->status);

        $this->get('/kiosk/tiket/' . $t->public_token . '?key=' . $this->key)->assertOk()
            ->assertSee('A-001')->assertDontSee('class="receipt"', false)->assertSee('PRINT_CHROME = false', false);
    }

    public function test_penanda_chrome_tidak_membuat_pekerjaan_dan_halaman_mencetak()
    {
        $this->get('/kiosk?key=' . $this->key . '&cetak=chrome')->assertOk()->assertCookie('kiosk_cetak');
        $this->ambil('&cetak=chrome')->assertRedirect();
        $this->assertSame(0, PrintJob::count());

        $t = Ticket::first();
        $this->get('/kiosk/tiket/' . $t->public_token . '?key=' . $this->key . '&cetak=chrome')
            ->assertSee('class="receipt"', false)->assertSee('PRINT_CHROME = true', false);
    }

    public function test_satu_tiket_satu_pekerjaan()
    {
        $this->ambil();
        $t = Ticket::first();
        PrintJob::enqueue($t);
        PrintJob::enqueue($t);
        $this->assertSame(1, PrintJob::count());
    }

    public function test_isi_struk_sama_untuk_kedua_jalur()
    {
        $this->ambil('&cetak=chrome');
        $this->post('/kiosk/layanan/' . $this->service->id . '?key=' . $this->key, ['category' => 'LANSIA']);
        $p = Ticket::where('ticket_number', 'A-002')->first();
        $text = collect(Receipt::lines($p->load('service'), 1))->pluck('text')->implode('|');
        $this->assertStringContainsString('MPP Kota Parepare|Mal Pelayanan Publik||Nomor antrian|A-002|Layanan A|Prioritas · Lansia|Di depan Anda: 1 orang|Kamis, 10 Des 2026 · 10.00', $text);
        $this->assertStringContainsString('Di depan Anda: 1 orang', $text);

        // Halaman Chrome memuat setiap baris yang sama.
        $html = $this->get('/kiosk/tiket/' . $p->public_token . '?key=' . $this->key . '&cetak=chrome')->getContent();
        foreach (Receipt::lines($p, 0) as $line) {
            if ($line['text'] !== '') {
                $this->assertStringContainsString(e($line['text']), $html);
            }
        }
    }

    public function test_worker_mencetak_byte_escpos_dan_menandai_selesai()
    {
        $this->ambil();
        $worker = $this->dummyWorker($conn);
        $stats = $worker->runBatch();

        $this->assertSame(1, $stats['printed']);
        $job = PrintJob::first();
        $this->assertSame(PrintJob::STATUS_DONE, $job->status);
        $this->assertSame(1, $job->attempts);
        $data = $conn->data;
        $this->assertStringContainsString('A-001', $data);
        $this->assertStringContainsString('MPP Kota Parepare', $data);
        $this->assertStringContainsString("\x1d\x56", $data); // GS V = perintah potong
        $this->assertSame(0, $worker->runBatch()['printed']); // tidak tercetak dua kali
    }

    public function test_gagal_dicoba_ulang_lalu_gagal_permanen()
    {
        $this->ambil();
        $worker = new PrintWorker(function () {
            throw new \RuntimeException('printer tidak terjangkau');
        });

        $this->assertSame(1, $worker->runBatch()['retry']);
        $job = PrintJob::first();
        $this->assertSame(PrintJob::STATUS_PENDING, $job->status);
        $this->assertSame(1, $job->attempts);
        $this->assertSame('printer tidak terjangkau', $job->last_error);
        $this->assertSame(0, $worker->runBatch()['retry'], 'belum waktunya mencoba ulang');

        Carbon::setTestNow(now()->addSeconds(10));
        $this->assertSame(1, $worker->runBatch()['retry']);
        Carbon::setTestNow(now()->addSeconds(30));
        $this->assertSame(1, $worker->runBatch()['failed']);
        $job->refresh();
        $this->assertSame(PrintJob::STATUS_FAILED, $job->status);
        $this->assertSame(3, $job->attempts);
    }

    public function test_pekerjaan_kedaluwarsa_tidak_dicetak()
    {
        $this->ambil();
        Carbon::setTestNow(now()->addMinutes(11));
        $worker = $this->dummyWorker($conn);

        $stats = $worker->runBatch();
        $this->assertSame(1, $stats['expired']);
        $this->assertSame(0, $stats['printed']);
        $this->assertSame('', $conn->data);
        $this->assertSame(PrintJob::STATUS_FAILED, PrintJob::first()->status);
    }

    public function test_pekerjaan_macet_dikembalikan_ke_antrean()
    {
        $this->ambil();
        $job = PrintJob::first();
        $job->update(['status' => PrintJob::STATUS_PRINTING, 'attempts' => 1, 'claimed_at' => now()->subSeconds(120)]);
        $worker = $this->dummyWorker($conn);

        $stats = $worker->runBatch();
        $this->assertSame(1, $stats['reset']);
        $this->assertSame(1, $stats['printed']);
        $this->assertSame(2, $job->fresh()->attempts);
    }

    public function test_klaim_atomik_dua_pekerja_satu_menang()
    {
        $this->ambil();
        $id = PrintJob::first()->id;
        $claim = function () use ($id) {
            return \DB::table('print_jobs')->where('id', $id)->where('status', PrintJob::STATUS_PENDING)
                ->update(['status' => PrintJob::STATUS_PRINTING]);
        };
        $this->assertSame(1, $claim());
        $this->assertSame(0, $claim());
    }

    public function test_cetak_ulang_manual_jalur_escpos_membuat_pekerjaan_salinan()
    {
        $this->ambil();
        $t = Ticket::first();
        $this->get('/kiosk/cetak-ulang?key=' . $this->key)->assertOk()->assertSee('Cetak ulang struk');

        $this->post('/kiosk/cetak-ulang?key=' . $this->key, ['service_id' => $this->service->id, 'number' => '1'])
            ->assertRedirect(route('kiosk.tiket', ['token' => $t->public_token, 'key' => $this->key]));

        $this->assertSame(2, PrintJob::count());
        $this->assertSame([0, 1], PrintJob::orderBy('copy')->pluck('copy')->all());
        $this->assertSame(1, Ticket::count(), 'cetak ulang tidak menerbitkan nomor baru');
        $this->assertSame(1, (int) $t->fresh()->reprint_count);
        $this->assertDatabaseHas('ticket_events', ['ticket_id' => $t->id, 'event_type' => 'REPRINTED']);

        $worker = $this->dummyWorker($conn);
        $this->assertSame(2, $worker->runBatch()['printed']);
        $this->assertStringContainsString('CETAK ULANG', $conn->data);
        $this->assertSame(1, substr_count($conn->data, 'CETAK ULANG'), 'hanya salinan yang diberi tanda');
    }

    public function test_cetak_ulang_manual_jalur_chrome_membuka_halaman_dan_mencetak()
    {
        $this->ambil('&cetak=chrome');
        $t = Ticket::first();
        Carbon::setTestNow(now()->addMinutes(30)); // jauh melewati jendela 10 menit tiket baru

        $this->get('/kiosk/tiket/' . $t->public_token . '?key=' . $this->key)->assertNotFound();
        $this->post('/kiosk/cetak-ulang?key=' . $this->key . '&cetak=chrome', ['service_id' => $this->service->id, 'number' => '001'])
            ->assertRedirect();
        $this->assertSame(0, PrintJob::count());

        $this->get('/kiosk/tiket/' . $t->public_token . '?key=' . $this->key . '&cetak=chrome')->assertOk()
            ->assertSee('Cetak ulang struk')->assertSee('CETAK ULANG (salinan, bukan nomor baru)')->assertSee('PRINT_CHROME = true', false);
    }

    public function test_cetak_ulang_ditolak_untuk_nomor_tak_dikenal_tak_aktif_dan_melebihi_batas()
    {
        $this->ambil();
        $t = Ticket::first();
        $url = '/kiosk/cetak-ulang?key=' . $this->key;

        $this->post($url, ['service_id' => $this->service->id, 'number' => '9'])
            ->assertRedirect(route('kiosk.ulang', ['key' => $this->key]))->assertSessionHas('galat');
        $this->post($url, ['service_id' => $this->service->id, 'number' => ''])->assertSessionHasErrors('number');
        $this->assertSame(0, (int) $t->fresh()->reprint_count);

        for ($i = 1; $i <= 3; $i++) {
            $this->post($url, ['service_id' => $this->service->id, 'number' => '1']);
        }
        $this->assertSame(3, (int) $t->fresh()->reprint_count);
        $this->post($url, ['service_id' => $this->service->id, 'number' => '1'])
            ->assertRedirect(route('kiosk.index', ['key' => $this->key]))->assertSessionHas('galat');
        $this->assertSame(3, (int) $t->fresh()->reprint_count);
        $this->assertSame(4, PrintJob::count(), 'struk pertama + 3 salinan');

        Ticket::where('id', $t->id)->update(['status' => Ticket::STATUS_DONE, 'reprint_count' => 0]);
        $this->post($url, ['service_id' => $this->service->id, 'number' => '1'])->assertSessionHas('galat');
        $this->assertSame(0, (int) $t->fresh()->reprint_count);
    }

    public function test_cetak_ulang_wajib_kunci_kiosk()
    {
        $this->get('/kiosk/cetak-ulang')->assertForbidden();
        $this->post('/kiosk/cetak-ulang', ['service_id' => 1, 'number' => '1'])->assertForbidden();
    }

    public function test_monitor_admin_memperingatkan_cetak_bermasalah()
    {
        $admin = \App\Models\User::create(["name" => "a", "username" => "adm", "password" => "x", "role" => "admin", "is_active" => true]);
        $this->actingAs($admin)->get("/admin/monitor")->assertOk()->assertDontSee("Cetak struk kiosk bermasalah");

        $this->ambil();
        PrintJob::first()->update(["status" => PrintJob::STATUS_FAILED]);
        $this->actingAs($admin)->get("/admin/monitor")->assertSee("Cetak struk kiosk bermasalah");
    }

    public function test_struk_uji_dan_ascii()
    {
        $conn = new SpyConnector();
        $printer = new \Mike42\Escpos\Printer($conn);
        EscposReceipt::render($printer, EscposReceipt::testLines(), 48, false);
        $printer->close();
        $this->assertStringContainsString('Uji Cetak', $conn->data);
        $this->assertStringNotContainsString("\x1d\x56", $conn->data);
        $this->assertSame('Cafe 5', EscposReceipt::ascii("Caf\u{00e9} 5\u{2022}"));
    }
}
