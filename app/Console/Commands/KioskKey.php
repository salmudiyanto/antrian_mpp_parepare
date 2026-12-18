<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class KioskKey extends Command
{
    protected $signature = 'kiosk:key {--show : Tampilkan alamat tanpa membuat kunci baru}';
    protected $description = 'Buat/tampilkan kunci alamat kiosk';

    public function handle()
    {
        $key = (string) Setting::getValue('kiosk_key', '');
        if ($key === '' || !$this->option('show')) {
            $key = Str::random(32);
            Setting::updateOrCreate(['key' => 'kiosk_key'], ['value' => $key]);
            $this->info('Kunci baru dibuat. Alamat kiosk lama tidak berlaku lagi.');
        }
        $this->line(url('/kiosk') . '?key=' . $key);

        return 0;
    }
}
