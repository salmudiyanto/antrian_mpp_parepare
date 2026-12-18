<?php

namespace App\Console\Commands;

use App\Models\Counter;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Membuktikan penerbitan dan pemanggilan aman dari balapan dengan proses PHP sungguhan.
 * MENGHAPUS SELURUH DATA (migrate:fresh): hanya jalan pada database berakhiran _test atau _scratch.
 * Jalankan ulang di server produksi (MariaDB 10.1) pada database scratch di Hari 1.
 */
class QueueConcurrencyCheck extends Command
{
    protected $signature = 'queue:concurrency-check {--workers=8} {--per=40}';
    protected $description = 'Uji paralel: tanpa nomor ganda/hilang dan tanpa tiket terpanggil dua kali';

    public function handle()
    {
        $db = DB::connection()->getDatabaseName();
        if (!preg_match('/_(test|scratch)$/', $db)) {
            $this->error('Ditolak: database "' . $db . '" bukan database uji (_test/_scratch). Perintah ini menghapus semua data.');

            return 1;
        }

        $workers = max(2, (int) $this->option('workers'));
        $per = max(1, (int) $this->option('per'));
        $total = $workers * $per;

        $this->info('Database ' . $db . ' | ' . $workers . ' proses | ' . $total . ' tiket');
        Artisan::call('migrate:fresh', ['--force' => true]);

        $service = Service::create(['code' => 'Z', 'name' => 'Uji konkurensi', 'priority_ratio' => 3, 'is_active' => true]);
        for ($d = 1; $d <= 7; $d++) {
            ServiceSchedule::create([
                'service_id' => $service->id, 'weekday' => $d,
                'open_time' => '00:00:00', 'close_time' => '23:59:00',
            ]);
        }
        for ($i = 1; $i <= $workers; $i++) {
            Counter::create(['service_id' => $service->id, 'number' => $i, 'name' => 'Loket ' . $i, 'is_active' => true]);
            $u = User::create([
                'name' => 'Sim ' . $i, 'username' => 'sim' . $i, 'password' => Hash::make('x'),
                'role' => User::ROLE_OPERATOR, 'is_active' => true,
            ]);
            $u->services()->attach($service->id);
        }
        DB::disconnect();

        $this->line('Fase 1: terbit paralel...');
        $this->runWorkers('issue', $service->id, $workers, $per);

        $this->line('Fase 2: panggil + layani paralel...');
        $this->runWorkers('serve', $service->id, $workers, 0);

        $problems = [];
        $t = DB::table('tickets');
        $count = (clone $t)->count();
        $distinct = (clone $t)->distinct()->count('seq');
        $max = (int) (clone $t)->max('seq');
        $last = (int) DB::table('service_day_state')->value('last_seq');
        $done = (clone $t)->where('status', 'DONE')->count();
        $dupCalled = DB::table('ticket_events')->where('event_type', 'CALLED')
            ->select('ticket_id')->groupBy('ticket_id')->havingRaw('COUNT(*) > 1')->get()->count();
        $noCall = DB::table('tickets')->whereNotExists(function ($q) {
            $q->select(DB::raw(1))->from('ticket_events')->whereRaw("ticket_events.ticket_id = tickets.id AND ticket_events.event_type = 'CALLED'");
        })->count();

        if ($count !== $total) $problems[] = "jumlah tiket $count, seharusnya $total";
        if ($distinct !== $count) $problems[] = 'ada nomor urut ganda';
        if ($max !== $count || $last !== $count) $problems[] = "ada nomor hilang (max=$max, last_seq=$last)";
        if ($done !== $total) $problems[] = "hanya $done dari $total selesai";
        if ($dupCalled > 0) $problems[] = "$dupCalled tiket terpanggil lebih dari sekali";
        if ($noCall > 0) $problems[] = "$noCall tiket tidak pernah dipanggil";

        $this->table(['Pemeriksaan', 'Hasil'], [
            ['Tiket terbit', $count . ' / ' . $total],
            ['Nomor unik', $distinct],
            ['Nomor terbesar = last_seq', $max . ' = ' . $last],
            ['Tiket selesai', $done],
            ['Tiket terpanggil >1 kali', $dupCalled],
            ['Tiket tak pernah dipanggil', $noCall],
        ]);

        if ($problems) {
            foreach ($problems as $p) $this->error('GAGAL: ' . $p);

            return 1;
        }
        $this->info('LULUS: tidak ada nomor ganda/hilang dan tidak ada panggilan ganda.');

        return 0;
    }

    private function runWorkers($mode, $serviceId, $workers, $per)
    {
        $procs = [];
        for ($w = 1; $w <= $workers; $w++) {
            $cmd = '"' . PHP_BINARY . '" "' . base_path('artisan') . '" queue:sim-worker ' . $mode . ' ' . $serviceId . ' ' . $w . ' ' . $per;
            if (DIRECTORY_SEPARATOR === '\\') {
                $cmd = '"' . $cmd . '"'; // cmd.exe membuang kutip terluar
            }
            $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
            $procs[] = [$p, $pipes, $w];
        }
        foreach ($procs as $item) {
            list($p, $pipes, $w) = $item;
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $code = proc_close($p);
            $this->line('  pekerja ' . $w . ': ' . trim($out) . ($code ? '  [KODE ' . $code . '] ' . substr(trim($err), 0, 300) : ''));
        }
    }
}
