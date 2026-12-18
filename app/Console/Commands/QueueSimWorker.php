<?php

namespace App\Console\Commands;

use App\Models\Counter;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Queue\CounterSessions;
use App\Services\Queue\QueueException;
use App\Services\Queue\TicketCaller;
use App\Services\Queue\TicketIssuer;
use Illuminate\Console\Command;

/** Dipakai oleh queue:concurrency-check. Satu proses = satu pekerja. Bukan untuk dipanggil manual. */
class QueueSimWorker extends Command
{
    protected $signature = 'queue:sim-worker {mode : issue|serve} {service} {worker} {count}';
    protected $description = 'Pekerja simulasi untuk uji konkurensi antrean';
    protected $hidden = true;

    public function handle()
    {
        $service = Service::findOrFail($this->argument('service'));
        $worker = (int) $this->argument('worker');
        $count = (int) $this->argument('count');

        if ($this->argument('mode') === 'issue') {
            $issuer = new TicketIssuer();
            $ok = 0;
            for ($i = 0; $i < $count; $i++) {
                $cat = ($i % 5 === 0) ? Ticket::PRIORITY_LANSIA : null;
                $issuer->issue($service, Ticket::SOURCE_KIOSK, ['priority_category' => $cat]);
                $ok++;
            }
            $this->line('issued=' . $ok);

            return 0;
        }

        $user = User::where('username', 'sim' . $worker)->firstOrFail();
        $counter = Counter::where('service_id', $service->id)->where('number', $worker)->firstOrFail();
        (new CounterSessions())->start($user, $counter);
        $caller = new TicketCaller();
        $served = 0;
        $empty = 0;
        while ($empty < 3) {
            try {
                $t = $caller->callNext($user, $counter);
            } catch (QueueException $e) {
                if ($e->reason === 'NO_QUEUE') {
                    $empty++;
                    usleep(100000);
                    continue;
                }
                throw $e;
            }
            $caller->startServing($user, $t);
            $caller->setName($user, $t, 'Warga ' . $t->ticket_number);
            $caller->finish($user, $t);
            $served++;
        }
        $this->line('served=' . $served);

        return 0;
    }
}
