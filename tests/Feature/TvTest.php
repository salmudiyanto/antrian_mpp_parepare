<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Counter;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Queue\CounterSessions;
use App\Services\Queue\TicketCaller;
use App\Services\Queue\TicketIssuer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TvTest extends TestCase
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
        $this->counter = Counter::create(['service_id' => $this->service->id, 'number' => 3, 'name' => 'Loket 3', 'is_active' => true]);
        $this->op = User::create(['name' => 'Op', 'username' => 'op', 'password' => Hash::make('x'), 'role' => 'operator', 'is_active' => true]);
        $this->op->services()->attach($this->service->id);
        (new CounterSessions())->start($this->op, $this->counter);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_halaman_tv_tampil_tanpa_login()
    {
        $this->get('/tv')->assertOk()->assertSee('Sedang dipanggil')->assertSee('js/tv.js', false);
    }

    public function test_peran_penampil_ditandai_di_halaman_tv()
    {
        $this->get('/tv')->assertSee('data-viewer="0"', false);
        $this->get('/tv?peran=penampil')->assertSee('data-viewer="1"', false);
    }

    public function test_data_tv_bersama_dicache_singkat_tetapi_kursor_tetap_segar()
    {
        config(['tv.cache_seconds' => 5]);
        \Illuminate\Support\Facades\Cache::flush();
        \App\Models\Setting::updateOrCreate(['key' => 'running_text'], ['value' => 'Satu']);
        $this->assertSame('Satu', $this->getJson('/tv/data')->json('running_text'));

        \App\Models\Setting::updateOrCreate(['key' => 'running_text'], ['value' => 'Dua']);
        $this->assertSame('Satu', $this->getJson('/tv/data')->json('running_text'), 'bagian bersama dipakai ulang selama TTL');

        config(['tv.cache_seconds' => 0]);
        $this->assertSame('Dua', $this->getJson('/tv/data')->json('running_text'));
    }

    public function test_muat_pertama_hanya_memberi_kursor_bukan_panggilan_lama()
    {
        (new TicketIssuer())->issue($this->service, 'kiosk');
        (new TicketCaller())->callNext($this->op, $this->counter);

        $d = $this->getJson('/tv/data')->assertOk()->json();
        $this->assertSame([], $d['events']);
        $this->assertGreaterThan(0, $d['cursor']);
        $this->assertSame('A-001', $d['calling'][0]['number']);
        $this->assertSame('Loket 3', $d['calling'][0]['counter_name']);
    }

    public function test_panggilan_baru_dan_panggil_ulang_muncul_sekali()
    {
        $issuer = new TicketIssuer();
        $caller = new TicketCaller();
        $issuer->issue($this->service, 'kiosk');
        $cursor = $this->getJson('/tv/data')->json('cursor');

        $t = $caller->callNext($this->op, $this->counter);
        $d = $this->getJson('/tv/data?since=' . $cursor)->json();
        $this->assertCount(1, $d['events']);
        $this->assertSame(['code' => 'A', 'seq' => 1, 'counter_number' => 3], [
            'code' => $d['events'][0]['code'], 'seq' => $d['events'][0]['seq'], 'counter_number' => $d['events'][0]['counter_number'],
        ]);

        // Polling berikutnya dengan kursor baru: kosong.
        $this->assertSame([], $this->getJson('/tv/data?since=' . $d['cursor'])->json('events'));

        $caller->recall($this->op, $t);
        $d2 = $this->getJson('/tv/data?since=' . $d['cursor'])->json();
        $this->assertSame('RECALLED', $d2['events'][0]['type']);
    }

    public function test_panggilan_basi_tidak_diumumkan()
    {
        (new TicketIssuer())->issue($this->service, 'kiosk');
        (new TicketCaller())->callNext($this->op, $this->counter);
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:05:00', 'Asia/Makassar'));
        $this->assertSame([], $this->getJson('/tv/data?since=0')->json('events'));
    }

    public function test_sel_status_pakai_kata()
    {
        $cell = function () { return $this->getJson('/tv/data')->json('cells.0.word'); };
        $this->assertSame('Belum dipanggil', $cell());

        (new TicketIssuer())->issue($this->service, 'kiosk');
        (new TicketCaller())->callNext($this->op, $this->counter);
        $this->assertSame('Melayani', $cell());

        Carbon::setTestNow(Carbon::parse('2026-12-10 16:00:00', 'Asia/Makassar'));
        $this->assertSame('Melayani', $cell()); // masih ada tiket aktif
        Ticket::query()->update(['status' => 'DONE']);
        $this->assertSame('Tutup', $cell());

        Carbon::setTestNow(Carbon::parse('2026-12-10 12:30:00', 'Asia/Makassar'));
        $this->assertSame('Istirahat', $cell());
    }

    public function test_data_tidak_membocorkan_data_pribadi()
    {
        $t = (new TicketIssuer())->issue($this->service, 'online', ['name' => 'Budi Rahasia', 'phone' => '081234567890']);
        (new TicketCaller())->callNext($this->op, $this->counter);
        $body = $this->get('/tv/data')->getContent();
        $this->assertStringNotContainsString('Budi', $body);
        $this->assertStringNotContainsString('6281234567890', $body);
        $this->assertStringNotContainsString($t->public_token, $body);
    }

    public function test_playlist_hanya_yang_tayang_dan_running_text()
    {
        Setting::updateOrCreate(['key' => 'running_text'], ['value' => 'Teks uji berjalan']);
        $admin = User::create(['name' => 'A', 'username' => 'adm', 'password' => 'x', 'role' => 'admin', 'is_active' => true]);
        $base = ['media_type' => 'IMAGE', 'file_path' => 'announcements/x.jpg', 'original_name' => 'x.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 10, 'duration_seconds' => 10, 'created_by' => $admin->id];
        Announcement::create($base + ['title' => 'Tayang', 'sort_order' => 1, 'is_active' => true]);
        Announcement::create($base + ['title' => 'Mati', 'sort_order' => 2, 'is_active' => false]);
        Announcement::create($base + ['title' => 'Besok', 'sort_order' => 3, 'is_active' => true, 'starts_at' => '2026-12-11 00:00:00']);

        $d = $this->getJson('/tv/data')->json();
        $this->assertSame('Teks uji berjalan', $d['running_text']);
        $this->assertCount(1, $d['announcements']['items']);
        $this->assertSame('Tayang', $d['announcements']['items'][0]['title']);
    }

    public function test_kartu_tv_memakai_singkatan_atau_nama_lengkap_bila_kosong()
    {
        $this->assertSame('Layanan A', $this->getJson('/tv/data')->json('cells.0.short'));
        $this->service->update(['short_name' => 'LYN A']);
        \Illuminate\Support\Facades\Cache::flush();
        $this->assertSame('LYN A', $this->getJson('/tv/data')->json('cells.0.short'));
    }

    public function test_label_meja_memakai_nomor_loket_dan_nomor_meja()
    {
        $this->assertSame('Loket 1 · Meja 3', $this->counter->label);
        $b = Service::create(['code' => 'B', 'name' => 'Layanan B', 'priority_ratio' => 3, 'is_active' => true, 'sort_order' => 2]);
        $cb = Counter::create(['service_id' => $b->id, 'number' => 1, 'name' => 'Meja 1', 'is_active' => true]);
        $this->assertSame('Loket 2 · Meja 1', $cb->label);
        $b->update(['is_active' => false]);
        $this->assertSame('Meja 1', $cb->fresh()->label);
    }

    public function test_halaman_tv_tidak_dicache_tetapi_data_dan_media_punya_aturan_sendiri()
    {
        $this->assertStringContainsString('no-cache', $this->get('/tv')->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $this->getJson('/tv/data')->headers->get('Cache-Control'));

        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::disk('public')->put('announcements/x.jpg', 'isi');
        $admin = User::create(['name' => 'A', 'username' => 'adm', 'password' => 'x', 'role' => 'admin', 'is_active' => true]);
        $a = Announcement::create(['media_type' => 'IMAGE', 'file_path' => 'announcements/x.jpg', 'original_name' => 'x.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 4, 'duration_seconds' => 10, 'created_by' => $admin->id, 'title' => 'T', 'sort_order' => 1, 'is_active' => true]);
        $cc = $this->get('/media/pengumuman/' . $a->id)->headers->get('Cache-Control');
        $this->assertStringContainsString('max-age=86400', $cc);
        $this->assertStringNotContainsString('no-cache', $cc);
    }
    public function test_url_media_pengumuman_relatif_dan_tidak_terkunci_ke_host_pertama_yang_mengisi_cache()
    {
        config(['tv.cache_seconds' => 60]);
        \Illuminate\Support\Facades\Cache::forget('tv.shared');
        $admin = User::create(['name' => 'A', 'username' => 'adm', 'password' => 'x', 'role' => 'admin', 'is_active' => true]);
        $a = Announcement::create(['media_type' => 'IMAGE', 'file_path' => 'announcements/x.jpg', 'original_name' => 'x.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 10, 'duration_seconds' => 10, 'created_by' => $admin->id, 'title' => 'T', 'sort_order' => 1, 'is_active' => true]);

        // Layar pertama dibuka lewat localhost:8181 dan mengisi cache bersama; layar kedua lewat domain memakai isi cache yang sama.
        $pertama = $this->call('GET', 'http://localhost:8181/tv/data')->json();
        $kedua = $this->call('GET', 'https://domain.example/tv/data')->json();

        $url = $kedua['announcements']['items'][0]['url'];
        $this->assertSame($pertama['announcements']['items'][0]['url'], $url);
        $this->assertStringStartsWith('/', $url);
        $this->assertStringNotContainsString('localhost', $url);
        $this->assertStringNotContainsString('://', $url);
        $this->assertStringContainsString('/media/pengumuman/' . $a->id . '?v=', $url);
    }
}
