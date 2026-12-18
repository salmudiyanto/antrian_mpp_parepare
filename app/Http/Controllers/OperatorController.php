<?php

namespace App\Http\Controllers;

use App\Models\Counter;
use App\Models\Setting;
use App\Models\Ticket;
use App\Services\Queue\Availability;
use App\Services\Queue\CounterSessions;
use App\Services\Queue\QueueControl;
use App\Services\Queue\QueueException;
use App\Services\Queue\TicketCaller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OperatorController extends Controller
{
    public function dashboard(Request $request)
    {
        $user = $request->user();
        $session = (new CounterSessions())->active($user);

        if (!$session) {
            $counters = Counter::with('service')
                ->where('is_active', true)
                ->whereIn('service_id', $user->services()->pluck('services.id'))
                ->orderBy('service_id')->orderBy('number')->get();
            $taken = DB::table('counter_sessions')->whereNull('ended_at')->pluck('user_id', 'counter_id');

            return view('operator.pilih-loket', ['counters' => $counters, 'taken' => $taken]);
        }

        return view('operator.dashboard', $this->panel($session) + ['reasons' => $this->reasons()]);
    }

    /**
     * Keadaan panel untuk satu sesi loket. Dipakai render awal dan polling, jadi tombol
     * "Panggil berikutnya" selalu mengikuti keadaan terbaru (antrean baru, jeda, loket ditutup).
     */
    protected function panel($session)
    {
        $counter = $session->counter;
        $service = $counter->service;
        $date = now()->toDateString();
        $state = DB::table('service_day_state')->where('service_id', $service->id)->where('queue_date', $date)->first();
        $counterState = DB::table('counter_day_state')->where('counter_id', $counter->id)->where('queue_date', $date)->first();

        $current = Ticket::where('counter_id', $counter->id)->where('queue_date', $date)
            ->whereIn('status', [Ticket::STATUS_CALLED, Ticket::STATUS_SERVING])->first();
        $lists = $this->lists($service->id, $date);
        $onBreak = Availability::onBreak($service, now());
        $breakEnd = Availability::breakEnd($service, now());
        $issuingClosed = $state && $state->issuing_closed;
        $counterClosed = $counterState && $counterState->is_closed;

        if ($current) {
            $hint = 'Selesaikan atau lewati ' . $current->ticket_number . ' dulu.';
        } elseif ($counterClosed) {
            $hint = 'Buka loket untuk memanggil.';
        } elseif ($onBreak) {
            $hint = 'Aktif lagi pukul ' . $breakEnd . '.';
        } elseif ($lists['waitingTotal'] === 0) {
            $hint = 'Tidak ada antrean yang menunggu.';
        } else {
            $hint = 'Berikutnya: ' . $lists['waiting']->first()->ticket_number . '.';
        }

        return [
            'counter' => $counter,
            'service' => $service,
            'current' => $current,
            'issuingClosed' => $issuingClosed,
            'issuingReason' => $state ? $state->closed_reason : null,
            'closedByAdmin' => $state && $state->closed_by_role === 'admin',
            'counterClosed' => $counterClosed,
            'counterReason' => $counterState ? $counterState->closed_reason : null,
            'onBreak' => $onBreak,
            'breakEnd' => $breakEnd,
            'maxRecall' => (int) Setting::getValue('max_recall', 3),
            'lists' => $lists,
            'canCall' => !$current && !$onBreak && !$counterClosed && $lists['waitingTotal'] > 0,
            'callHint' => $hint,
            // Berubah bila keadaan yang membentuk spanduk dan tombol kontrol berubah; halaman lalu dimuat ulang.
            'signature' => implode('|', [(int) $issuingClosed, (int) $counterClosed, (int) $onBreak, $current ? $current->id . $current->status : '-']),
        ];
    }
    /** Polling: daftar kanan + keadaan tombol Panggil. Mengembalikan JSON agar panel kiri (isian nama) tidak disentuh. */
    public function daftar(Request $request)
    {
        $session = (new CounterSessions())->active($request->user());
        abort_unless($session, 404);

        $p = $this->panel($session);

        return response()->json([
            'html' => view('operator._daftar', ['lists' => $p['lists']])->render(),
            'can_call' => $p['canCall'],
            'hint' => $p['callHint'],
            'signature' => $p['signature'],
        ])->header('Cache-Control', 'no-store');
    }
    public function pilihLoket(Request $request)
    {
        $counter = Counter::findOrFail((int) $request->input('counter_id'));

        return $this->act(function () use ($request, $counter) {
            (new CounterSessions())->start($request->user(), $counter);
        });
    }

    public function akhiriSesi(Request $request)
    {
        return $this->act(function () use ($request) {
            if ($this->activeTicket($request)) {
                throw new QueueException('COUNTER_BUSY', 'Selesaikan atau lewati tiket yang sedang aktif sebelum berganti loket.');
            }
            (new CounterSessions())->end($request->user());
        });
    }

    public function panggil(Request $request)
    {
        return $this->act(function () use ($request) {
            $session = $this->session($request);
            $t = (new TicketCaller())->callNext($request->user(), $session->counter);

            return 'Memanggil ' . $t->ticket_number . '.';
        });
    }

    public function panggilUlang(Request $request, Ticket $ticket)
    {
        return $this->act(function () use ($request, $ticket) {
            (new TicketCaller())->recall($request->user(), $ticket);

            return 'Memanggil ulang ' . $ticket->ticket_number . '.';
        });
    }

    public function mulai(Request $request, Ticket $ticket)
    {
        return $this->act(function () use ($request, $ticket) {
            (new TicketCaller())->startServing($request->user(), $ticket);
        });
    }

    public function nama(Request $request, Ticket $ticket)
    {
        return $this->act(function () use ($request, $ticket) {
            (new TicketCaller())->setName($request->user(), $ticket, $request->input('customer_name'));

            return 'Nama tersimpan.';
        });
    }

    public function selesai(Request $request, Ticket $ticket)
    {
        return $this->act(function () use ($request, $ticket) {
            (new TicketCaller())->finish($request->user(), $ticket);

            return $ticket->ticket_number . ' selesai.';
        });
    }

    public function lewati(Request $request, Ticket $ticket)
    {
        return $this->act(function () use ($request, $ticket) {
            (new TicketCaller())->skip($request->user(), $ticket);

            return $ticket->ticket_number . ' dilewati.';
        });
    }

    public function turunkan(Request $request, Ticket $ticket)
    {
        return $this->act(function () use ($request, $ticket) {
            (new TicketCaller())->demote($request->user(), $ticket);

            return $ticket->ticket_number . ' kini diperlakukan sebagai reguler.';
        });
    }

    public function sisipkan(Request $request, Ticket $ticket)
    {
        return $this->act(function () use ($request, $ticket) {
            (new TicketCaller())->reactivate($request->user(), $ticket);

            return $ticket->ticket_number . ' disisipkan kembali sebagai berikutnya.';
        });
    }

    public function tutupNomor(Request $request)
    {
        return $this->act(function () use ($request) {
            $s = $this->session($request);
            (new QueueControl())->closeIssuing($request->user(), $s->counter->service, $request->input('reason'), $request->input('note'));

            return 'Nomor antrean ditutup.';
        });
    }

    public function bukaNomor(Request $request)
    {
        return $this->act(function () use ($request) {
            $s = $this->session($request);
            (new QueueControl())->openIssuing($request->user(), $s->counter->service);

            return 'Nomor antrean dibuka.';
        });
    }

    public function tutupLoket(Request $request)
    {
        return $this->act(function () use ($request) {
            $s = $this->session($request);
            (new QueueControl())->closeCounter($request->user(), $s->counter, $request->input('reason'), $request->input('note'));

            return 'Loket ditutup.';
        });
    }

    public function bukaLoket(Request $request)
    {
        return $this->act(function () use ($request) {
            $s = $this->session($request);
            (new QueueControl())->openCounter($request->user(), $s->counter);

            return 'Loket dibuka.';
        });
    }

    /** Jalankan aksi; QueueException menjadi pesan galat yang jelas, bukan halaman 500. */
    protected function act(callable $fn)
    {
        try {
            $message = $fn();
        } catch (QueueException $e) {
            return redirect()->route('operator.dashboard')->with('galat', $e->getMessage());
        }

        $redirect = redirect()->route('operator.dashboard');

        return is_string($message) ? $redirect->with('info', $message) : $redirect;
    }

    protected function session(Request $request)
    {
        $session = (new CounterSessions())->active($request->user());
        if (!$session) {
            throw new QueueException('NO_SESSION', 'Pilih loket Anda terlebih dulu.');
        }

        return $session;
    }

    protected function activeTicket(Request $request)
    {
        $session = (new CounterSessions())->active($request->user());

        return $session ? Ticket::where('counter_id', $session->counter_id)
            ->where('queue_date', now()->toDateString())
            ->whereIn('status', [Ticket::STATUS_CALLED, Ticket::STATUS_SERVING])->exists() : false;
    }

    protected function lists($serviceId, $date)
    {
        $base = Ticket::where('service_id', $serviceId)->where('queue_date', $date);

        return [
            'waiting' => (clone $base)->where('status', Ticket::STATUS_WAITING)
                ->orderByDesc('is_priority')->orderBy('queue_rank')->orderBy('id')->limit(30)->get(),
            'waitingTotal' => (clone $base)->where('status', Ticket::STATUS_WAITING)->count(),
            'skipped' => (clone $base)->where('status', Ticket::STATUS_SKIPPED)->orderBy('skipped_at')->get(),
            'done' => (clone $base)->where('status', Ticket::STATUS_DONE)->count(),
        ];
    }

    protected function reasons()
    {
        return [
            'ISTIRAHAT' => 'Istirahat',
            'KELUAR_LOKET' => 'Keluar loket sebentar',
            'KUOTA_PENUH' => 'Kuota hari ini penuh',
            'KENDALA_SISTEM' => 'Kendala sistem',
            'LAINNYA' => 'Lainnya',
        ];
    }
}
