<?php

namespace App\Http\Controllers;

use App\Models\Service;
use App\Models\Ticket;
use App\Services\Queue\PhoneNumber;
use App\Services\Queue\ServiceStatus;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    const MAX_DAYS = 366;

    const STATUS_LABEL = [
        'WAITING' => 'Menunggu', 'CALLED' => 'Dipanggil', 'SERVING' => 'Dilayani',
        'DONE' => 'Selesai', 'SKIPPED' => 'Terlewat', 'CANCELLED' => 'Dibatalkan',
    ];

    public function index(Request $request)
    {
        $f = $this->filters($request);
        if (isset($f['error'])) {
            return back()->withInput()->with('galat', $f['error']);
        }

        $base = function () use ($f) { return $this->base($f); };

        $sum = $base()->selectRaw($this->summarySql())->first();
        $perService = $base()->join('services as s', 's.id', '=', 't.service_id')
            ->selectRaw('s.code, s.name, ' . $this->summarySql())->groupBy('s.id', 's.code', 's.name')->orderBy('s.sort_order')->orderBy('s.code')->get();
        $perDay = $base()->selectRaw('t.queue_date as day, ' . $this->summarySql())->groupBy('t.queue_date')->orderBy('t.queue_date')->get();

        $rows = $this->detail($f)->simplePaginate(50)->appends($request->query());
        $mask = $this->mustMask($request);
        $rows->getCollection()->transform(function ($r) use ($mask) {
            $r->phone_view = $r->phone ? ($mask ? PhoneNumber::mask($r->phone) : $r->phone) : null;

            return $r;
        });

        return view('laporan.index', [
            'f' => $f,
            'services' => Service::visibleTo($request->user())->orderBy('sort_order')->orderBy('code')->get(),
            'sum' => $sum,
            'perService' => $perService,
            'perDay' => $perDay,
            'rows' => $rows,
            'live' => $this->live($request),
            'statusLabel' => self::STATUS_LABEL,
            'masked' => $mask,
            'query' => $request->only(['from', 'to', 'service_id']),
        ]);
    }

    public function unduh(Request $request)
    {
        $f = $this->filters($request);
        if (isset($f['error'])) {
            return back()->with('galat', $f['error']);
        }
        $mask = $this->mustMask($request);
        $name = 'rekap-antrean-' . $f['from'] . '_sd_' . $f['to'] . '.csv';
        $query = $this->detail($f);

        return response()->streamDownload(function () use ($query, $mask) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
            $this->csv($out, ['Tanggal', 'Layanan', 'Nomor', 'Nama pemohon', 'Nomor WA', 'Sumber', 'Prioritas', 'Status',
                'Terbit', 'Dipanggil pertama', 'Mulai dilayani', 'Selesai', 'Menunggu (menit)', 'Dilayani (menit)', 'Loket']);
            foreach ($query->cursor() as $r) {
                $this->csv($out, [
                    $r->queue_date, $r->service_code . ' ' . $r->service_name, $r->ticket_number, $r->customer_name,
                    $r->phone ? ($mask ? PhoneNumber::mask($r->phone) : $r->phone) : '',
                    $r->source === 'online' ? 'Online' : 'Kiosk', $r->priority_category ?: '',
                    self::STATUS_LABEL[$r->status], $r->issued_at, $r->first_called_at, $r->serving_started_at, $r->finished_at,
                    $r->wait_sec !== null ? round($r->wait_sec / 60, 1) : '', $r->service_sec !== null ? round($r->service_sec / 60, 1) : '',
                    $r->counter_name,
                ]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Pimpinan loket melihat nomor WA tersamar; admin dan kepala MPP melihat penuh. */
    protected function mustMask(Request $request)
    {
        return !$request->user()->canSeeFullPhone();
    }

    protected function filters(Request $request)
    {
        $user = $request->user();
        $to = $this->date($request->input('to')) ?: now()->startOfDay();
        $from = $this->date($request->input('from')) ?: $to->copy()->startOfMonth();

        if ($from->gt($to)) {
            return ['error' => 'Tanggal mulai harus sebelum atau sama dengan tanggal akhir.'];
        }
        if ($from->diffInDays($to) > self::MAX_DAYS) {
            return ['error' => 'Rentang laporan maksimal ' . self::MAX_DAYS . ' hari.'];
        }

        $visible = Service::visibleTo($user)->pluck('services.id')->all();
        $serviceId = (int) $request->input('service_id');
        if ($serviceId) {
            abort_unless(in_array($serviceId, $visible, true), 403);
            $ids = [$serviceId];
        } else {
            $ids = $visible;
        }

        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'service_id' => $serviceId ?: null, 'ids' => $ids];
    }

    protected function date($v)
    {
        try {
            return $v && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? Carbon::createFromFormat('Y-m-d', $v)->startOfDay() : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    protected function base(array $f)
    {
        return DB::table('tickets as t')
            ->whereBetween('t.queue_date', [$f['from'], $f['to']])
            ->whereIn('t.service_id', $f['ids'] ?: [0]);
    }

    protected function summarySql()
    {
        return "COUNT(*) AS total,
            SUM(t.status = 'DONE') AS done,
            SUM(t.status = 'SKIPPED') AS skipped,
            SUM(t.status = 'CANCELLED') AS cancelled,
            SUM(t.status IN ('WAITING','CALLED','SERVING')) AS unfinished,
            SUM(t.source = 'online') AS online,
            SUM(t.source = 'kiosk') AS kiosk,
            SUM(t.is_priority = 1 OR t.priority_category IS NOT NULL) AS priority,
            AVG(CASE WHEN t.first_called_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, t.issued_at, t.first_called_at) END) AS avg_wait,
            AVG(CASE WHEN t.status = 'DONE' AND t.serving_started_at IS NOT NULL AND t.finished_at IS NOT NULL
                THEN TIMESTAMPDIFF(SECOND, t.serving_started_at, t.finished_at) END) AS avg_service";
    }

    protected function detail(array $f)
    {
        return $this->base($f)
            ->join('services as s', 's.id', '=', 't.service_id')
            ->leftJoin('counters as c', 'c.id', '=', 't.counter_id')
            ->selectRaw("t.queue_date, t.ticket_number, t.customer_name, t.phone, t.source, t.priority_category, t.is_priority, t.status,
                t.issued_at, t.first_called_at, t.serving_started_at, t.finished_at,
                s.code AS service_code, s.name AS service_name, c.name AS counter_name,
                CASE WHEN t.first_called_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, t.issued_at, t.first_called_at) END AS wait_sec,
                CASE WHEN t.serving_started_at IS NOT NULL AND t.finished_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, t.serving_started_at, t.finished_at) END AS service_sec")
            ->orderBy('t.queue_date')->orderBy('s.code')->orderBy('t.seq');
    }

    /** Keadaan hari ini (baca-saja) untuk layanan yang boleh dilihat peran ini. */
    protected function live(Request $request)
    {
        $now = now();
        $date = $now->toDateString();
        $services = Service::visibleTo($request->user())->where('services.is_active', true)->orderBy('sort_order')->orderBy('code')->get();
        $counts = Ticket::where('queue_date', $date)->selectRaw('service_id, status, COUNT(*) as n')->groupBy('service_id', 'status')->get()
            ->groupBy('service_id');
        $desks = DB::table('counter_sessions as cs')->join('counters as c', 'c.id', '=', 'cs.counter_id')
            ->whereNull('cs.ended_at')->selectRaw('c.service_id, COUNT(*) as n')->groupBy('c.service_id')->pluck('n', 'service_id');

        return $services->map(function ($s) use ($counts, $desks, $now) {
            $by = $counts->get($s->id) ? $counts->get($s->id)->pluck('n', 'status') : collect();

            return [
                'service' => $s, 'status' => ServiceStatus::for($s, $now),
                'waiting' => (int) $by->get('WAITING', 0), 'active' => (int) $by->get('CALLED', 0) + (int) $by->get('SERVING', 0),
                'done' => (int) $by->get('DONE', 0), 'desks' => (int) $desks->get($s->id, 0),
            ];
        });
    }

    /** Sel CSV: awali = + - @ dengan tanda petik agar tidak dijalankan sebagai rumus oleh Excel. */
    protected function csv($out, array $cells)
    {
        $safe = array_map(function ($v) {
            $v = (string) $v;
            if ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) {
                $v = "'" . $v;
            }

            return $v;
        }, $cells);
        fputcsv($out, $safe, ';');
    }
}
