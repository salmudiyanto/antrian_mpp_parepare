<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Counter;
use App\Models\Service;
use App\Models\ServiceClosure;
use App\Models\ServiceSchedule;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Queue\TicketIssuer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private $admin;
    private $service;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Asia/Makassar'));
        $this->admin = User::create(['name' => 'Admin', 'username' => 'adm', 'password' => Hash::make('x'), 'role' => 'admin', 'is_active' => true]);
        $this->service = Service::create(['code' => 'A', 'name' => 'Layanan A', 'priority_ratio' => 3, 'is_active' => true]);
        ServiceSchedule::create(['service_id' => $this->service->id, 'weekday' => 4, 'open_time' => '08:00:00', 'close_time' => '15:00:00']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_halaman_admin_hanya_untuk_admin()
    {
        $op = User::create(['name' => 'O', 'username' => 'o', 'password' => Hash::make('x'), 'role' => 'operator', 'is_active' => true]);
        $urls = ['/admin/monitor', '/admin/layanan', '/admin/libur', '/admin/pengumuman', '/admin/pengguna', '/admin/pengaturan'];
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        foreach ($urls as $url) {
            $this->actingAs($op)->get($url)->assertForbidden();
        }
        foreach ($urls as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
    }

    public function test_monitor_tutup_dan_buka_nomor_oleh_admin()
    {
        (new TicketIssuer())->issue($this->service, 'kiosk');
        $this->actingAs($this->admin)->get('/admin/monitor')->assertSee('Layanan A')->assertSee('Buka');

        $this->actingAs($this->admin)->post('/admin/monitor/' . $this->service->id . '/tutup', ['reason' => 'KENDALA_SISTEM'])->assertSessionHas('info');
        $this->actingAs($this->admin)->get('/admin/monitor')->assertSee('Nomor ditutup admin');
        $this->get('/')->assertSee('Ditutup sementara');

        $this->actingAs($this->admin)->post('/admin/monitor/' . $this->service->id . '/tutup', [])->assertSessionHas('galat');
        $this->actingAs($this->admin)->post('/admin/monitor/' . $this->service->id . '/buka')->assertSessionHas('info');
    }

    public function test_buat_layanan_validasi_kode()
    {
        $this->actingAs($this->admin)->post('/admin/layanan', ['code' => 'a1', 'name' => 'X', 'priority_ratio' => 3])->assertSessionHasErrors('code');
        $this->actingAs($this->admin)->post('/admin/layanan', ['code' => 'A', 'name' => 'X', 'priority_ratio' => 3])->assertSessionHasErrors('code');
        $this->actingAs($this->admin)->post('/admin/layanan', ['code' => 'B', 'name' => 'Layanan B', 'short_name' => 'LYN B', 'priority_ratio' => 3, 'is_active' => 1])
            ->assertRedirect();
        $this->assertSame('Layanan B', Service::where('code', 'B')->value('name'));
        $this->assertSame('LYN B', Service::where('code', 'B')->value('short_name'));
    }

    public function test_singkatan_layanan_wajib_dan_maksimal_14_karakter()
    {
        $base = ['code' => 'C', 'name' => 'Layanan C', 'priority_ratio' => 3];
        $this->actingAs($this->admin)->post('/admin/layanan', $base)->assertSessionHasErrors('short_name');
        $this->actingAs($this->admin)->post('/admin/layanan', $base + ['short_name' => str_repeat('X', 15)])->assertSessionHasErrors('short_name');
        $this->actingAs($this->admin)->post('/admin/layanan', $base + ['short_name' => str_repeat('X', 14)])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put('/admin/layanan/' . $this->service->id, ['name' => 'N', 'short_name' => '', 'priority_ratio' => 3])
            ->assertSessionHasErrors('short_name');
    }

    public function test_kode_layanan_tidak_bisa_diubah()
    {
        $this->actingAs($this->admin)->put('/admin/layanan/' . $this->service->id, [
            'code' => 'Z', 'name' => 'Nama Baru', 'short_name' => 'BARU', 'priority_ratio' => 4, 'is_active' => 1,
        ])->assertSessionHas('info');
        $s = $this->service->fresh();
        $this->assertSame('A', $s->code);
        $this->assertSame('Nama Baru', $s->name);
        $this->assertSame('BARU', $s->short_name);
        $this->assertSame(4, $s->priority_ratio);
    }

    public function test_jadwal_disimpan_dan_hari_kosong_jadi_libur()
    {
        $d = [];
        for ($i = 1; $i <= 7; $i++) {
            $d[$i] = ['open' => '', 'close' => '', 'bs' => '', 'be' => ''];
        }
        $d[1] = ['open' => '08:00', 'close' => '16:00', 'bs' => '12:00', 'be' => '13:00'];
        $this->actingAs($this->admin)->put('/admin/layanan/' . $this->service->id . '/jadwal', ['d' => $d])->assertSessionHas('info');

        $this->assertSame(1, ServiceSchedule::where('service_id', $this->service->id)->count()); // Kamis lama terhapus
        $this->assertSame('12:00:00', ServiceSchedule::first()->break_start);
    }

    public function test_jadwal_tidak_masuk_akal_ditolak_tanpa_mengubah_data()
    {
        $d = [];
        for ($i = 1; $i <= 7; $i++) {
            $d[$i] = ['open' => '', 'close' => '', 'bs' => '', 'be' => ''];
        }
        $d[4] = ['open' => '16:00', 'close' => '08:00', 'bs' => '', 'be' => ''];
        $d[5] = ['open' => '08:00', 'close' => '15:00', 'bs' => '14:00', 'be' => '16:00'];
        $this->actingAs($this->admin)->put('/admin/layanan/' . $this->service->id . '/jadwal', ['d' => $d])->assertSessionHasErrors();
        $this->assertSame('08:00:00', ServiceSchedule::where('weekday', 4)->value('open_time'));
    }

    public function test_loket_tambah_ubah_dan_tidak_bisa_nonaktif_saat_dipakai()
    {
        $this->actingAs($this->admin)->post('/admin/layanan/' . $this->service->id . '/loket', [])->assertSessionHas('info');
        $c = Counter::first();
        $this->assertSame('Loket 1', $c->name);
        $this->assertSame(1, (int) $c->number);

        $op = User::create(['name' => 'O', 'username' => 'o', 'password' => Hash::make('x'), 'role' => 'operator', 'is_active' => true]);
        $op->services()->attach($this->service->id);
        (new \App\Services\Queue\CounterSessions())->start($op, $c);
        $this->actingAs($this->admin)->put('/admin/loket/' . $c->id, ['name' => 'Loket 1'])->assertSessionHas('galat');
        $this->assertTrue((bool) $c->fresh()->is_active);
    }

    public function test_hari_libur_menutup_penerbitan()
    {
        $this->actingAs($this->admin)->post('/admin/libur', ['closure_date' => '2026-12-10', 'reason' => 'Cuti bersama'])->assertSessionHas('info');
        $this->get('/')->assertSee('Libur');
        $this->actingAs($this->admin)->post('/admin/libur', ['closure_date' => '2026-12-10'])->assertSessionHas('galat');

        $this->actingAs($this->admin)->delete('/admin/libur/' . ServiceClosure::first()->id)->assertSessionHas('info');
        $this->assertSame(0, ServiceClosure::count());
    }

    public function test_unggah_pengumuman_lalu_tayang_di_tv_dan_hapus_berkas()
    {
        Storage::fake('public');
        $this->actingAs($this->admin)->post('/admin/pengumuman', [
            'media' => UploadedFile::fake()->image('info.jpg', 800, 450),
            'title' => 'Info libur', 'duration_seconds' => 8,
        ])->assertSessionHas('info');

        $a = Announcement::first();
        $this->assertSame('IMAGE', $a->media_type);
        Storage::disk('public')->assertExists($a->file_path);
        $this->assertSame('Info libur', $this->getJson('/tv/data')->json('announcements.items.0.title'));

        $this->actingAs($this->admin)->delete('/admin/pengumuman/' . $a->id);
        Storage::disk('public')->assertMissing($a->file_path);
        $this->assertSame(0, Announcement::count());
    }

    public function test_media_pengumuman_disajikan_lewat_route_tanpa_symlink()
    {
        Storage::fake('public');
        $this->actingAs($this->admin)->post('/admin/pengumuman', [
            'media' => UploadedFile::fake()->image('info.png', 400, 300), 'title' => 'Gambar', 'duration_seconds' => 5,
        ]);
        $url = $this->getJson('/tv/data')->json('announcements.items.0.url');
        $this->assertStringContainsString('/media/pengumuman/', $url);
        $this->get($url)->assertOk();
        $this->get('/media/pengumuman/9999')->assertNotFound();
    }

    public function test_video_tanpa_lama_tayang_dan_tidak_wajib_saat_ubah()
    {
        Storage::fake('public');
        $this->actingAs($this->admin)->post('/admin/pengumuman', [
            'media' => UploadedFile::fake()->create('klip.mp4', 200, 'video/mp4'), 'title' => 'Klip',
        ])->assertSessionHasNoErrors();
        $a = Announcement::first();
        $this->assertSame('VIDEO', $a->media_type);
        $this->assertSame(0, (int) $a->duration_seconds);

        $this->actingAs($this->admin)->put('/admin/pengumuman/' . $a->id, [
            'title' => 'Klip baru', 'sort_order' => 1, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Klip baru', $a->fresh()->title);
        $this->get($this->getJson('/tv/data')->json('announcements.items.0.url'))->assertOk();
    }

    public function test_unggah_berkas_bukan_media_ditolak()
    {
        Storage::fake('public');
        $this->actingAs($this->admin)->post('/admin/pengumuman', [
            'media' => UploadedFile::fake()->create('virus.php', 5, 'text/x-php'), 'title' => 'X',
        ])->assertSessionHasErrors('media');
        $this->assertSame(0, Announcement::count());
    }

    public function test_buat_pengguna_dan_penugasan_layanan()
    {
        $this->actingAs($this->admin)->post('/admin/pengguna', [
            'name' => 'Petugas Baru', 'username' => 'Petugas.Baru', 'role' => 'operator', 'password' => 'rahasia-123',
            'is_active' => 1, 'services' => [$this->service->id],
        ])->assertRedirect(route('admin.pengguna.index'));

        $u = User::where('username', 'petugas.baru')->first();
        $this->assertTrue(Hash::check('rahasia-123', $u->password));
        $this->assertSame([$this->service->id], $u->services->pluck('id')->all());
    }

    public function test_pengguna_validasi_dan_tidak_bisa_menonaktifkan_diri_sendiri()
    {
        $this->actingAs($this->admin)->post('/admin/pengguna', ['name' => 'X', 'username' => 'ab', 'role' => 'operator', 'password' => 'pendek'])
            ->assertSessionHasErrors(['username', 'password']);

        $this->actingAs($this->admin)->put('/admin/pengguna/' . $this->admin->id, [
            'name' => 'Admin', 'username' => 'adm', 'role' => 'admin',
        ])->assertSessionHas('galat');
        $this->assertTrue((bool) $this->admin->fresh()->is_active);
    }

    public function test_peran_non_operator_tidak_menyimpan_penugasan()
    {
        $this->actingAs($this->admin)->post('/admin/pengguna', [
            'name' => 'Kepala', 'username' => 'kepala', 'role' => 'kepala_mpp', 'password' => 'rahasia-123', 'is_active' => 1, 'services' => [$this->service->id],
        ]);
        $this->assertSame(0, User::where('username', 'kepala')->first()->services()->count());
    }

    public function test_pengaturan_disimpan_dan_dipakai()
    {
        $this->actingAs($this->admin)->put('/admin/pengaturan', [
            'running_text' => 'Teks baru', 'max_recall' => 2, 'near_turn_threshold' => 3,
            'default_break_start' => '12:00', 'default_break_end' => '13:30', 'online_rate_limit_per_hour' => 5, 'wa_gateway' => 'null', 'wa_throttle_ms' => 1500,
        ])->assertSessionHas('info');
        $this->assertSame('Teks baru', Setting::getValue('running_text'));
        $this->assertSame('2', Setting::getValue('max_recall'));
        $this->assertSame('Teks baru', $this->getJson('/tv/data')->json('running_text'));

        $this->actingAs($this->admin)->put('/admin/pengaturan', [
            'running_text' => '', 'max_recall' => 2, 'near_turn_threshold' => 3,
            'default_break_start' => '13:00', 'default_break_end' => '12:00', 'online_rate_limit_per_hour' => 5, 'wa_gateway' => 'null', 'wa_throttle_ms' => 1500,
        ])->assertSessionHas('galat');
    }
}
