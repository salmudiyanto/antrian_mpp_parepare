<?php

namespace Database\Seeders;

use App\Models\Counter;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * DATA CONTOH untuk pengembangan lokal. Nama layanan, jam, dan jumlah loket
 * adalah PLACEHOLDER, ganti dengan data MPP yang sebenarnya lewat halaman admin.
 */
class DemoDataSeeder extends Seeder
{
    public function run()
    {
        $breakStart = Setting::getValue('default_break_start', '12:00');
        $breakEnd = Setting::getValue('default_break_end', '13:00');

        foreach (range('A', 'O') as $i => $code) {
            $service = Service::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name' => 'Layanan ' . $code . ' (contoh)',
                    'short_name' => 'Layanan ' . $code,
                    'priority_ratio' => 3,
                    'sort_order' => $i + 1,
                    'is_active' => true,
                ]
            );

            // Layanan A dan B contoh dengan 2 loket; lainnya 1 loket.
            $deskCount = in_array($code, ['A', 'B'], true) ? 2 : 1;
            for ($n = 1; $n <= $deskCount; $n++) {
                Counter::query()->firstOrCreate(
                    ['service_id' => $service->id, 'number' => $n],
                    ['name' => 'Loket ' . $n, 'is_active' => true]
                );
            }

            // Senin-Jumat 08:00-15:00 dengan istirahat default.
            for ($day = 1; $day <= 5; $day++) {
                ServiceSchedule::query()->firstOrCreate(
                    ['service_id' => $service->id, 'weekday' => $day],
                    [
                        'open_time' => '08:00:00',
                        'close_time' => '15:00:00',
                        'break_start' => $breakStart . ':00',
                        'break_end' => $breakEnd . ':00',
                    ]
                );
            }
        }

        $serviceA = Service::query()->where('code', 'A')->first();

        $demoUsers = [
            ['operator_a1', 'Operator A1', User::ROLE_OPERATOR, 'Petugas Loket A', true],
            ['operator_a2', 'Operator A2', User::ROLE_OPERATOR, 'Petugas Loket A', true],
            ['pimpinan_a', 'Pimpinan Loket A', User::ROLE_PIMPINAN, 'Pimpinan Loket A', true],
            ['kepala_mpp', 'Kepala MPP', User::ROLE_KEPALA_MPP, 'Kepala MPP', false],
        ];

        foreach ($demoUsers as $row) {
            list($username, $name, $role, $position, $scoped) = $row;

            $user = User::query()->firstOrCreate(
                ['username' => $username],
                [
                    'name' => $name,
                    'password' => Hash::make('password'),
                    'position' => $position,
                    'role' => $role,
                    'is_active' => true,
                ]
            );

            if ($scoped && $serviceA) {
                $user->services()->syncWithoutDetaching([$serviceA->id]);
            }
        }
    }
}
