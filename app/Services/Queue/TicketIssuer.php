<?php

namespace App\Services\Queue;

use App\Models\Service;
use App\Models\Ticket;
use App\Models\TicketEvent;
use Illuminate\Support\Str;

class TicketIssuer
{
    /**
     * Terbitkan tiket.
     *
     * $data: name, phone, priority_category (hanya kiosk), ip.
     * Online: nama dan nomor WA wajib. Kiosk: tanpa nama dan tanpa WA (petugas mengisi nama saat melayani).
     * Semua validasi aturan dilakukan DI DALAM transaksi yang mengunci baris state layanan,
     * jadi tidak bisa ditembus oleh permintaan paralel.
     */
    public function issue(Service $service, $source, array $data = [])
    {
        $name = null;
        $phone = null;
        $category = isset($data['priority_category']) ? $data['priority_category'] : null;

        if (!in_array($source, [Ticket::SOURCE_ONLINE, Ticket::SOURCE_KIOSK], true)) {
            throw new QueueException('BAD_SOURCE', 'Sumber tiket tidak dikenal.');
        }

        if ($category !== null) {
            if ($source !== Ticket::SOURCE_KIOSK) {
                throw new QueueException('PRIORITY_ONLY_KIOSK', 'Nomor prioritas hanya tersedia di kiosk bersama petugas.');
            }
            if (!in_array($category, Ticket::PRIORITY_CATEGORIES, true)) {
                throw new QueueException('BAD_PRIORITY', 'Jenis prioritas tidak dikenal.');
            }
        }

        if ($source === Ticket::SOURCE_ONLINE) {
            $name = isset($data['name']) ? trim(preg_replace('/\s+/', ' ', $data['name'])) : '';
            if ($name === '') {
                throw new QueueException('NAME_REQUIRED', 'Nama lengkap wajib diisi.');
            }
            if (mb_strlen($name) > 100) {
                throw new QueueException('NAME_TOO_LONG', 'Nama terlalu panjang (maksimal 100 karakter).');
            }

            $phone = PhoneNumber::normalize(isset($data['phone']) ? $data['phone'] : '');
            if ($phone === null) {
                throw new QueueException('PHONE_INVALID', 'Nomor WhatsApp tidak valid. Contoh: 08xxxxxxxxxx.');
            }
        }

        $now = now();
        $date = $now->toDateString();
        $ip = isset($data['ip']) ? $data['ip'] : null;

        return DayState::withLock($service->id, $date, function ($state) use ($service, $source, $name, $phone, $category, $now, $date, $ip) {
            Availability::assertCanIssue($service, $now, $state);

            if ($phone !== null) {
                $hasActive = Ticket::where('phone', $phone)
                    ->where('service_id', $service->id)
                    ->where('queue_date', $date)
                    ->whereIn('status', Ticket::ACTIVE_STATUSES)
                    ->exists();

                if ($hasActive) {
                    throw new QueueException('ALREADY_ACTIVE', 'Nomor WhatsApp ini masih punya antrean aktif di layanan ini.');
                }
            }

            $seq = (int) $state->last_seq + 1;
            DayState::update($service->id, $date, ['last_seq' => $seq]);

            $ticket = Ticket::create([
                'service_id' => $service->id,
                'queue_date' => $date,
                'seq' => $seq,
                'ticket_number' => $service->code . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
                'public_token' => Str::random(32),
                'source' => $source,
                'customer_name' => $name,
                'phone' => $phone,
                'priority_category' => $category,
                'is_priority' => $category !== null,
                'queue_rank' => $seq * 1000,
                'status' => Ticket::STATUS_WAITING,
                'issued_at' => $now,
                'created_ip' => $ip,
            ]);

            TicketEvent::create([
                'ticket_id' => $ticket->id,
                'event_type' => TicketEvent::ISSUED,
                'created_at' => $now,
            ]);

            WaMessages::ticketIssued($ticket, $service->name, QueuePosition::ahead($ticket));

            return $ticket;
        });
    }
}
