<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\Setting;
use App\Models\User;
use App\Models\WaInbox;
use App\Services\Queue\Registrations;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WaAdminTest extends TestCase
{
    use RefreshDatabase;

    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Asia/Makassar'));
        $this->admin = User::create(['name' => 'Admin', 'username' => 'adm', 'password' => Hash::make('x'), 'role' => 'admin', 'is_active' => true]);
        $service = Service::create(['code' => 'A', 'name' => 'Layanan A', 'priority_ratio' => 3, 'is_active' => true]);
        ServiceSchedule::create(['service_id' => $service->id, 'weekday' => 4, 'open_time' => '08:00:00', 'close_time' => '15:00:00']);
        $this->service = $service;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private $service;

    public function test_tab_pesan_masuk_menampilkan_hasil_dengan_nomor_tersamar()
    {
        $reg = (new Registrations())->create($this->service, 'Budi Santoso', '081234567890');
        WaInbox::create(['phone' => '6281234567890', 'body' => 'QR ' . $reg->wa_code, 'result' => 'MATCHED', 'replied' => true, 'registration_id' => $reg->id]);
        WaInbox::create(['phone' => '6289999999999', 'body' => 'QR ZZZZZZ', 'result' => 'UNKNOWN_CODE', 'replied' => true]);
        WaInbox::create(['phone' => '6289999999999', 'body' => '<b>halo</b>', 'result' => 'NO_CODE']);

        $res = $this->actingAs($this->admin)->get(route('admin.walog.index', ['tab' => 'masuk']));

        $res->assertOk()->assertSee('QR dikirim')->assertSee('Kode tidak dikenal')->assertSee('Bukan permintaan QR')
            ->assertSee('Budi Santoso')->assertSee('6281******890')
            ->assertDontSee('6281234567890')->assertDontSee('<b>halo</b>', false)->assertSee('&lt;b&gt;halo&lt;/b&gt;', false);
    }

    public function test_tab_pesan_masuk_dan_pengaturan_hanya_untuk_admin()
    {
        $op = User::create(['name' => 'O', 'username' => 'o', 'password' => Hash::make('x'), 'role' => 'operator', 'is_active' => true]);

        $this->get(route('admin.walog.index', ['tab' => 'masuk']))->assertRedirect();
        $this->actingAs($op)->get(route('admin.walog.index', ['tab' => 'masuk']))->assertForbidden();
    }

    public function test_log_pesan_keluar_tetap_tampil_dan_punya_tab()
    {
        $this->actingAs($this->admin)->get(route('admin.walog.index'))->assertOk()
            ->assertSee('Pesan keluar')->assertSee('Pesan masuk');
    }

    public function test_pengaturan_menampilkan_status_konfigurasi_tanpa_membocorkan_rahasia()
    {
        config(['wa.webhook_secret' => 'RAHASIA-JANGAN-TAMPIL', 'wa.token' => 'TOKEN-JANGAN-TAMPIL', 'wa.url' => 'https://gw.example/send',
            'wa.gateway_number' => '6281100000000', 'wa.public_url' => 'https://publik.example/antrian']);
        Setting::create(['key' => 'wa_gateway', 'value' => 'http']);

        $res = $this->actingAs($this->admin)->get(route('admin.pengaturan.index'));

        $res->assertOk()->assertSee('Permintaan QR lewat WhatsApp')
            ->assertSee('https://publik.example/antrian/wa/webhook')
            ->assertDontSee('RAHASIA-JANGAN-TAMPIL')->assertDontSee('TOKEN-JANGAN-TAMPIL');
        $this->assertSame(0, substr_count($res->getContent(), 'chip-warn">Belum'));
    }

    public function test_pengaturan_menandai_yang_belum_siap_dengan_petunjuk()
    {
        config(['wa.webhook_secret' => null, 'wa.gateway_number' => null, 'wa.public_url' => null, 'app.url' => 'http://localhost']);

        $res = $this->actingAs($this->admin)->get(route('admin.pengaturan.index'));

        $res->assertOk()->assertSee('Isi rahasia di .env')->assertSee('Isi nomor WhatsApp gateway')
            ->assertSee('Atur APP_URL atau WA_PUBLIC_URL')->assertSee('Pilih &quot;Aktif&quot; pada Gateway WhatsApp', false);
    }

    public function test_wa_prune_menghapus_pesan_masuk_lebih_tua_dari_30_hari()
    {
        $lama = WaInbox::create(['phone' => '6281', 'body' => 'x', 'result' => 'NO_CODE']);
        $lama->forceFill(['created_at' => now()->subDays(31)])->save();
        $batas = WaInbox::create(['phone' => '6282', 'body' => 'y', 'result' => 'NO_CODE']);
        $batas->forceFill(['created_at' => now()->subDays(29)])->save();

        $this->artisan('wa:prune')->assertExitCode(0);

        $this->assertNull(WaInbox::find($lama->id));
        $this->assertNotNull(WaInbox::find($batas->id));
    }

    public function test_wa_work_membersihkan_sehari_sekali()
    {
        Cache::forget('wa-prune-inbox');
        $a = WaInbox::create(['phone' => '6281', 'body' => 'x', 'result' => 'NO_CODE']);
        $a->forceFill(['created_at' => now()->subDays(40)])->save();

        $this->artisan('wa:work', ['--once' => true])->assertExitCode(0);
        $this->assertNull(WaInbox::find($a->id));

        // Putaran kedua pada hari yang sama tidak membersihkan lagi.
        $b = WaInbox::create(['phone' => '6282', 'body' => 'y', 'result' => 'NO_CODE']);
        $b->forceFill(['created_at' => now()->subDays(40)])->save();
        $this->artisan('wa:work', ['--once' => true])->assertExitCode(0);
        $this->assertNotNull(WaInbox::find($b->id));
    }
}
