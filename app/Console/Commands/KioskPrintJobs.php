<?php

namespace App\Console\Commands;

use App\Models\PrintJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Melihat antrean cetak dan mencetak ulang satu struk. */
class KioskPrintJobs extends Command
{
    protected $signature = 'kiosk:print-jobs {--retry= : ID pekerjaan yang dicetak ulang}';
    protected $description = 'Tampilkan pekerjaan cetak hari ini, atau cetak ulang satu pekerjaan';

    public function handle()
    {
        if ($this->option('retry')) {
            $n = DB::table('print_jobs')->where('id', (int) $this->option('retry'))
                ->update(['status' => PrintJob::STATUS_PENDING, 'attempts' => 0, 'available_at' => now()->toDateTimeString(), 'created_at' => now()->toDateTimeString(), 'last_error' => null]);
            $this->info($n === 1 ? 'Dijadwalkan ulang. Pekerja akan mencetaknya.' : 'ID tidak ditemukan.');

            return $n === 1 ? 0 : 1;
        }

        $rows = PrintJob::with('ticket')->whereDate('created_at', now()->toDateString())->orderByDesc('id')->limit(50)->get()
            ->map(function ($j) {
                return [$j->id, ($j->ticket ? $j->ticket->ticket_number : '-') . ($j->copy > 0 ? ' (ulang ' . $j->copy . ')' : ''), $j->status, $j->attempts, (string) $j->last_error];
            });
        $this->table(['ID', 'Nomor', 'Status', 'Percobaan', 'Galat terakhir'], $rows->all());

        return 0;
    }
}
