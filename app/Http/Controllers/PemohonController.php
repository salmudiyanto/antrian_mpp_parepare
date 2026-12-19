<?php

namespace App\Http\Controllers;

use App\Models\Counter;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Ticket;
use App\Services\Queue\PhoneNumber;
use App\Services\Queue\QueueException;
use App\Services\Wa\InboundHandler;
use App\Services\Queue\QueuePosition;
use App\Services\Queue\ServiceStatus;
use App\Models\OnlineRegistration;
use App\Services\Queue\Registrations;
use App\Support\Qr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class PemohonController extends Controller
{
    public function index()
    {
        $now = now();
        $services = Service::where('is_active', true)->orderBy('sort_order')->orderBy('code')->get();
        $waiting = \App\Models\Ticket::where('queue_date', $now->toDateString())->where('status', \App\Models\Ticket::STATUS_WAITING)
            ->selectRaw('service_id, COUNT(*) as n')->groupBy('service_id')->pluck('n', 'service_id');

        return view('pemohon.index', [
            'items' => $services->map(function ($s) use ($now, $waiting) {
                return ['service' => $s, 'status' => ServiceStatus::for($s, $now), 'waiting' => (int) $waiting->get($s->id, 0)];
            }),
            'today' => $now->copy()->locale('id')->translatedFormat('l, j F Y'),
        ]);
    }

    public function form(Service $service)
    {
        $status = ServiceStatus::for($service, now());
        if (!$service->is_active || !$status['can_issue']) {
            return redirect()->route('pemohon.index')->with('galat', $service->name . ': ' . $status['label'] . '.');
        }

        return view('pemohon.form', ['service' => $service, 'status' => $status]);
    }

    /** Mendaftar online: menghasilkan QR. Nomor antrean BARU terbit saat QR dipindai di kiosk. */
    public function ambil(Request $request, Service $service)
    {
        $limit = (int) Setting::getValue('online_rate_limit_per_hour', 10);
        $key = 'online-issue|' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

            return back()->withInput()->with('galat', 'Terlalu banyak pendaftaran dari perangkat ini. Coba lagi sekitar ' . $minutes . ' menit lagi, atau ambil nomor di kiosk.');
        }

        try {
            $reg = (new Registrations())->create($service, (string) $request->input('name'), (string) $request->input('phone'), $request->ip());
        } catch (QueueException $e) {
            // Pemilik QR yang sama (perangkat ini) diarahkan kembali ke QR-nya, bukan diberi galat.
            if ($e->reason === 'ALREADY_REGISTERED' && $e->registration
                && in_array($e->registration->token, (array) $request->session()->get('daftar', []), true)) {
                return redirect()->route('pemohon.daftar', $e->registration->token);
            }
            $fields = ['NAME_REQUIRED' => 'name', 'NAME_TOO_LONG' => 'name', 'PHONE_INVALID' => 'phone', 'ALREADY_ACTIVE' => 'phone', 'ALREADY_REGISTERED' => 'phone'];
            $back = back()->withInput();

            return isset($fields[$e->reason])
                ? $back->withErrors([$fields[$e->reason] => $e->getMessage()])
                : $back->with('galat', $e->getMessage());
        }

        RateLimiter::hit($key, 3600);
        $request->session()->push('daftar', $reg->token);

        return redirect()->route('pemohon.daftar', $reg->token);
    }

    /** Halaman QR pendaftaran. Setelah dipindai di kiosk, pemohon dialihkan ke tiket digitalnya. */
    public function daftar($token)
    {
        $reg = OnlineRegistration::with(['service', 'ticket'])->where('token', $token)->firstOrFail();

        if ($reg->status === OnlineRegistration::STATUS_CLAIMED && $reg->ticket) {
            return redirect()->route('pemohon.tiket', $reg->ticket->public_token);
        }

        $expired = $reg->isExpired() || $reg->queue_date->format('Y-m-d') !== now()->toDateString();

        return view('pemohon.daftar', [
            'reg' => $reg,
            'service' => $reg->service,
            'expired' => $expired,
            'qr' => $expired ? null : Qr::svg($reg->qrPayload(), 320),
            'waLink' => $expired ? null : $reg->waLink(),
            'waStatus' => $reg->waStatus(),
            'waResend' => $reg->canResendQr(),
            'maskedPhone' => PhoneNumber::mask($reg->phone),
        ]);
    }

    /**
     * Gambar QR (PNG) untuk dikirim lewat WhatsApp; diunduh gateway dari internet, jadi tanpa login: token 32 karakter
     * adalah pengamannya. Hanya selama QR berlaku (belum dipakai dan belum kedaluwarsa); tidak memuat data pribadi.
     */
    public function qrPng($token)
    {
        $reg = OnlineRegistration::where('token', $token)->firstOrFail();
        if ($reg->status !== OnlineRegistration::STATUS_REGISTERED || $reg->isExpired() || $reg->queue_date->format('Y-m-d') !== now()->toDateString()) {
            abort(404);
        }

        return response(Qr::png($reg->qrPayload()), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store, private',
            'Content-Disposition' => 'inline; filename="qr-antrean.png"',
        ]);
    }

    /** Kirim ulang QR ke WhatsApp. Hanya bila pemilik nomor sudah pernah mengirim kodenya dan jatah (3) masih ada. */
    public function kirimUlang($token)
    {
        $reg = OnlineRegistration::with('service')->where('token', $token)->firstOrFail();

        if ($reg->status !== OnlineRegistration::STATUS_REGISTERED || $reg->isExpired() || $reg->queue_date->format('Y-m-d') !== now()->toDateString()) {
            return redirect()->route('pemohon.daftar', $reg->token);
        }
        if (!$reg->canResendQr()) {
            return redirect()->route('pemohon.daftar', $reg->token)->with('galat', $reg->waLeft() < 1
                ? 'Jatah pengiriman QR (' . (int) config('wa.qr_max_replies', 3) . ' kali) sudah habis. Gunakan QR di halaman ini.'
                : 'Kirim dulu pesan berisi kode dari WhatsApp Anda lewat tombol "Kirim QR ke WhatsApp saya".');
        }

        (new InboundHandler())->sendQr($reg->fresh('service'));

        return redirect()->route('pemohon.daftar', $reg->token)->with('ok', 'QR dikirim ulang ke WhatsApp Anda.');
    }

    /** Koreksi nomor WhatsApp yang salah ketik (maksimal 2 kali). */
    public function ubahNomor(Request $request, $token)
    {
        $reg = OnlineRegistration::where('token', $token)->firstOrFail();

        try {
            (new Registrations())->changePhone($reg, (string) $request->input('phone'));
        } catch (QueueException $e) {
            $back = redirect()->route('pemohon.daftar', $reg->token);

            return in_array($e->reason, ['PHONE_INVALID', 'PHONE_SAME', 'ALREADY_REGISTERED', 'ALREADY_ACTIVE'], true)
                ? $back->withInput()->withErrors(['phone' => $e->getMessage()])
                : $back->with('galat', $e->getMessage());
        }

        return redirect()->route('pemohon.daftar', $reg->token)
            ->with('ok', 'Nomor WhatsApp diperbarui. Tekan tombol "Kirim QR ke WhatsApp saya" lagi dari nomor yang baru.');
    }

    public function daftarData($token)
    {
        $reg = OnlineRegistration::with('ticket')->where('token', $token)->firstOrFail();
        $claimed = $reg->status === OnlineRegistration::STATUS_CLAIMED && $reg->ticket;

        return response()->json([
            'status' => $claimed ? 'CLAIMED' : ($reg->isExpired() ? 'EXPIRED' : 'REGISTERED'),
            'url' => $claimed ? route('pemohon.tiket', $reg->ticket->public_token) : null,
            'wa_status' => $reg->waStatus(),
            'wa_resend' => $reg->canResendQr(),
        ])->header('Cache-Control', 'no-store');
    }
    public function tiket($token)
    {
        $ticket = $this->find($token);

        return view('pemohon.tiket', $this->snapshot($ticket) + ['ticket' => $ticket, 'service' => $ticket->service]);
    }

    public function data($token)
    {
        $ticket = $this->find($token);

        return response()->json($this->snapshot($ticket))->header('Cache-Control', 'no-store');
    }

    protected function find($token)
    {
        return Ticket::with(['service', 'counter'])->where('public_token', $token)->firstOrFail();
    }

    /** Keadaan tiket saat ini untuk halaman dan polling. Tidak memuat data pribadi siapa pun. */
    protected function snapshot(Ticket $t)
    {
        $date = $t->queue_date->format('Y-m-d');
        $current = Ticket::where('service_id', $t->service_id)->where('queue_date', $date)
            ->whereIn('status', [Ticket::STATUS_CALLED, Ticket::STATUS_SERVING])
            ->orderByDesc('called_at')->first();

        return [
            'status' => $t->status,
            'ahead' => $t->status === Ticket::STATUS_WAITING ? QueuePosition::ahead($t) : null,
            'now_calling' => $current ? $current->ticket_number : null,
            'counter_name' => $t->counter ? $t->counter->label : null,
            'call_count' => (int) $t->call_count,
            'max_recall' => (int) Setting::getValue('max_recall', 3),
            'near' => (int) Setting::getValue('near_turn_threshold', 2),
        ];
    }
}
