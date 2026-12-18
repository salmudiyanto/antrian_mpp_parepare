<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    /** Hanya menambah kunci yang belum ada; tidak menimpa nilai yang sudah diubah admin. */
    public function run()
    {
        $defaults = [
            'default_break_start' => '12:00',
            'default_break_end' => '13:00',
            'max_recall' => '3',
            'near_turn_threshold' => '2',
            'online_rate_limit_per_hour' => '10',
            'wa_gateway' => 'null',
            'wa_throttle_ms' => '1500',
            'running_text' => 'Selamat datang di Mal Pelayanan Publik Kota Parepare.',
        ];

        foreach ($defaults as $key => $value) {
            if (Setting::query()->where('key', $key)->doesntExist()) {
                Setting::query()->create(['key' => $key, 'value' => $value]);
            }
        }
    }
}
