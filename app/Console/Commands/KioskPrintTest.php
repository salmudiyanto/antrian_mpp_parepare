<?php

namespace App\Console\Commands;

use App\Services\Printing\ConnectorFactory;
use App\Services\Printing\EscposReceipt;
use Illuminate\Console\Command;
use Mike42\Escpos\Printer;

/** Gerbang jalur ESC/POS: mencetak struk uji tanpa melewati antrean dan database tiket. */
class KioskPrintTest extends Command
{
    protected $signature = 'kiosk:print-test {--driver= : network atau windows (menimpa .env)} {--host= : IP printer} {--name= : Nama printer Windows} {--no-cut : Jangan kirim perintah potong}';
    protected $description = 'Cetak struk uji ke printer kiosk (memeriksa sambungan, tampilan, dan potong)';

    public function handle()
    {
        foreach (['driver' => 'driver', 'host' => 'host', 'name' => 'name'] as $opt => $key) {
            if ($this->option($opt)) {
                config(['printer.' . $key => $this->option($opt)]);
            }
        }

        $this->line('Tujuan: ' . ConnectorFactory::describe());
        try {
            $printer = new Printer(ConnectorFactory::make());
            try {
                EscposReceipt::render($printer, EscposReceipt::testLines(), config('printer.columns'), !$this->option('no-cut'));
            } finally {
                $printer->close();
            }
        } catch (\Throwable $e) {
            $this->error('GAGAL: ' . $e->getMessage());

            return 1;
        }

        $this->info('Data terkirim. Periksa kertas: teks rata tengah, tebal, nomor besar, garis putus, dan potongan tidak memotong teks.');
        $this->line('Terkirim tidak berarti tercetak benar; hanya kertas yang membuktikan.');

        return 0;
    }
}
