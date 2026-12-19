<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\Setting;
use App\Models\Ticket;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KioskTest extends TestCase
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

    public function test_tanpa_kunci_ditolak()
    {
        $this->get('/kiosk')->assertForbidden();
        $this->get('/kiosk?key=salah')->assertForbidden();
        $this->post('/kiosk/layanan/' . $this->service->id, [])->assertForbidden();
    }

    public function test_kunci_belum_diatur_menolak_semua()
    {
        Setting::where('key', 'kiosk_key')->delete();
        $this->get('/kiosk?key=')->assertForbidden();
    }

    public function test_daftar_layanan_dengan_status()
    {
        $this->get('/kiosk?key=' . $this->key)->assertOk()->assertSee('Layanan A')->assertSee('Menunggu: 0 orang');

        Carbon::setTestNow(Carbon::parse('2026-12-10 12:30:00', 'Asia/Makassar'));
        $this->get('/kiosk?key=' . $this->key)->assertSee('Istirahat sampai 13.00. Nomor tetap bisa diambil');

        Carbon::setTestNow(Carbon::parse('2026-12-10 16:00:00', 'Asia/Makassar'));
        $this->get('/kiosk?key=' . $this->key)->assertSee('Sudah tutup')->assertDontSee('/kiosk/layanan/');
    }

    public function test_ambil_nomor_reguler_dan_prioritas_lalu_struk()
    {
        $r = $this->post('/kiosk/layanan/' . $this->service->id . '?key=' . $this->key, ['category' => '']);
        $t = Ticket::first();
        $this->assertSame('A-001', $t->ticket_number);
        $this->assertSame('kiosk', $t->source);
        $this->assertNull($t->phone);
        $r->assertRedirect(route('kiosk.tiket', ['token' => $t->public_token, 'key' => $this->key]));

        $this->get('/kiosk/tiket/' . $t->public_token . '?key=' . $this->key . '&cetak=chrome')
            ->assertOk()->assertSee('A-001')->assertSee('Di depan Anda: 0 orang')->assertSee('class="receipt"', false);

        $this->post('/kiosk/layanan/' . $this->service->id . '?key=' . $this->key, ['category' => 'LANSIA']);
        $p = Ticket::where('ticket_number', 'A-002')->first();
        $this->assertTrue((bool) $p->is_priority);
        $this->get('/kiosk/tiket/' . $p->public_token . '?key=' . $this->key . '&cetak=chrome')->assertSee('Prioritas · Lansia');
    }

    public function test_jenis_prioritas_tidak_dikenal_ditolak()
    {
        $this->post('/kiosk/layanan/' . $this->service->id . '?key=' . $this->key, ['category' => 'VIP'])
            ->assertSessionHas('galat');
        $this->assertSame(0, Ticket::count());
    }

    public function test_layanan_ditutup_tidak_bisa_dipilih_atau_diambil()
    {
        \App\Models\ServiceClosure::create(['closure_date' => '2026-12-10', 'service_id' => null, 'reason' => 'Libur uji', 'created_by' => \App\Models\User::create([
            'name' => 'a', 'username' => 'a', 'password' => 'x', 'role' => 'admin', 'is_active' => true,
        ])->id]);
        $this->get('/kiosk/layanan/' . $this->service->id . '?key=' . $this->key)->assertRedirect();
        $this->post('/kiosk/layanan/' . $this->service->id . '?key=' . $this->key, ['category' => ''])->assertSessionHas('galat');
        $this->assertSame(0, Ticket::count());
    }

    public function test_halaman_tiket_kiosk_hanya_terbuka_10_menit_setelah_terbit()
    {
        $t = (new \App\Services\Queue\TicketIssuer())->issue($this->service, 'kiosk');
        $this->get('/kiosk/tiket/' . $t->public_token . '?key=' . $this->key)->assertOk();

        Carbon::setTestNow(now()->addMinutes(11));
        $this->get('/kiosk/tiket/' . $t->public_token . '?key=' . $this->key)->assertNotFound();
    }

    public function test_halaman_kiosk_tidak_dicache_perantara()
    {
        $this->assertStringContainsString('no-cache', $this->get('/kiosk?key=' . $this->key)->headers->get('Cache-Control'));
    }
}
