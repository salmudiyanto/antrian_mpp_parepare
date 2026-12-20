<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Setting;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Services\Queue\ServiceStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TvController extends Controller
{
    public function index(Request $request)
    {
        // Versi rekaman suara = waktu ubah berkas terbaru. Mengganti satu rekaman (mis. meja.mp3) cukup disalin;
        // alamatnya berubah sehingga browser TV dan cache perantara memuat yang baru.
        $audioVersion = max(array_merge([0], array_map('filemtime', glob(public_path('audio/*')) ?: [])));

        return view('tv.index', ['dataUrl' => route('tv.data'), 'viewer' => $request->query('peran') === 'penampil', 'audioVersion' => $audioVersion]);
    }

    /**
     * Data layar TV. Tanpa nama atau nomor WA pemohon: hanya nomor tiket, loket, dan status layanan.
     * ?since=<id peristiwa>: kembalikan panggilan baru sejak id itu. Tanpa since (muat pertama),
     * hanya kursor yang dikembalikan, jadi memuat ulang layar tidak membunyikan ulang panggilan lama.
     */
    public function data(Request $request)
    {
        $now = now();
        $date = $now->toDateString();

        $cursor = (int) TicketEvent::max('id');
        $events = [];
        $loket = Service::loketNumbers();
        if ($request->has('since')) {
            $since = (int) $request->input('since');
            $events = DB::table('ticket_events as e')
                ->join('tickets as t', 't.id', '=', 'e.ticket_id')
                ->join('services as s', 's.id', '=', 't.service_id')
                ->leftJoin('counters as c', 'c.id', '=', 'e.counter_id')
                ->whereIn('e.event_type', [TicketEvent::CALLED, TicketEvent::RECALLED])
                ->where('e.id', '>', $since)
                ->where('e.created_at', '>=', $now->copy()->subMinutes(2)->toDateTimeString())
                ->orderBy('e.id')->limit(10)
                ->get(['e.id', 'e.event_type', 't.ticket_number', 't.seq', 's.id as service_id', 's.code', 'c.number as counter_number', 'c.name as counter_name'])
                ->map(function ($r) use ($loket) {
                    return [
                        'id' => (int) $r->id, 'type' => $r->event_type, 'number' => $r->ticket_number,
                        'code' => $r->code, 'seq' => (int) $r->seq,
                        'loket_number' => $loket[$r->service_id] ?? 0,
                        'counter_number' => (int) $r->counter_number, 'counter_name' => $r->counter_name,
                    ];
                })->all();
            // Ada panggilan baru: maju sampai yang terakhir dikirim (sisanya diambil pada polling berikutnya).
            // Tidak ada: lompat ke ujung agar kursor tidak tertinggal oleh peristiwa non-panggilan.
            $cursor = $events ? max(array_column($events, 'id')) : $cursor;
        }

        $ttl = (int) config('tv.cache_seconds', 0);
        $shared = $ttl > 0
            ? Cache::remember('tv.shared', $ttl, function () use ($now, $date) { return $this->shared($now, $date); })
            : $this->shared($now, $date);

        return response()->json(array_merge(['cursor' => $cursor, 'events' => $events], $shared))
            ->header('Cache-Control', 'no-store');
    }

    /** Bagian yang sama untuk semua TV; dicache singkat agar 10 TV tidak mengulang query yang sama. */
    protected function shared($now, $date)
    {
        $loket = Service::loketNumbers();
        $calling = Ticket::with(['counter', 'service'])
            ->where('queue_date', $date)->where('status', Ticket::STATUS_CALLED)
            ->orderByDesc('called_at')->limit(4)->get()
            ->map(function ($t) use ($loket) {
                return [
                    'number' => $t->ticket_number,
                    'loket_number' => $loket[$t->service_id] ?? 0,
                    'counter_number' => $t->counter ? (int) $t->counter->number : null,
                    'counter_name' => $t->counter ? $t->counter->name : null,
                    'service' => $t->service->name,
                    'priority' => (bool) $t->is_priority,
                ];
            })->all();

        return [
            'calling' => $calling,
            'cells' => $this->cells($now, $date),
            'announcements' => $this->announcements($now),
            'running_text' => (string) Setting::getValue('running_text', ''),
        ];
    }

    protected function cells($now, $date)
    {
        $services = Service::where('is_active', true)->orderBy('sort_order')->orderBy('code')->get();

        $active = Ticket::where('queue_date', $date)
            ->whereIn('status', [Ticket::STATUS_CALLED, Ticket::STATUS_SERVING])
            ->orderBy('called_at')->get()->groupBy('service_id');
        $last = Ticket::where('queue_date', $date)->whereNotNull('first_called_at')
            ->orderBy('called_at')->get(['service_id', 'ticket_number', 'called_at'])->groupBy('service_id');

        return $services->map(function ($s) use ($now, $active, $last) {
            $status = ServiceStatus::for($s, $now);
            $busy = $active->get($s->id);
            $lastTicket = $last->get($s->id) ? $last->get($s->id)->last() : null;

            if (!$status['can_issue'] && !$busy) {
                $word = 'Tutup';
            } elseif ($status['code'] === 'BREAK' && !$busy) {
                $word = 'Istirahat';
            } elseif ($busy) {
                $word = 'Melayani';
            } else {
                $word = 'Belum dipanggil';
            }

            return [
                'code' => $s->code,
                'name' => $s->name,
                'short' => $s->short_name !== '' ? $s->short_name : $s->name,
                'word' => $word,
                'last' => $lastTicket ? $lastTicket->ticket_number : null,
            ];
        })->values()->all();
    }

    /** Menyajikan berkas pengumuman lewat route (tanpa tautan simbolik public/storage); mendukung Range untuk video. */
    public function media(Announcement $announcement)
    {
        $disk = Storage::disk('public');
        abort_unless($disk->exists($announcement->file_path), 404);

        return response()->file($disk->path($announcement->file_path), [
            'Content-Type' => $announcement->mime_type ?: $disk->mimeType($announcement->file_path),
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    protected function announcements($now)
    {
        $items = Announcement::playable($now)->get();
        return [
            'version' => md5($items->map(function ($a) {
                return $a->id . ':' . optional($a->updated_at)->timestamp;
            })->implode(',')),
            'items' => $items->map(function ($a) {
                return [
                    'id' => $a->id,
                    'type' => $a->media_type,
                    // Hanya path (tanpa host): hasil ini dicache dan dipakai bersama semua layar TV, sedangkan tiap layar
                    // bisa dibuka lewat alamat berbeda (domain, IP LAN, localhost:8181). Path relatif selalu menuju asal halaman itu sendiri.
                    'url' => parse_url(route('tv.media', $a), PHP_URL_PATH) . '?v=' . optional($a->updated_at)->timestamp,
                    'title' => $a->title,
                    'caption' => $a->caption,
                    'seconds' => max(3, (int) $a->duration_seconds),
                ];
            })->all(),
        ];
    }
}
