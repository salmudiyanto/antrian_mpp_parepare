<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Ticket;
use App\Services\Queue\QueueControl;
use App\Services\Queue\QueueException;
use App\Services\Queue\ServiceStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MonitorController extends Controller
{
    public function index()
    {
        $now = now();
        $date = $now->toDateString();
        $count = function ($statuses) use ($date) {
            return Ticket::where('queue_date', $date)->whereIn('status', $statuses)
                ->selectRaw('service_id, COUNT(*) as n')->groupBy('service_id')->pluck('n', 'service_id');
        };
        $waiting = $count([Ticket::STATUS_WAITING]);
        $active = $count([Ticket::STATUS_CALLED, Ticket::STATUS_SERVING]);
        $done = $count([Ticket::STATUS_DONE]);
        $desks = DB::table('counter_sessions as cs')->join('counters as c', 'c.id', '=', 'cs.counter_id')
            ->whereNull('cs.ended_at')->selectRaw('c.service_id, COUNT(*) as n')->groupBy('c.service_id')->pluck('n', 'service_id');
        $calling = DB::table('tickets')->where('queue_date', $date)->whereIn('status', [Ticket::STATUS_CALLED, Ticket::STATUS_SERVING])
            ->orderBy('id')->get(['service_id', 'ticket_number'])->groupBy('service_id');
        $deskTotal = DB::table('counters')->where('is_active', true)->selectRaw('service_id, COUNT(*) as n')->groupBy('service_id')->pluck('n', 'service_id');
        $states = DB::table('service_day_state')->where('queue_date', $date)->get()->keyBy('service_id');

        $rows = Service::orderBy('sort_order')->orderBy('code')->get()->map(function ($s) use ($now, $waiting, $active, $done, $desks, $states, $calling, $deskTotal) {
            $st = $states->get($s->id);

            return [
                'service' => $s,
                'status' => $s->is_active ? ServiceStatus::for($s, $now) : ['code' => 'INACTIVE', 'label' => 'Nonaktif', 'can_issue' => false],
                'waiting' => (int) $waiting->get($s->id, 0),
                'active' => (int) $active->get($s->id, 0),
                'done' => (int) $done->get($s->id, 0),
                'desks' => (int) $desks->get($s->id, 0),
                'desks_total' => (int) $deskTotal->get($s->id, 0),
                'serving_numbers' => $calling->has($s->id) ? $calling->get($s->id)->pluck('ticket_number')->implode(', ') : '',
                'closed' => $st && $st->issuing_closed,
                'closed_reason' => $st ? $st->closed_reason : null,
                'closed_by_role' => $st ? $st->closed_by_role : null,
            ];
        });

        // Jalur cetak ESC/POS: gagal cetak hari ini, dan antrean macet (pekerja di PC kiosk mungkin mati).
        $print = [
            'failed' => DB::table('print_jobs')->where('status', 'FAILED')->where('created_at', '>=', $date . ' 00:00:00')->count(),
            'late' => DB::table('print_jobs')->where('status', 'PENDING')->where('created_at', '<', $now->copy()->subSeconds(60)->toDateTimeString())->count(),
        ];

        return view('admin.monitor', ['rows' => $rows, 'reasons' => $this->reasons(), 'print' => $print, 'summary' => $this->summary($rows), 'time' => $now->format('H.i')]);
    }

    private function summary($rows)
    {
        $open = $rows->filter(function ($r) { return !$r['closed'] && $r['status']['code'] === 'OPEN'; })->count();
        $break = $rows->filter(function ($r) { return !$r['closed'] && $r['status']['code'] === 'BREAK'; })->count();
        $closed = $rows->filter(function ($r) { return $r['closed']; })->count();
        $off = $rows->count() - $open - $break - $closed;

        return 'Menampilkan ' . $rows->count() . ' layanan: ' . $open . ' buka, ' . $break . ' istirahat, ' . $closed . ' nomor ditutup, ' . $off . ' libur, nonaktif, atau belum buka. ' . $rows->sum('waiting') . ' orang menunggu.';
    }

    public function tutup(Request $request, Service $service)
    {
        return $this->run(function () use ($request, $service) {
            (new QueueControl())->closeIssuing($request->user(), $service, $request->input('reason'), $request->input('note'));

            return 'Nomor ' . $service->name . ' ditutup.';
        });
    }

    public function buka(Request $request, Service $service)
    {
        return $this->run(function () use ($request, $service) {
            (new QueueControl())->openIssuing($request->user(), $service);

            return 'Nomor ' . $service->name . ' dibuka.';
        });
    }

    protected function run(callable $fn)
    {
        try {
            return redirect()->route('admin.monitor')->with('info', $fn());
        } catch (QueueException $e) {
            return redirect()->route('admin.monitor')->with('galat', $e->getMessage());
        }
    }

    protected function reasons()
    {
        return [
            'ISTIRAHAT' => 'Istirahat', 'KELUAR_LOKET' => 'Keluar loket sebentar', 'KUOTA_PENUH' => 'Kuota hari ini penuh',
            'KENDALA_SISTEM' => 'Kendala sistem', 'LAINNYA' => 'Lainnya',
        ];
    }
}
