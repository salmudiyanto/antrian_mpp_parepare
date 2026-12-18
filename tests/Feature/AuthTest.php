<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser($role, $username = null, $active = true)
    {
        return User::create([
            'name' => 'Pengguna ' . $role,
            'username' => $username ?: $role . '_uji',
            'password' => Hash::make('rahasia-123'),
            'role' => $role,
            'is_active' => $active,
        ]);
    }

    private function makeService($code)
    {
        return Service::create(['code' => $code, 'name' => 'Layanan ' . $code, 'priority_ratio' => 3]);
    }

    public function test_tamu_diarahkan_ke_halaman_masuk()
    {
        $this->get('/admin/monitor')->assertRedirect(route('login'));
        $this->get('/operator')->assertRedirect(route('login'));
        $this->get('/laporan')->assertRedirect(route('login'));
    }

    public function test_halaman_masuk_tampil()
    {
        $this->get('/masuk')->assertOk()->assertSee('Masuk');
    }

    public function test_masuk_diarahkan_menurut_peran()
    {
        $map = [
            User::ROLE_ADMIN => 'admin.monitor',
            User::ROLE_OPERATOR => 'operator.dashboard',
            User::ROLE_PIMPINAN => 'laporan.index',
            User::ROLE_KEPALA_MPP => 'laporan.index',
        ];

        foreach ($map as $role => $route) {
            $this->makeUser($role);
            $this->post('/masuk', ['username' => $role . '_uji', 'password' => 'rahasia-123'])
                ->assertRedirect(route($route));
            $this->post('/keluar');
            $this->assertGuest();
        }
    }

    public function test_kata_sandi_salah_ditolak_dengan_pesan_jelas()
    {
        $this->makeUser(User::ROLE_ADMIN);

        $this->from('/masuk')->post('/masuk', ['username' => 'admin_uji', 'password' => 'salah'])
            ->assertRedirect('/masuk')
            ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_akun_nonaktif_tidak_bisa_masuk()
    {
        $this->makeUser(User::ROLE_OPERATOR, 'nonaktif_uji', false);

        $this->post('/masuk', ['username' => 'nonaktif_uji', 'password' => 'rahasia-123'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_akun_dinonaktifkan_saat_sesi_berjalan_langsung_keluar()
    {
        $user = $this->makeUser(User::ROLE_OPERATOR);
        $this->actingAs($user);
        $user->update(['is_active' => false]);

        $this->get('/operator')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_percobaan_berlebih_dibatasi()
    {
        $this->makeUser(User::ROLE_ADMIN);
        RateLimiter::clear('admin_uji|127.0.0.1');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/masuk', ['username' => 'admin_uji', 'password' => 'salah']);
        }

        // Percobaan ke-6 ditolak walau kata sandi benar.
        $this->post('/masuk', ['username' => 'admin_uji', 'password' => 'rahasia-123'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_peran_lain_mendapat_403()
    {
        $this->actingAs($this->makeUser(User::ROLE_OPERATOR));
        $this->get('/admin/monitor')->assertForbidden();
        $this->get('/laporan')->assertForbidden();

        $this->actingAs($this->makeUser(User::ROLE_PIMPINAN));
        $this->get('/admin/monitor')->assertForbidden();
        $this->get('/operator')->assertForbidden();
        $this->get('/laporan')->assertOk();

        $this->actingAs($this->makeUser(User::ROLE_KEPALA_MPP));
        $this->get('/admin/monitor')->assertForbidden();
        $this->get('/operator')->assertForbidden();
        $this->get('/laporan')->assertOk();

        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $this->get('/admin/monitor')->assertOk();
        $this->get('/operator')->assertForbidden();
    }

    public function test_pimpinan_hanya_melihat_layanan_yang_dipimpin()
    {
        $a = $this->makeService('A');
        $b = $this->makeService('B');
        $pimpinan = $this->makeUser(User::ROLE_PIMPINAN);
        $pimpinan->services()->attach($a->id);

        $this->assertTrue(Gate::forUser($pimpinan)->allows('view-service-report', $a));
        $this->assertFalse(Gate::forUser($pimpinan)->allows('view-service-report', $b));
        $this->assertEquals(['A'], Service::visibleTo($pimpinan)->pluck('code')->all());
    }

    public function test_kepala_mpp_dan_admin_melihat_semua_layanan_hanya_baca()
    {
        $a = $this->makeService('A');
        $this->makeService('B');
        $kepala = $this->makeUser(User::ROLE_KEPALA_MPP);
        $admin = $this->makeUser(User::ROLE_ADMIN);

        $this->assertCount(2, Service::visibleTo($kepala)->get());
        $this->assertCount(2, Service::visibleTo($admin)->get());
        $this->assertTrue(Gate::forUser($kepala)->allows('view-service-report', $a));
        $this->assertFalse(Gate::forUser($kepala)->allows('operate-service', $a));
        $this->assertFalse(Gate::forUser($kepala)->allows('manage-master'));
    }

    public function test_operator_hanya_mengoperasikan_layanannya()
    {
        $a = $this->makeService('A');
        $b = $this->makeService('B');
        $operator = $this->makeUser(User::ROLE_OPERATOR);
        $operator->services()->attach($a->id);

        $this->assertTrue(Gate::forUser($operator)->allows('operate-service', $a));
        $this->assertFalse(Gate::forUser($operator)->allows('operate-service', $b));
        $this->assertFalse(Gate::forUser($operator)->allows('view-service-report', $a));
        $this->assertFalse(Gate::forUser($operator)->allows('manage-master'));
        $this->assertEquals(['A'], Service::visibleTo($operator)->pluck('code')->all());
    }

    public function test_admin_boleh_override_tetapi_tidak_memanggil()
    {
        $a = $this->makeService('A');
        $admin = $this->makeUser(User::ROLE_ADMIN);

        $this->assertTrue(Gate::forUser($admin)->allows('override-issuing'));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-master'));
        $this->assertFalse(Gate::forUser($admin)->allows('operate-service', $a));
    }

    public function test_keluar_menghapus_sesi()
    {
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));

        $this->post('/keluar')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_pengguna_yang_sudah_masuk_dialihkan_dari_halaman_masuk()
    {
        $this->actingAs($this->makeUser(User::ROLE_OPERATOR));

        $this->get('/masuk')->assertRedirect(route('operator.dashboard'));
    }
}
