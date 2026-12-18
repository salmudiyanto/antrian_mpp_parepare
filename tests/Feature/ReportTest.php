<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Queue\CounterSessions;
use App\Services\Queue\TicketCaller;
use App\Services\Queue\TicketIssuer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private $a;
    private $b;
    private $op;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00', 'Asia/Makassar'));
        foreach (['a' => 'A', 'b' => 'B'] as $prop => $code) {
            $s = Service::create(['code' => $code, 'name' => 'Layanan ' . $code, 'priority_ratio' => 3, 'is_active' => true]);
            ServiceSchedule::create(['service_id' => $s->id, 'weekday' => 4, 'open_time' => '08:00:00', 'close_time' => '15:00:00']);
            Counter::create(['service_id' => $s->id, 'number' => 1, 'name' => 'Loket ' . $code, 'is_active' => true]);
            $this->$prop = $s;
        }
        $this->op = $this->user('op', 'operator');
        $this->op->services()->attach([$this->a->id, $this->b->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user($name, $role)
    {
        return User::create(['name' => $name, 'username' => $name, 'password' => Hash::make('x'), 'role' => $role, 'is_active' => true]);
    }

    /** Layani satu tiket penuh: terbit 09:00, dipanggil 09:10, mulai 09:11, selesai 09:21. */
    private function serve(Service $service, $source = 'kiosk', $name = 'Warga', $phone = null)
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00', 'Asia/Makassar'));
        $issuer = new TicketIssuer();
        $t = $source === 'online'
            ? $issuer->issue($service, 'online', ['name' => $name, 'phone' => $phone])
            : $issuer->issue($service, 'kiosk');

        $counter = Counter::where('service_id', $service->id)->first();
        (new CounterSessions())->start($this->op, $counter);
        $caller = new TicketCaller();
        Carbon::setTestNow(Carbon::parse('2026-12-10 09:10:00', 'Asia/Makassar'));
        $caller->callNext($this->op, $counter);
        Carbon::setTestNow(Carbon::parse('2026-12-10 09:11:00', 'Asia/Makassar'));
        $caller->startServing($this->op, $t);
        $caller->setName($this->op, $t, $name);
        Carbon::setTestNow(Carbon::parse('2026-12-10 09:21:00', 'Asia/Makassar'));
        $caller->finish($this->op, $t);

        return $t;
    }

    public function test_akses_per_peran()
    {
        $op = $this->op;
        $this->get('/laporan')->assertRedirect(route('login'));
        $this->actingAs($op)->get('/laporan')->assertForbidden();
        $this->actingAs($op)->get('/laporan/unduh')->assertForbidden();
        foreach (['admin', 'kepala_mpp', 'pimpinan'] as $role) {
            $this->actingAs($this->user('u' . $role, $role))->get('/laporan')->assertOk();
        }
    }

    public function test_rekap_menghitung_rata_rata_menunggu_dan_dilayani()
    {
        $this->serve($this->a);
        $this->serve($this->a, 'online', 'Siti', '081234567890');
        $r = $this->actingAs($this->user('adm', 'admin'))->get('/laporan?from=2026-12-10&to=2026-12-10');

        $r->assertOk()->assertSee('Tiket terbit')->assertSee('10 menit'); // menunggu 09:00-09:10 dan dilayani 09:11-09:21 sama-sama 10 menit
        $r->assertViewHas('sum', function ($s) {
            return (int) $s->total === 2 && (int) $s->done === 2 && (int) $s->online === 1 && (int) $s->kiosk === 1
                && (int) round($s->avg_wait) === 600 && (int) round($s->avg_service) === 600;
        });
    }

    public function test_pimpinan_hanya_melihat_layanannya_dan_nomor_tersamar()
    {
        $this->serve($this->a, 'online', 'Siti Aminah', '081234567890');
        $this->serve($this->b, 'online', 'Orang Layanan B', '081200000009');

        $pim = $this->user('pim', 'pimpinan');
        $pim->services()->attach($this->a->id);

        $body = $this->actingAs($pim)->get('/laporan?from=2026-12-10&to=2026-12-10')->assertOk()->getContent();
        $this->assertStringContainsString('Siti Aminah', $body);
        $this->assertStringNotContainsString('Orang Layanan B', $body);
        $this->assertStringContainsString('6281******890', $body);
        $this->assertStringNotContainsString('6281234567890', $body);

        // Memaksa layanan lain lewat parameter ditolak di server.
        $this->actingAs($pim)->get('/laporan?service_id=' . $this->b->id)->assertForbidden();
        $this->actingAs($pim)->get('/laporan/unduh?service_id=' . $this->b->id)->assertForbidden();
    }

    public function test_kepala_mpp_dan_admin_melihat_semua_dengan_nomor_penuh()
    {
        $this->serve($this->a, 'online', 'Siti', '081234567890');
        $this->serve($this->b, 'online', 'Budi', '081200000009');
        foreach (['kepala_mpp', 'admin'] as $role) {
            $body = $this->actingAs($this->user('x' . $role, $role))->get('/laporan?from=2026-12-10&to=2026-12-10')->getContent();
            $this->assertStringContainsString('Siti', $body);
            $this->assertStringContainsString('Budi', $body);
            $this->assertStringContainsString('6281234567890', $body);
        }
    }

    public function test_csv_isi_pemisah_bom_dan_cakupan()
    {
        $this->serve($this->a, 'online', 'Siti', '081234567890');
        $this->serve($this->b, 'online', '=HYPERLINK("x")', '081200000009');

        $res = $this->actingAs($this->user('adm', 'admin'))->get('/laporan/unduh?from=2026-12-10&to=2026-12-10');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
        $csv = $res->streamedContent();

        $this->assertSame("\xEF\xBB\xBF", substr($csv, 0, 3));
        $lines = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        $this->assertCount(3, $lines); // judul + 2 tiket
        $this->assertStringStartsWith('Tanggal;Layanan;Nomor', $lines[0]);
        $row = str_getcsv($lines[1], ';');
        $this->assertSame(['2026-12-10', 'A Layanan A', 'A-001', 'Siti', '6281234567890', 'Online', '', 'Selesai'], array_slice($row, 0, 8));
        $this->assertSame(['10', '10', 'Loket A'], array_slice($row, 12, 3));
        $this->assertStringContainsString("'=HYPERLINK", $csv);  // rumus dinetralkan

        // Pimpinan: CSV juga tersamar dan terbatas.
        $pim = $this->user('pim', 'pimpinan');
        $pim->services()->attach($this->a->id);
        $mine = $this->actingAs($pim)->get('/laporan/unduh?from=2026-12-10&to=2026-12-10')->streamedContent();
        $this->assertStringContainsString('6281******890', $mine);
        $this->assertStringNotContainsString('6281234567890', $mine);
        $this->assertStringNotContainsString('HYPERLINK', $mine);
    }

    public function test_rentang_tidak_masuk_akal_ditolak()
    {
        $admin = $this->user('adm', 'admin');
        $this->actingAs($admin)->get('/laporan?from=2026-12-10&to=2026-12-01')->assertSessionHas('galat');
        $this->actingAs($admin)->get('/laporan?from=2020-01-01&to=2026-12-10')->assertSessionHas('galat');
        $this->actingAs($admin)->get('/laporan/unduh?from=2026-12-10&to=2026-12-01')->assertSessionHas('galat');
    }

    public function test_periode_kosong_menjelaskan_dan_tanggal_aneh_diabaikan()
    {
        $this->actingAs($this->user('adm', 'admin'))->get('/laporan?from=ngawur&to=2026-12-10')
            ->assertOk()->assertSee('Tidak ada tiket pada periode ini');
    }

    public function test_tiket_belum_selesai_dan_terlewat_dihitung()
    {
        $issuer = new TicketIssuer();
        $issuer->issue($this->a, 'kiosk');
        $t2 = $issuer->issue($this->a, 'kiosk');
        (new CounterSessions())->start($this->op, Counter::where('service_id', $this->a->id)->first());
        $caller = new TicketCaller();
        $caller->callNext($this->op, Counter::where('service_id', $this->a->id)->first());
        $caller->skip($this->op, Ticket::where('ticket_number', 'A-001')->first());

        $this->actingAs($this->user('adm', 'admin'))->get('/laporan?from=2026-12-10&to=2026-12-10')
            ->assertViewHas('sum', function ($s) {
                return (int) $s->total === 2 && (int) $s->skipped === 1 && (int) $s->unfinished === 1 && (int) $s->done === 0;
            });
    }
}
