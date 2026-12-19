<?php

namespace App\Services\Queue;

use App\Models\Counter;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

/**
 * Menaruh pesan WA ke wa_outbox (tidak pernah mengirim langsung, tidak pernah memblokir antrean).
 * UNIQUE (ticket_id, message_type) mencegah pesan ganda; insertOrIgnore membuatnya idempoten.
 */
class WaMessages
{
    public static function ticketIssued(Ticket $ticket, $serviceName, $aheadCount)
    {
        $body = "Nomor antrean Anda {$ticket->ticket_number} ({$serviceName}) di MPP Kota Parepare sudah terbit. "
            . "Di depan Anda: {$aheadCount} orang. Pantau posisi Anda: " . url('/tiket/' . $ticket->public_token);

        static::queue($ticket, 'TICKET_ISSUED', $body);
    }

    public static function nearTurn(Ticket $ticket, $remaining)
    {
        $body = "Giliran Anda hampir tiba. Nomor {$ticket->ticket_number}, tinggal {$remaining} antrean lagi. "
            . 'Mohon bersiap menuju MPP Kota Parepare.';

        static::queue($ticket, 'NEAR_TURN', $body);
    }

    public static function called(Ticket $ticket, Counter $counter)
    {
        $body = "Nomor {$ticket->ticket_number} dipanggil. Silakan menuju {$counter->label}.";

        static::queue($ticket, 'CALLED', $body);
    }

    protected static function queue(Ticket $ticket, $type, $body)
    {
        if (!$ticket->phone) {
            return;
        }

        $now = now()->toDateTimeString();

        DB::table('wa_outbox')->insertOrIgnore([
            'ticket_id' => $ticket->id,
            'phone' => $ticket->phone,
            'message_type' => $type,
            'body' => $body,
            'status' => 'PENDING',
            'retry_count' => 0,
            'next_attempt_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
