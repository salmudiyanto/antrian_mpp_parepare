<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminSeeder extends Seeder
{
    /**
     * Membuat 1 akun admin awal bila belum ada. Kata sandi dibaca dari
     * SEED_ADMIN_PASSWORD di .env; bila kosong, dibuat acak dan ditampilkan SEKALI di konsol.
     */
    public function run()
    {
        $username = env('SEED_ADMIN_USERNAME', 'admin');

        if (User::query()->where('username', $username)->exists()) {
            return;
        }

        $password = env('SEED_ADMIN_PASSWORD');
        $generated = false;
        if (!$password) {
            $password = Str::random(14);
            $generated = true;
        }

        User::query()->create([
            'name' => 'Administrator',
            'username' => $username,
            'password' => Hash::make($password),
            'position' => 'Administrator Sistem',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        if ($generated) {
            $this->command->warn("Akun admin dibuat. Username: {$username} | Kata sandi: {$password} (catat sekarang, tidak ditampilkan lagi)");
        }
    }
}
