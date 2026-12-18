<?php

namespace App\Services\Printing;

use App\Models\PrintJob;
use App\Models\Ticket;
use App\Services\Queue\QueuePosition;
use App\Support\Receipt;
use Illuminate\Support\Facades\DB;
use Mike42\Escpos\Printer;

/**
 * Mencetak pekerjaan dari print_jobs. Berjalan di PC kiosk. Klaim bersifat atomik
 * (UPDATE ... WHERE status='PENDING'), jadi dua pekerja tidak mencetak struk yang sama dua kali.
 * Kegagalan di sini tidak pernah menyentuh antrean pemohon.
 */
class PrintWorker
{
    /** @var callable|null fungsi () => PrintConnector; diganti saat pengujian */
    protected $connector;

    public function __construct(callable $connector = null)
    {
        $this->connector = $connector ?: [ConnectorFactory::class, 'make'];
    }

    /** @return array ['printed' => n, 'retry' => n, 'failed' => n, 'expired' => n, 'reset' => n] */
    public function runBatch($limit = 5)
    {
        $stats = ['printed' => 0, 'retry' => 0, 'failed' => 0, 'expired' => 0, 'reset' => 0];
        $now = now();
        $max = (int) config('printer.max_attempts', 3);

        // Pekerja mati di tengah cetak: kembalikan ke antrean (atau gagal bila percobaan habis).
        $stats['reset'] = DB::table('print_jobs')->where('status', PrintJob::STATUS_PRINTING)
            ->where('claimed_at', '<', $now->copy()->subSeconds((int) config('printer.stale_seconds', 60))->toDateTimeString())
            ->update(['status' => PrintJob::STATUS_PENDING, 'available_at' => $now->toDateTimeString()]);

        // Struk yang terlalu lama menunggu tidak lagi berguna (layar kiosk sudah kembali ke awal).
        $stats['expired'] = DB::table('print_jobs')->where('status', PrintJob::STATUS_PENDING)
            ->where('created_at', '<', $now->copy()->subMinutes((int) config('printer.expire_minutes', 10))->toDateTimeString())
            ->update(['status' => PrintJob::STATUS_FAILED, 'last_error' => 'Kedaluwarsa: struk terlalu lama menunggu.', 'updated_at' => $now->toDateTimeString()]);

        DB::table('print_jobs')->where('status', PrintJob::STATUS_PENDING)->where('attempts', '>=', $max)
            ->update(['status' => PrintJob::STATUS_FAILED, 'last_error' => DB::raw("COALESCE(last_error, 'Percobaan habis.')"), 'updated_at' => $now->toDateTimeString()]);

        $ids = DB::table('print_jobs')->where('status', PrintJob::STATUS_PENDING)
            ->where('available_at', '<=', $now->toDateTimeString())
            ->orderBy('id')->limit($limit)->pluck('id');

        foreach ($ids as $id) {
            $claimed = DB::table('print_jobs')->where('id', $id)->where('status', PrintJob::STATUS_PENDING)
                ->update([
                    'status' => PrintJob::STATUS_PRINTING,
                    'claimed_at' => now()->toDateTimeString(),
                    'attempts' => DB::raw('attempts + 1'),
                ]);
            if ($claimed !== 1) {
                continue;
            }

            $job = PrintJob::find($id);
            try {
                $this->print($job);
                $job->update(['status' => PrintJob::STATUS_DONE, 'printed_at' => now(), 'last_error' => null]);
                $stats['printed']++;
            } catch (\Throwable $e) {
                $stats[$this->fail($job, $e)]++;
            }
        }

        return $stats;
    }

    protected function print(PrintJob $job)
    {
        $ticket = Ticket::with('service')->findOrFail($job->ticket_id);
        $lines = Receipt::lines($ticket, QueuePosition::ahead($ticket), $job->copy);

        $printer = new Printer(call_user_func($this->connector));
        try {
            EscposReceipt::render($printer, $lines, config('printer.columns'), config('printer.cut'));
        } finally {
            $printer->close();
        }
    }

    /** @return string kunci statistik: retry|failed */
    protected function fail(PrintJob $job, \Throwable $e)
    {
        $max = (int) config('printer.max_attempts', 3);
        $error = mb_substr($e->getMessage(), 0, 250);

        if ($job->attempts < $max) {
            $backoff = config('printer.backoff_seconds');
            $wait = (int) $backoff[min($job->attempts - 1, count($backoff) - 1)];
            $job->update(['status' => PrintJob::STATUS_PENDING, 'available_at' => now()->addSeconds($wait), 'last_error' => $error]);

            return 'retry';
        }
        $job->update(['status' => PrintJob::STATUS_FAILED, 'last_error' => $error]);

        return 'failed';
    }
}
