<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\Service;
use App\Models\ServiceClosure;
use App\Models\ServiceSchedule;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Queue\CounterSessions;
use App\Services\Queue\QueueControl;
use App\Services\Queue\QueueException;
use App\Services\Queue\TicketCaller;
use App\Services\Queue\TicketIssuer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class QueueTest extends TestCase
{
    use RefreshDatabase;

    /** @var Service */
    private $service;
    /** @var Counter */
    private $counter;
    /** @var User */
    private $op;

    protected function setUp(): void
    {
        parent::setUp();
        // Kamis 10 Des 2026, 10:00 WITA: jam kerja, di luar istirahat.
        $this->freeze('2026-12-10 10:00:00');

        $this->service = Service::create(['code' => 'A', 'name' => 'Layanan A', 'priority_ratio' => 3, 'is_active' => true]);
        ServiceSchedule::create([
            'service_id' => $this->service->id, 'weekday' => 4,
            'open_time' => '08:00:00', 'close_time' => '15:00:00',
            'break_start' => '12:00:00', 'break_end' => '13:00:00',
        ]);
        $this->counter = Counter::create(['service_id' => $this->service->id, 'number' => 1, 'name' => 'Loket 1', 'is_active' => true]);
        $this->op = $this->makeOperator('op1', $this->service);
        (new CounterSessions())->start($this->op, $this->counter);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function freeze($datetime)
    {
        Carbon::setTestNow(Carbon::parse($datetime, 'Asia/Makassar'));
    }

    private function makeOperator($username, Service $service)
    {
        $u = User::create([
            'name' => 'Petugas ' . $username, 'username' => $username,
            'password' => Hash::make('x'), 'role' => User::ROLE_OPERATOR, 'is_active' => true,
        ]);
        $u->services()->attach($service->id);

        return $u;
    }

    private function makeAdmin()
    {
        return User::create([
            'name' => 'Admin', 'username' => 'adm', 'password' => Hash::make('x'),
            'role' => User::ROLE_ADMIN, 'is_active' => true,
        ]);
    }

    private function kiosk($category = null)
    {
        return (new TicketIssuer())->issue($this->service, Ticket::SOURCE_KIOSK, ['priority_category' => $category]);
    }

    private function online($phone = '081234567890', $name = 'Budi')
    {
        return (new TicketIssuer())->issue($this->service, Ticket::SOURCE_ONLINE, ['name' => $name, 'phone' => $phone]);
    }

    private function callNext()
    {
        return (new TicketCaller())->callNext($this->op, $this->counter);
    }

    private function assertReason($reason, callable $fn)
    {
        try {
            $fn();
        } catch (QueueException $e) {
            $this->assertSame($reason, $e->reason);

            return;
        }
        $this->fail('QueueException ' . $reason . ' tidak dilempar.');
    }

    public function test_nomor_berurutan_dan_formatnya()
    {
        $a = $this->kiosk();
        $b = $this->kiosk();
        $this->assertSame('A-001', $a->ticket_number);
        $this->assertSame('A-002', $b->ticket_number);
        $this->assertSame(1000, (int) $a->queue_rank);
        $this->assertSame(2000, (int) $b->queue_rank);
        $this->assertSame(2, (int) DB::table('service_day_state')->value('last_seq'));
    }

    public function test_online_wajib_nama_dan_wa_valid()
    {
        $this->assertReason('NAME_REQUIRED', function () {
            $this->online('081234567890', '  ');
        });
        $this->assertReason('PHONE_INVALID', function () {
            $this->online('12345');
        });
        $t = $this->online('0812-3456-7890');
        $this->assertSame('6281234567890', $t->phone);
    }

    public function test_satu_wa_satu_tiket_aktif_per_layanan()
    {
        $this->online('081234567890');
        $this->assertReason('ALREADY_ACTIVE', function () {
            $this->online('081234567890', 'Budi lagi');
        });
    }

    public function test_prioritas_hanya_dari_kios()
    {
        $this->assertReason('PRIORITY_ONLY_KIOSK', function () {
            (new TicketIssuer())->issue($this->service, Ticket::SOURCE_ONLINE, [
                'name' => 'Ani', 'phone' => '081200000001', 'priority_category' => 'LANSIA',
            ]);
        });
        $t = $this->kiosk('LANSIA');
        $this->assertTrue((bool) $t->is_priority);
    }

    public function test_tidak_terbit_saat_tutup_libur_atau_ditutup_petugas()
    {
        $this->freeze('2026-12-10 07:00:00');
        $this->assertReason('NOT_OPEN_YET', function () {
            $this->kiosk();
        });

        $this->freeze('2026-12-10 15:30:00');
        $this->assertReason('PAST_CLOSE', function () {
            $this->kiosk();
        });

        $this->freeze('2026-12-10 10:00:00');
        ServiceClosure::create(['closure_date' => '2026-12-10', 'service_id' => null, 'reason' => 'Libur uji', 'created_by' => $this->op->id]);
        $this->assertReason('HOLIDAY', function () {
            $this->kiosk();
        });
        ServiceClosure::query()->delete();

        (new QueueControl())->closeIssuing($this->op, $this->service, 'KUOTA_PENUH');
        $this->assertReason('ISSUING_CLOSED', function () {
            $this->kiosk();
        });
        (new QueueControl())->openIssuing($this->op, $this->service);
        $this->assertNotNull($this->kiosk());
    }

    public function test_istirahat_menghentikan_panggilan_tapi_bukan_penerbitan()
    {
        $this->kiosk();
        $this->freeze('2026-12-10 12:30:00');
        $this->assertNotNull($this->kiosk());
        $this->assertReason('ON_BREAK', function () {
            $this->callNext();
        });
        $this->freeze('2026-12-10 13:05:00');
        $this->assertSame('A-001', $this->callNext()->ticket_number);
    }

    public function test_panggil_berikutnya_urut_dan_loket_sibuk()
    {
        $this->kiosk();
        $this->kiosk();
        $first = $this->callNext();
        $this->assertSame('A-001', $first->ticket_number);
        $this->assertSame(Ticket::STATUS_CALLED, $first->status);
        $this->assertReason('COUNTER_BUSY', function () {
            $this->callNext();
        });
    }

    public function test_tanpa_antrean()
    {
        $this->assertReason('NO_QUEUE', function () {
            $this->callNext();
        });
    }

    public function test_penjaga_prioritas_setelah_tiga_berturut_satu_reguler()
    {
        $reg = $this->kiosk(); // A-001 reguler
        for ($i = 0; $i < 5; $i++) {
            $this->kiosk('LANSIA');
        }
        $caller = new TicketCaller();
        $order = [];
        for ($i = 0; $i < 5; $i++) {
            $t = $this->callNext();
            $order[] = $t->ticket_number;
            $caller->startServing($this->op, $t);
            $caller->setName($this->op, $t, 'Warga ' . $i);
            $caller->finish($this->op, $t);
        }
        // 3 prioritas, lalu 1 reguler, lalu prioritas lagi.
        $this->assertSame(['A-002', 'A-003', 'A-004', 'A-001', 'A-005'], $order);
    }

    public function test_selesai_wajib_nama()
    {
        $this->kiosk();
        $caller = new TicketCaller();
        $t = $this->callNext();
        $caller->startServing($this->op, $t);
        $this->assertReason('NAME_REQUIRED', function () use ($caller, $t) {
            $caller->finish($this->op, $t);
        });
        $caller->setName($this->op, $t, '  Siti   Aminah ');
        $done = $caller->finish($this->op, $t);
        $this->assertSame(Ticket::STATUS_DONE, $done->status);
        $this->assertSame('Siti Aminah', $done->customer_name);
    }

    public function test_status_tidak_boleh_loncat()
    {
        $this->kiosk();
        $caller = new TicketCaller();
        $t = $this->callNext();
        $this->assertReason('BAD_STATUS', function () use ($caller, $t) {
            $caller->finish($this->op, $t);
        });
        $caller->skip($this->op, $t);
        $this->assertReason('BAD_STATUS', function () use ($caller, $t) {
            $caller->startServing($this->op, $t);
        });
    }

    public function test_panggil_ulang_dibatasi()
    {
        Setting::updateOrCreate(['key' => 'max_recall'], ['value' => '2']);
        $this->kiosk();
        $caller = new TicketCaller();
        $t = $this->callNext();
        $caller->recall($this->op, $t);
        $this->assertReason('RECALL_LIMIT', function () use ($caller, $t) {
            $caller->recall($this->op, $t);
        });
    }

    public function test_sisipkan_kembali_menjadi_berikutnya_di_kelasnya()
    {
        $this->kiosk();
        $this->kiosk();
        $this->kiosk();
        $caller = new TicketCaller();
        $t = $this->callNext();
        $caller->skip($this->op, $t);
        $caller->reactivate($this->op, $t);
        $this->assertSame('A-001', $this->callNext()->ticket_number);
    }

    public function test_turunkan_prioritas()
    {
        $p = $this->kiosk('IBU_HAMIL');
        $d = (new TicketCaller())->demote($this->op, $p);
        $this->assertFalse((bool) $d->is_priority);
        $this->assertSame($this->op->id, (int) $d->demoted_by);
        $this->assertReason('NOT_PRIORITY', function () use ($p) {
            (new TicketCaller())->demote($this->op, $p);
        });
    }

    public function test_petugas_lain_tidak_bisa_mengubah_tiket_loket_ini()
    {
        $this->kiosk();
        $t = $this->callNext();

        $counter2 = Counter::create(['service_id' => $this->service->id, 'number' => 2, 'name' => 'Loket 2', 'is_active' => true]);
        $op2 = $this->makeOperator('op2', $this->service);
        (new CounterSessions())->start($op2, $counter2);

        $this->assertReason('NOT_YOUR_COUNTER', function () use ($op2, $t) {
            (new TicketCaller())->startServing($op2, $t);
        });
    }

    public function test_petugas_layanan_lain_ditolak()
    {
        $other = Service::create(['code' => 'B', 'name' => 'Layanan B', 'priority_ratio' => 3, 'is_active' => true]);
        $stranger = $this->makeOperator('op3', $other);
        $this->assertReason('NOT_ASSIGNED', function () use ($stranger) {
            (new CounterSessions())->start($stranger, $this->counter);
        });
    }

    public function test_satu_loket_satu_petugas_aktif()
    {
        $op2 = $this->makeOperator('op2', $this->service);
        $this->assertReason('COUNTER_TAKEN', function () use ($op2) {
            (new CounterSessions())->start($op2, $this->counter);
        });
    }

    public function test_pindah_loket_menutup_sesi_lama()
    {
        $c2 = Counter::create(['service_id' => $this->service->id, 'number' => 2, 'name' => 'Loket 2', 'is_active' => true]);
        (new CounterSessions())->start($this->op, $c2);
        $this->assertSame(1, DB::table('counter_sessions')->whereNull('ended_at')->count());
        $this->assertSame($c2->id, (int) (new CounterSessions())->active($this->op)->counter_id);
    }

    public function test_tutup_loket_memblokir_panggilan_dan_ditolak_bila_sibuk()
    {
        $this->kiosk();
        $control = new QueueControl();
        $control->closeCounter($this->op, $this->counter, 'KELUAR_LOKET');
        $this->assertReason('COUNTER_CLOSED', function () {
            $this->callNext();
        });
        $control->openCounter($this->op, $this->counter);
        $this->callNext();
        $this->assertReason('COUNTER_BUSY', function () use ($control) {
            $control->closeCounter($this->op, $this->counter, 'ISTIRAHAT');
        });
    }

    public function test_tutup_nomor_oleh_admin_hanya_dibuka_admin()
    {
        $admin = $this->makeAdmin();
        $control = new QueueControl();
        $control->closeIssuing($admin, $this->service, 'KENDALA_SISTEM', 'uji');
        $this->assertReason('CLOSED_BY_ADMIN', function () use ($control) {
            $control->openIssuing($this->op, $this->service);
        });
        $control->openIssuing($admin, $this->service);
        $this->assertSame(2, DB::table('queue_control_logs')->count());
    }

    public function test_alasan_tutup_harus_dikenal()
    {
        $this->assertReason('BAD_REASON', function () {
            (new QueueControl())->closeIssuing($this->op, $this->service, 'ASAL');
        });
    }

    public function test_wa_masuk_outbox_tanpa_duplikat()
    {
        $t = $this->online('081234567890');
        $this->assertSame(1, DB::table('wa_outbox')->where('ticket_id', $t->id)->where('message_type', 'TICKET_ISSUED')->count());
        $this->callNext();
        $this->assertSame(1, DB::table('wa_outbox')->where('ticket_id', $t->id)->where('message_type', 'CALLED')->count());
        // Tiket kios tidak punya nomor: tidak ada pesan.
        $k = $this->kiosk();
        $this->assertSame(0, DB::table('wa_outbox')->where('ticket_id', $k->id)->count());
    }
}
