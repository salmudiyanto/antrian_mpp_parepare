<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run()
    {
        // Aman dijalankan ulang (idempoten) dan aman untuk production.
        $this->call(SettingsSeeder::class);
        $this->call(AdminSeeder::class);

        // Data contoh (layanan A-O placeholder + akun demo) hanya untuk lingkungan lokal.
        if (app()->environment('local')) {
            $this->call(DemoDataSeeder::class);
            $this->call(InstansiMppSeeder::class);
        }
    }
}
