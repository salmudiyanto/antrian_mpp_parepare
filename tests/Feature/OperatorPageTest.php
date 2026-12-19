<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Queue\TicketIssuer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OperatorPageTest extends TestCase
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
        ServiceSchedule::create(['service_id' => $this->service->id, 'weekday' => 4, 'open_time' => '08:00:00', 'close_time' => '15:00:00', 'break_start' => '12:00:00', 'break_end' => '13:00:00']);
        $this->counter = Counter::create(['service_id' => $this->service->id, 'number' => 1, 'name' => 'Loket 1', 'is_active' => true]);
        $this->op = User::create(['name' => 'Petugas Uji', 'username' => 'op', 'password' => Hash::make('x'), 'role' => 'operator', 'is_active' => true]);
        $this->op->services()->attach($this->service->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function kiosk($cat = null)
    {
        return (new TicketIssuer())->issue($this->service, Ticket::SOURCE_KIOSK, ['priority_category' => $cat]);
    }

    public function test_tanpa_sesi_diminta_memilih_loket_lalu_masuk_dashboard()
    {
        $this->actingAs($this->op)->get('/operator')->assertOk()->assertSee('Pilih meja Anda')->assertSee('Loket 1 · Meja 1');
        $this->actingAs($this->op)->post('/operator/loket', ['counter_id' => $this->counter->id])->assertRedirect('/operator');
        $this->actingAs($this->op)->get('/operator')->assertOk()->assertSee('Sedang dilayani')->assertSee('Tidak ada antrean yang menunggu');
    }

    public function test_alur_penuh_lewat_http()
    {
        $this->kiosk();
        $this->actingAs($this->op)->post('/operator/loket', ['counter_id' => $this->counter->id]);

        $this->actingAs($this->op)->post('/operator/panggil')->assertSessionHas('info');
        $t = Ticket::first();
        $this->assertSame('CALLED', $t->status);
        $this->actingAs($this->op)->get('/operator')->assertSee('A-001')->assertSee('Panggil ulang (1 dari 3)');

        $this->actingAs($this->op)->post('/operator/tiket/' . $t->id . '/mulai');
        $this->actingAs($this->op)->post('/operator/tiket/' . $t->id . '/selesai')
            ->assertSessionHas('galat', 'Isi nama pemohon dulu sebelum menyelesaikan tiket.');
        $this->actingAs($this->op)->post('/operator/tiket/' . $t->id . '/nama', ['customer_name' => 'Siti']);
        $this->actingAs($this->op)->post('/operator/tiket/' . $t->id . '/selesai')->assertSessionHas('info');
        $this->assertSame('DONE', $t->fresh()->status);
    }

    public function test_tutup_nomor_wajib_alasan()
    {
        $this->actingAs($this->op)->post('/operator/loket', ['counter_id' => $this->counter->id]);
        $this->actingAs($this->op)->post('/operator/nomor/tutup', [])->assertSessionHas('galat');
        $this->actingAs($this->op)->post('/operator/nomor/tutup', ['reason' => 'KUOTA_PENUH'])->assertSessionHas('info');
        $this->actingAs($this->op)->get('/operator')->assertSee('Nomor ditutup');
    }

    public function test_operator_lain_tidak_bisa_menyentuh_tiket_orang()
    {
        $this->kiosk();
        $this->actingAs($this->op)->post('/operator/loket', ['counter_id' => $this->counter->id]);
        $this->actingAs($this->op)->post('/operator/panggil');
        $t = Ticket::first();

        $other = User::create(['name' => 'Lain', 'username' => 'op2', 'password' => Hash::make('x'), 'role' => 'operator', 'is_active' => true]);
        $this->actingAs($other)->post('/operator/tiket/' . $t->id . '/mulai')->assertSessionHas('galat');
        $this->assertSame('CALLED', $t->fresh()->status);
    }

    public function test_peran_lain_ditolak()
    {
        $adm = User::create(['name' => 'A', 'username' => 'adm', 'password' => Hash::make('x'), 'role' => 'admin', 'is_active' => true]);
        $this->actingAs($adm)->get('/operator')->assertForbidden();
        $this->actingAs($adm)->post('/operator/panggil')->assertForbidden();
    }

    public function test_tombol_panggil_ikut_aktif_saat_antrean_baru_masuk_tanpa_muat_ulang()
    {
        $this->actingAs($this->op)->post('/operator/loket', ['counter_id' => $this->counter->id]);

        // Dashboard dibuka saat antrean kosong: tombol nonaktif.
        $page = $this->actingAs($this->op)->get('/operator');
        $this->assertMatchesRegularExpression('/id="btn-call"[^>]*disabled/', $page->getContent());
        $first = $this->actingAs($this->op)->getJson('/operator/daftar')->assertOk()->json();
        $this->assertFalse($first['can_call']);
        $this->assertSame('Tidak ada antrean yang menunggu.', $first['hint']);

        // Pemohon baru mengambil nomor; polling berikutnya (tanpa refresh) mengaktifkan tombol.
        $this->kiosk();
        $d = $this->actingAs($this->op)->getJson('/operator/daftar')->assertOk()->json();
        $this->assertTrue($d['can_call']);
        $this->assertSame('Berikutnya: A-001.', $d['hint']);
        $this->assertStringContainsString('A-001', $d['html']);

        // Setelah dipanggil, tombol kembali nonaktif.
        $this->actingAs($this->op)->post('/operator/panggil');
        $after = $this->actingAs($this->op)->getJson('/operator/daftar')->json();
        $this->assertFalse($after['can_call']);
        $this->assertNotSame($first['signature'], $after['signature']);
    }

    public function test_polling_menandai_perubahan_keadaan_jeda_dan_loket_ditutup()
    {
        $this->actingAs($this->op)->post('/operator/loket', ['counter_id' => $this->counter->id]);
        $this->kiosk();
        $sig = $this->actingAs($this->op)->getJson('/operator/daftar')->json('signature');

        $this->actingAs($this->op)->post('/operator/loket/tutup', ['reason' => 'KELUAR_LOKET']);
        $closed = $this->actingAs($this->op)->getJson('/operator/daftar')->json();
        $this->assertFalse($closed['can_call']);
        $this->assertNotSame($sig, $closed['signature']);
    }

    public function test_polling_butuh_sesi_loket()
    {
        $this->actingAs($this->op)->getJson('/operator/daftar')->assertNotFound();
    }
}
