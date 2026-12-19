<?php

namespace App\Services\Queue;

use App\Models\OnlineRegistration;
use App\Models\Service;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pendaftaran online dan penukarannya menjadi nomor antrean di kiosk.
 * Mendaftar TIDAK mengambil nomor: nomor terbit saat QR dipindai (claim), lewat TicketIssuer
 * sehingga semua aturan (jadwal, tutup nomor, satu WA satu tiket aktif, penguncian) tetap berlaku.
 */
class Registrations
{
    public function create(Service $service, $name, $phone, $ip = null)
    {
        $name = trim(preg_replace('/\s+/', ' ', (string) $name));
        if ($name === '') {
            throw new QueueException('NAME_REQUIRED', 'Nama lengkap wajib diisi.');
        }
        if (mb_strlen($name) > 100) {
            throw new QueueException('NAME_TOO_LONG', 'Nama terlalu panjang (maksimal 100 karakter).');
        }
        $normalized = PhoneNumber::normalize($phone);
        if ($normalized === null) {
            throw new QueueException('PHONE_INVALID', 'Nomor WhatsApp tidak valid. Contoh: 08xxxxxxxxxx.');
        }

        $now = now();
        $date = $now->toDateString();
        $state = DB::table('service_day_state')->where('service_id', $service->id)->where('queue_date', $date)->first();
        Availability::assertCanIssue($service, $now, $state);

        $active = OnlineRegistration::where('phone', $normalized)->where('service_id', $service->id)
            ->where('queue_date', $date)->where('status', OnlineRegistration::STATUS_REGISTERED)
            ->where('expires_at', '>=', $now)->first();
        if ($active) {
            $e = new QueueException('ALREADY_REGISTERED', 'Nomor WhatsApp ini masih punya QR pendaftaran yang aktif untuk layanan ini. Gunakan QR itu, atau tunggu sampai kedaluwarsa.');
            $e->registration = $active;
            throw $e;
        }
        $hasTicket = Ticket::where('phone', $normalized)->where('service_id', $service->id)->where('queue_date', $date)
            ->whereIn('status', Ticket::ACTIVE_STATUSES)->exists();
        if ($hasTicket) {
            throw new QueueException('ALREADY_ACTIVE', 'Nomor WhatsApp ini masih punya antrean aktif di layanan ini.');
        }

        $schedule = Availability::schedule($service, $now);

        return OnlineRegistration::create([
            'service_id' => $service->id,
            'queue_date' => $date,
            'customer_name' => $name,
            'phone' => $normalized,
            'token' => strtolower(Str::random(32)),
            'wa_code' => $this->newWaCode($date),
            'status' => OnlineRegistration::STATUS_REGISTERED,
            'expires_at' => $now->copy()->setTimeFromTimeString($schedule->close_time),
            'created_ip' => $ip,
        ]);
    }

    /**
     * Koreksi nomor WhatsApp yang salah ketik. Kode WhatsApp diganti baru (kode lama tidak berlaku lagi);
     * jatah balasan QR tidak direset supaya tidak menjadi celah pengiriman berulang.
     */
    public function changePhone(OnlineRegistration $reg, $phone)
    {
        return DB::transaction(function () use ($reg, $phone) {
            $reg = OnlineRegistration::where('id', $reg->id)->lockForUpdate()->firstOrFail();

            if ($reg->status === OnlineRegistration::STATUS_CLAIMED) {
                throw new QueueException('QR_USED', 'QR ini sudah dipakai, nomor tidak bisa diubah lagi.');
            }
            if ($reg->queue_date->format('Y-m-d') !== now()->toDateString() || $reg->expires_at->lt(now())) {
                throw new QueueException('QR_EXPIRED', 'QR sudah kedaluwarsa. Daftar ulang untuk mendapatkan QR baru.');
            }
            if ($reg->phoneChangesLeft() < 1) {
                throw new QueueException('PHONE_CHANGE_LIMIT', 'Nomor sudah pernah diubah ' . (int) config('wa.phone_max_changes', 2) . ' kali. Daftar ulang bila masih salah.');
            }
            $normalized = PhoneNumber::normalize($phone);
            if ($normalized === null) {
                throw new QueueException('PHONE_INVALID', 'Nomor WhatsApp tidak valid. Contoh: 08xxxxxxxxxx.');
            }
            if ($normalized === $reg->phone) {
                throw new QueueException('PHONE_SAME', 'Nomor itu sama dengan nomor yang sudah terdaftar.');
            }

            $date = $reg->queue_date->format('Y-m-d');
            $other = OnlineRegistration::where('phone', $normalized)->where('service_id', $reg->service_id)->where('queue_date', $date)
                ->where('status', OnlineRegistration::STATUS_REGISTERED)->where('expires_at', '>=', now())->where('id', '!=', $reg->id)->exists();
            if ($other) {
                throw new QueueException('ALREADY_REGISTERED', 'Nomor WhatsApp ini masih punya QR pendaftaran yang aktif untuk layanan ini.');
            }
            $hasTicket = Ticket::where('phone', $normalized)->where('service_id', $reg->service_id)->where('queue_date', $date)
                ->whereIn('status', Ticket::ACTIVE_STATUSES)->exists();
            if ($hasTicket) {
                throw new QueueException('ALREADY_ACTIVE', 'Nomor WhatsApp ini masih punya antrean aktif di layanan ini.');
            }

            $reg->update(['phone' => $normalized, 'wa_code' => $this->newWaCode($date), 'phone_changes' => (int) $reg->phone_changes + 1]);

            return $reg;
        });
    }

    /** Kode pendek unik pada hari itu untuk permintaan QR lewat WhatsApp. */
    protected function newWaCode($date)
    {
        $chars = OnlineRegistration::WA_CODE_CHARS;
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }
        } while (OnlineRegistration::where('queue_date', $date)->where('wa_code', $code)->exists());

        return $code;
    }

    /**
     * Tukar QR menjadi nomor antrean. Dipanggil kiosk setelah pemindaian.
     * Baris pendaftaran dikunci, jadi dua kiosk yang memindai QR yang sama tidak menghasilkan dua nomor.
     */
    public function claim($payload)
    {
        $token = OnlineRegistration::tokenFromPayload($payload);
        if ($token === null) {
            throw new QueueException('QR_UNKNOWN', 'QR tidak dikenali. Gunakan QR dari pendaftaran online MPP Parepare.');
        }

        return DB::transaction(function () use ($token) {
            $reg = OnlineRegistration::where('token', $token)->lockForUpdate()->first();
            if (!$reg) {
                throw new QueueException('QR_UNKNOWN', 'QR tidak dikenali. Gunakan QR dari pendaftaran online MPP Parepare.');
            }
            if ($reg->status === OnlineRegistration::STATUS_CLAIMED) {
                $number = $reg->ticket ? $reg->ticket->ticket_number : '';
                $e = new QueueException('QR_USED', 'QR ini sudah dipakai' . ($number ? ' untuk nomor ' . $number : '') . '. Buka tiket digital di HP Anda.');
                $e->registration = $reg;
                throw $e;
            }
            if ($reg->queue_date->format('Y-m-d') !== now()->toDateString() || $reg->expires_at->lt(now())) {
                throw new QueueException('QR_EXPIRED', 'QR sudah kedaluwarsa. Daftar ulang lewat web, atau ambil nomor biasa di kiosk.');
            }

            $ticket = (new TicketIssuer())->issue($reg->service, Ticket::SOURCE_ONLINE, [
                'name' => $reg->customer_name,
                'phone' => $reg->phone,
                'ip' => $reg->created_ip,
            ]);

            $reg->update(['status' => OnlineRegistration::STATUS_CLAIMED, 'ticket_id' => $ticket->id, 'claimed_at' => now()]);

            return $ticket;
        });
    }
}
