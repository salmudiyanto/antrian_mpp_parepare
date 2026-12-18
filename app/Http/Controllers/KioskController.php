<?php

namespace App\Http\Controllers;

use App\Models\PrintJob;
use App\Models\Service;
use App\Models\Ticket;
use App\Services\Printing\PrintMode;
use App\Services\Queue\QueueException;
use App\Services\Queue\QueuePosition;
use App\Services\Queue\Reprints;
use App\Services\Queue\Registrations;
use App\Services\Queue\ServiceStatus;
use App\Services\Queue\TicketIssuer;
use App\Support\Receipt;
use Illuminate\Http\Request;

class KioskController extends Controller
{
    public function index(Request $request)
    {
        PrintMode::remember($request);
        $now = now();
        $date = $now->toDateString();
        $services = Service::where('is_active', true)->orderBy('sort_order')->orderBy('code')->get();
        $waiting = Ticket::where('queue_date', $date)->where('status', Ticket::STATUS_WAITING)
            ->selectRaw('service_id, COUNT(*) as n')->groupBy('service_id')->pluck('n', 'service_id');

        $tiles = $services->map(function ($s) use ($now, $waiting) {
            return ['service' => $s, 'status' => ServiceStatus::for($s, $now), 'waiting' => (int) $waiting->get($s->id, 0)];
        });

        return view('kiosk.index', ['tiles' => $tiles, 'key' => $request->input('key')]);
    }

    public function jenis(Request $request, Service $service)
    {
        $status = ServiceStatus::for($service, now());
        if (!$status['can_issue']) {
            return redirect()->route('kiosk.index', ['key' => $request->input('key')])
                ->with('galat', $service->name . ': ' . $status['label'] . '.');
        }

        return view('kiosk.jenis', ['service' => $service, 'status' => $status, 'key' => $request->input('key')]);
    }

    public function ambil(Request $request, Service $service)
    {
        $category = $request->input('category');
        $category = $category === '' ? null : $category;

        try {
            $ticket = (new TicketIssuer())->issue($service, Ticket::SOURCE_KIOSK, [
                'priority_category' => $category,
                'ip' => $request->ip(),
            ]);
        } catch (QueueException $e) {
            return redirect()->route('kiosk.index', ['key' => $request->input('key')])->with('galat', $e->getMessage());
        }

        $this->queuePrint($request, $ticket);

        return redirect()->route('kiosk.tiket', ['token' => $ticket->public_token, 'key' => $request->input('key')]);
    }

    /** QR pendaftaran online dipindai di kiosk: terbitkan nomor antrean sekarang. */
    public function scan(Request $request)
    {
        try {
            $ticket = (new Registrations())->claim((string) $request->input('code'));
        } catch (QueueException $e) {
            // QR yang sudah dipakai di kiosk = pemohon minta struknya dicetak ulang.
            if ($e->reason === 'QR_USED' && $e->registration && $e->registration->ticket) {
                return $this->reprintTicket($request, $e->registration->ticket);
            }
            return redirect()->route('kiosk.index', ['key' => $request->input('key')])->with('galat', $e->getMessage());
        }

        $this->queuePrint($request, $ticket);

        return redirect()->route('kiosk.tiket', ['token' => $ticket->public_token, 'key' => $request->input('key')]);
    }

    /** Layar cetak ulang manual: pilih layanan lalu ketik nomor. */
    public function cetakUlang(Request $request)
    {
        $services = Service::where('is_active', true)->orderBy('sort_order')->orderBy('code')->get();

        return view('kiosk.ulang', ['services' => $services, 'key' => $request->input('key')]);
    }

    public function cetakUlangProses(Request $request)
    {
        $request->validate(['service_id' => 'required|integer', 'number' => 'required|digits_between:1,4']);
        $service = Service::where('is_active', true)->find($request->input('service_id'));

        try {
            if (!$service) {
                throw new QueueException('SERVICE_UNKNOWN', 'Layanan tidak ditemukan.');
            }
            $ticket = (new Reprints())->find($service, $request->input('number'));
        } catch (QueueException $e) {
            return redirect()->route('kiosk.ulang', ['key' => $request->input('key')])->with('galat', $e->getMessage());
        }

        return $this->reprintTicket($request, $ticket);
    }

    /** Cetak ulang satu tiket: jalur ESC/POS membuat pekerjaan salinan, jalur Chrome dicetak halaman tiket. */
    private function reprintTicket(Request $request, Ticket $ticket)
    {
        try {
            $copy = (new Reprints())->reprint($ticket);
        } catch (QueueException $e) {
            return redirect()->route('kiosk.index', ['key' => $request->input('key')])->with('galat', $e->getMessage());
        }
        if (PrintMode::for($request) === PrintMode::ESCPOS) {
            PrintJob::enqueue($ticket, $copy);
        }

        return redirect()->route('kiosk.tiket', ['token' => $ticket->public_token, 'key' => $request->input('key')]);
    }

    /** Jalur ESC/POS: struk dicetak oleh pekerja di PC kiosk. Jalur Chrome dicetak halaman tiket. */
    private function queuePrint(Request $request, Ticket $ticket)
    {
        if (PrintMode::for($request) === PrintMode::ESCPOS) {
            PrintJob::enqueue($ticket);
        }
    }

    public function tiket(Request $request, $token)
    {
        $ticket = Ticket::where('public_token', $token)->firstOrFail();
        $window = now()->subMinutes(10);
        $reprinted = $ticket->last_reprint_at && $ticket->last_reprint_at->gt($window);
        abort_unless(($ticket->created_at && $ticket->created_at->gt($window)) || $reprinted, 404);
        $copy = $reprinted ? (int) $ticket->reprint_count : 0;

        $ahead = QueuePosition::ahead($ticket);

        return view('kiosk.tiket', [
            'ticket' => $ticket,
            'service' => $ticket->service,
            'ahead' => $ahead,
            'receipt' => Receipt::lines($ticket->load('service'), $ahead, $copy),
            'copy' => $copy,
            'printMode' => PrintMode::for($request),
            'key' => $request->input('key'),
        ]);
    }
}
