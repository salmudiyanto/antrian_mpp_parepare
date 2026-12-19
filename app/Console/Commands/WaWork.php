<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\Wa\Gateways;
use App\Services\Wa\OutboxWorker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Dijalankan Task Scheduler tiap menit; berputar sendiri sekitar 55 detik. */
class WaWork extends Command
{
    protected $signature = 'wa:work {--seconds=55 : Lama berputar} {--sleep=5 : Jeda antar putaran} {--once : Satu putaran saja}';
    protected $description = 'Kirim pesan WhatsApp dari wa_outbox';

    public function handle()
    {
        // Pembersihan pesan masuk lama, sehari sekali (tanpa perlu penjadwal terpisah).
        if (Cache::add('wa-prune-inbox', 1, 86400)) {
            $this->call('wa:prune');
        }

        $until = time() + max(1, (int) $this->option('seconds'));
        $sleep = max(1, (int) $this->option('sleep'));

        do {
            // Pengaturan dibaca tiap putaran agar perubahan admin berlaku tanpa memulai ulang.
            if (Gateways::activeName() === 'null') {
                $this->line('Gateway WA nonaktif (Pengaturan > wa_gateway). Pesan tetap menunggu.');
            } else {
                $worker = new OutboxWorker(Gateways::make(), (int) Setting::getValue('wa_throttle_ms', 1500));
                $s = $worker->runBatch(10);
                if (array_sum($s) > 0) {
                    $this->line(sprintf('terkirim=%d ulang=%d gagal=%d kedaluwarsa=%d', $s['sent'], $s['retry'], $s['failed'], $s['expired']));
                }
            }

            if ($this->option('once')) {
                break;
            }
            sleep($sleep);
        } while (time() < $until);

        return 0;
    }
}
