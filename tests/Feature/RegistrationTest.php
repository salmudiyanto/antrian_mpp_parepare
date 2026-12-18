<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\OnlineRegistration;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Queue\QueueControl;
use App\Services\Queue\QueueException;
use App\Services\Queue\Registrations;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationTest extends TestCase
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
        ServiceSchedule::create(['service_id' => $this->service->id, 'weekday' => 4, 'open_time' => '08:00:00', 'close_time' => '15:00:00']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function register($name = 'Siti', $phone = '081234567890')
    {
        return (new Registrations())->create($this->service, $name, $phone, '10.0.0.5');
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

    public function test_mendaftar_tidak_menerbitkan_nomor_dan_tidak_menyentuh_antrean()
    {
        $reg = $this->register();
        $this->assertSame(0, Ticket::count());
        $this->assertSame(0, DB::table('service_day_state')->count());
        $this->assertSame(0, DB::table('wa_outbox')->count());
        $this->assertSame(32, strlen($reg->token));
        $this->assertSame('2026-12-10 15:00:00', $reg->expires_at->format('Y-m-d H:i:s'));
        $this->assertSame('MPP' . strtoupper($reg->token), $reg->qrPayload());
    }

    public function test_nomor_terbit_saat_qr_dipindai_dengan_data_dari_pendaftaran()
    {
        $reg = $this->register('Siti Aminah', '0812-3456-7890');
        $t = (new Registrations())->claim($reg->qrPayload());

        $this->assertSame('A-001', $t->ticket_number);
        $this->assertSame('online', $t->source);
        $this->assertSame('Siti Aminah', $t->customer_name);
        $this->assertSame('6281234567890', $t->phone);
        $this->assertSame('10.0.0.5', $t->created_ip);
        $this->assertSame('CLAIMED', $reg->fresh()->status);
        $this->assertSame($t->id, (int) $reg->fresh()->ticket_id);
        // Pesan WA "tiket terbit" baru dikirim sekarang, bukan saat mendaftar.
        $this->assertSame(1, DB::table('wa_outbox')->where('ticket_id', $t->id)->where('message_type', 'TICKET_ISSUED')->count());
    }

    public function test_urutan_antrean_mengikuti_waktu_pindai_bukan_waktu_daftar()
    {
        $first = $this->register('Pertama', '081200000001');
        $second = $this->register('Kedua', '081200000002');
        $this->assertSame('A-001', (new Registrations())->claim($second->qrPayload())->ticket_number);
        $this->assertSame('A-002', (new Registrations())->claim($first->qrPayload())->ticket_number);
    }

    public function test_qr_hanya_sekali_pakai()
    {
        $reg = $this->register();
        (new Registrations())->claim($reg->qrPayload());
        $this->assertReason('QR_USED', function () use ($reg) {
            (new Registrations())->claim($reg->qrPayload());
        });
        $this->assertSame(1, Ticket::count());
    }

    public function test_pemindaian_tidak_peka_huruf_besar_kecil_dan_spasi()
    {
        $reg = $this->register();
        $t = (new Registrations())->claim("  mpp" . $reg->token . " \n");
        $this->assertSame('A-001', $t->ticket_number);
    }

    public function test_qr_tidak_dikenal_atau_salah_bentuk()
    {
        foreach (['', 'halo', 'MPP123', 'MPP' . str_repeat('A', 32), 'https://x.test/' . str_repeat('a', 32)] as $bad) {
            $this->assertReason('QR_UNKNOWN', function () use ($bad) {
                (new Registrations())->claim($bad);
            });
        }
    }

    public function test_qr_kedaluwarsa_setelah_layanan_tutup_dan_di_hari_berikutnya()
    {
        $reg = $this->register();
        Carbon::setTestNow(Carbon::parse('2026-12-10 15:01:00', 'Asia/Makassar'));
        $this->assertReason('QR_EXPIRED', function () use ($reg) {
            (new Registrations())->claim($reg->qrPayload());
        });
        Carbon::setTestNow(Carbon::parse('2026-12-11 09:00:00', 'Asia/Makassar'));
        $this->assertReason('QR_EXPIRED', function () use ($reg) {
            (new Registrations())->claim($reg->qrPayload());
        });
        $this->assertSame(0, Ticket::count());
    }

    public function test_layanan_ditutup_saat_pindai_pendaftaran_tetap_berlaku_untuk_nanti()
    {
        $reg = $this->register();
        $op = User::create(['name' => 'Op', 'username' => 'op', 'password' => Hash::make('x'), 'role' => 'operator', 'is_active' => true]);
        $op->services()->attach($this->service->id);
        (new QueueControl())->closeIssuing($op, $this->service, 'KUOTA_PENUH');

        $this->assertReason('ISSUING_CLOSED', function () use ($reg) {
            (new Registrations())->claim($reg->qrPayload());
        });
        $this->assertSame('REGISTERED', $reg->fresh()->status);

        (new QueueControl())->openIssuing($op, $this->service);
        $this->assertSame('A-001', (new Registrations())->claim($reg->qrPayload())->ticket_number);
    }

    public function test_tidak_bisa_mendaftar_saat_layanan_tutup_atau_nomor_ditutup()
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 16:00:00', 'Asia/Makassar'));
        $this->assertReason('PAST_CLOSE', function () {
            $this->register();
        });
    }

    public function test_dua_pendaftaran_satu_wa_ditolak_dan_satu_wa_satu_tiket_aktif()
    {
        $reg = $this->register();
        $this->assertReason('ALREADY_REGISTERED', function () {
            $this->register('Siti Lagi');
        });
        (new Registrations())->claim($reg->qrPayload());
        $this->assertReason('ALREADY_ACTIVE', function () {
            $this->register('Siti Lagi');
        });
    }

    public function test_pendaftaran_kedaluwarsa_tidak_menghalangi_pendaftaran_baru_besok()
    {
        $this->register();
        Carbon::setTestNow(Carbon::parse('2026-12-11 09:00:00', 'Asia/Makassar'));
        ServiceSchedule::create(['service_id' => $this->service->id, 'weekday' => 5, 'open_time' => '08:00:00', 'close_time' => '15:00:00']);
        $this->assertNotNull($this->register());
    }

    public function test_pemindaian_serentak_hanya_menghasilkan_satu_nomor()
    {
        $reg = $this->register();
        $ok = 0;
        $used = 0;
        for ($i = 0; $i < 3; $i++) {
            try {
                (new Registrations())->claim($reg->qrPayload());
                $ok++;
            } catch (QueueException $e) {
                $used += $e->reason === 'QR_USED' ? 1 : 0;
            }
        }
        $this->assertSame([1, 2], [$ok, $used]);
        $this->assertSame(1, Ticket::count());
    }

    public function test_kiosk_memindai_lalu_mencetak_nomor()
    {
        $reg = $this->register('Siti Aminah');
        $res = $this->post('/kiosk/scan?key=' . $this->key, ['code' => $reg->qrPayload()]);
        $t = Ticket::first();
        $res->assertRedirect(route('kiosk.tiket', ['token' => $t->public_token, 'key' => $this->key]));

        $page = $this->get('/kiosk/tiket/' . $t->public_token . '?key=' . $this->key . '&cetak=chrome')->assertOk()
            ->assertSee('A-001')->assertSee('Pendaftaran online');
        $this->assertStringNotContainsString('Siti Aminah', $page->getContent(), 'nama pemohon tidak dicetak di struk');
    }

    public function test_kiosk_memindai_qr_salah_menampilkan_pesan_dan_qr_terpakai_mencetak_ulang()
    {
        $this->post('/kiosk/scan?key=' . $this->key, ['code' => 'ngawur'])->assertSessionHas('galat');

        $reg = $this->register();
        $this->post('/kiosk/scan?key=' . $this->key, ['code' => $reg->qrPayload()]);
        $t = Ticket::first();

        // QR yang sama dipindai lagi (struk tidak keluar): bukan nomor baru, melainkan cetak ulang.
        $this->post('/kiosk/scan?key=' . $this->key, ['code' => $reg->qrPayload()])
            ->assertRedirect(route('kiosk.tiket', ['token' => $t->public_token, 'key' => $this->key]));
        $this->assertSame(1, Ticket::count());
        $this->assertSame(1, (int) $t->fresh()->reprint_count);
    }
    public function test_kiosk_scan_wajib_kunci()
    {
        $this->post('/kiosk/scan', ['code' => 'x'])->assertForbidden();
        $this->get('/kiosk?key=' . $this->key)->assertOk()->assertSee('Sudah daftar online?');
    }
}
