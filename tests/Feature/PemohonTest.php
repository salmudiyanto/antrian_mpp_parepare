<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\OnlineRegistration;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Queue\CounterSessions;
use App\Services\Queue\Registrations;
use App\Services\Queue\TicketCaller;
use App\Services\Queue\TicketIssuer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PemohonTest extends TestCase
{
    use RefreshDatabase;

    private $service;
    private $counter;
    private $op;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Asia/Makassar'));
        RateLimiter::clear('online-issue|127.0.0.1');
        $this->service = Service::create(['code' => 'A', 'name' => 'Layanan A', 'priority_ratio' => 3, 'is_active' => true, 'requirements' => "KTP\nKK"]);
        ServiceSchedule::create(['service_id' => $this->service->id, 'weekday' => 4, 'open_time' => '08:00:00', 'close_time' => '15:00:00', 'break_start' => '12:00:00', 'break_end' => '13:00:00']);
        $this->counter = Counter::create(['service_id' => $this->service->id, 'number' => 1, 'name' => 'Loket 1', 'is_active' => true]);
        $this->op = User::create(['name' => 'Op', 'username' => 'op', 'password' => Hash::make('x'), 'role' => 'operator', 'is_active' => true]);
        $this->op->services()->attach($this->service->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function post_ambil($name = 'Budi Santoso', $phone = '081234567890')
    {
        return $this->post('/ambil/' . $this->service->id, ['name' => $name, 'phone' => $phone]);
    }

    public function test_beranda_menampilkan_layanan_dan_catatan_prioritas()
    {
        $this->get('/')->assertOk()->assertSee('Layanan A')->assertSee('Buka sampai 15.00 · 0 orang menunggu')
            ->assertSee('tidak tersedia lewat web')->assertSee('/ambil/' . $this->service->id, false);
        $this->get('/ambil/' . $this->service->id)->assertOk()->assertSee('Persyaratan');
    }

    public function test_layanan_tutup_tanpa_tombol()
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 16:00:00', 'Asia/Makassar'));
        $this->get('/')->assertSee('Sudah tutup')->assertDontSee('orang menunggu')->assertDontSee('/ambil/' . $this->service->id, false);
        $this->get('/ambil/' . $this->service->id)->assertRedirect('/');
    }

    private function daftar($name = 'Budi Santoso', $phone = '081234567890')
    {
        $this->post_ambil($name, $phone);

        return OnlineRegistration::where('phone', '62' . ltrim($phone, '0'))->latest('id')->first();
    }

    public function test_daftar_online_menghasilkan_qr_dan_belum_mengambil_nomor()
    {
        $r = $this->post_ambil();
        $reg = OnlineRegistration::first();

        $r->assertRedirect('/daftar/' . $reg->token);
        $this->assertSame(0, Ticket::count(), 'mendaftar tidak boleh menerbitkan nomor antrean');
        $this->assertSame('Budi Santoso', $reg->customer_name);
        $this->assertSame('6281234567890', $reg->phone);
        $this->assertSame('REGISTERED', $reg->status);

        $page = $this->get('/daftar/' . $reg->token)->assertOk()->assertSee('Pendaftaran berhasil')->assertSee('pemindai di mesin kiosk');
        $this->assertStringContainsString('<svg', $page->getContent());
        $this->assertStringNotContainsString('A-001', $page->getContent());
    }

    public function test_setelah_qr_dipindai_halaman_daftar_beralih_ke_tiket()
    {
        $reg = $this->daftar();
        $this->getJson('/daftar/' . $reg->token . '/data')->assertJson(['status' => 'REGISTERED', 'url' => null]);

        $ticket = (new Registrations())->claim($reg->qrPayload());
        $this->get('/daftar/' . $reg->token)->assertRedirect('/tiket/' . $ticket->public_token);
        $this->getJson('/daftar/' . $reg->token . '/data')->assertJson(['status' => 'CLAIMED', 'url' => url('/tiket/' . $ticket->public_token)]);
        $this->get('/tiket/' . $ticket->public_token)->assertOk()->assertSee('A-001')->assertSee('Di depan Anda:')->assertSee('Menunggu');
    }

    public function test_galat_menyebut_sebab_dan_contoh()
    {
        $this->post_ambil('', '081234567890')->assertSessionHasErrors('name');
        $this->post_ambil('Budi', '123')->assertSessionHasErrors(['phone' => 'Nomor WhatsApp tidak valid. Contoh: 08xxxxxxxxxx.']);
        $this->assertSame(0, OnlineRegistration::count());
    }

    public function test_satu_wa_satu_pendaftaran_aktif()
    {
        $reg = $this->daftar();
        // Sesi yang sama kembali ke QR yang ada; perangkat lain mendapat galat di kolom nomor.
        $this->post_ambil('Budi')->assertRedirect('/daftar/' . $reg->token);
        $this->flushSession();
        $this->post_ambil('Orang Lain')->assertSessionHasErrors('phone');
        $this->assertSame(1, OnlineRegistration::count());
    }

    public function test_tidak_bisa_mendaftar_bila_wa_sudah_punya_antrean_aktif()
    {
        $reg = $this->daftar();
        (new Registrations())->claim($reg->qrPayload());
        $this->flushSession();
        $this->post_ambil('Budi Lagi')->assertSessionHasErrors('phone');
        $this->assertSame(1, OnlineRegistration::count());
    }

    public function test_batas_pendaftaran_per_jam()
    {
        Setting::updateOrCreate(['key' => 'online_rate_limit_per_hour'], ['value' => '2']);
        $this->post_ambil('A', '081200000001');
        $this->post_ambil('B', '081200000002');
        $this->post_ambil('C', '081200000003')->assertSessionHas('galat');
        $this->assertSame(2, OnlineRegistration::count());
    }

    public function test_tiket_berubah_saat_dipanggil_dan_data_polling()
    {
        $reg = $this->daftar();
        $t = (new Registrations())->claim($reg->qrPayload());
        (new CounterSessions())->start($this->op, $this->counter);
        (new TicketCaller())->callNext($this->op, $this->counter);

        $this->get('/tiket/' . $t->public_token)->assertSee('Giliran Anda')->assertSee('Silakan menuju Loket 1')->assertSee('Panggilan ke 1 dari 3');
        $d = $this->getJson('/tiket/' . $t->public_token . '/data')->assertOk()->json();
        $this->assertSame('CALLED', $d['status']);
        $this->assertSame('A-001', $d['now_calling']);
    }

    public function test_posisi_antrean_dan_tidak_ada_data_pribadi_di_polling()
    {
        $issuer = new TicketIssuer();
        $issuer->issue($this->service, 'kiosk');
        $issuer->issue($this->service, 'kiosk');
        $t = (new Registrations())->claim($this->daftar()->qrPayload());
        $body = $this->get('/tiket/' . $t->public_token . '/data');
        $this->assertSame(2, $body->json('ahead'));
        $this->assertStringNotContainsString('Budi', $body->getContent());
        $this->assertStringNotContainsString('6281234567890', $body->getContent());
    }

    public function test_qr_kedaluwarsa_ditampilkan_tanpa_qr()
    {
        $reg = $this->daftar();
        Carbon::setTestNow(Carbon::parse('2026-12-10 15:30:00', 'Asia/Makassar'));
        $page = $this->get('/daftar/' . $reg->token)->assertOk()->assertSee('QR sudah kedaluwarsa');
        $this->assertStringNotContainsString('<svg', $page->getContent());
    }
    public function test_token_salah_404()
    {
        $this->get('/tiket/' . str_repeat('x', 32))->assertNotFound();
    }
}
