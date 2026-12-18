<?php

namespace App\Providers;

use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        // 'App\Models\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        // Master data, pengguna, pengaturan, pengumuman TV, log WA: hanya admin.
        Gate::define('manage-master', function (User $user) {
            return $user->isAdmin();
        });

        // Memanggil, melayani, Tutup/Buka Nomor dan Loket: petugas pada layanannya.
        // Admin boleh membuka/menutup nomor mana pun (override), bukan memanggil.
        Gate::define('operate-service', function (User $user, Service $service) {
            return $user->isOperator() && $user->isAssignedTo($service);
        });

        Gate::define('override-issuing', function (User $user) {
            return $user->isAdmin();
        });

        // Laporan dan monitor (hanya baca): admin dan kepala MPP semua layanan, pimpinan hanya layanannya.
        Gate::define('view-service-report', function (User $user, Service $service) {
            if ($user->seesAllServices()) {
                return true;
            }

            return $user->isPimpinan() && $user->isAssignedTo($service);
        });
    }
}
