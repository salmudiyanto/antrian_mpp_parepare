<?php

namespace App\Console\Commands;

use App\Services\Printing\PrintWorker;
use Illuminate\Console\Command;

/**
 * Pekerja cetak jalur ESC/POS. Dijalankan di PC kiosk dan berputar terus
 * (mulai dari Startup Windows lewat deploy/kiosk-print-work.bat.example).
 */
class KioskPrintWork extends Command
{
    protected $signature = 'kiosk:print-work {--sleep=2 : Jeda antar putaran (detik)} {--seconds=0 : Berhenti setelah n detik (0 = terus)} {--once : Satu putaran saja}';
    protected $description = 'Cetak struk kiosk dari print_jobs ke printer ESC/POS';

    public function handle()
    {
        $this->info('Pekerja cetak berjalan. Printer: ' . \App\Services\Printing\ConnectorFactory::describe());
        $sleep = max(1, (int) $this->option('sleep'));
        $until = (int) $this->option('seconds') > 0 ? time() + (int) $this->option('seconds') : null;
        $worker = new PrintWorker();

        do {
            try {
                $s = $worker->runBatch(5);
                if (array_sum($s) > 0) {
                    $this->line(sprintf('[%s] tercetak=%d ulang=%d gagal=%d kedaluwarsa=%d dikembalikan=%d', now()->format('H:i:s'), $s['printed'], $s['retry'], $s['failed'], $s['expired'], $s['reset']));
                }
            } catch (\Throwable $e) {
                // Database sesaat tak terjangkau tidak boleh mematikan pekerja.
                $this->error('[' . now()->format('H:i:s') . '] ' . $e->getMessage());
            }

            if ($this->option('once')) {
                break;
            }
            sleep($sleep);
        } while ($until === null || time() < $until);

        return 0;
    }
}
