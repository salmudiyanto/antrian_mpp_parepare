<?php

namespace App\Services\Queue;

use App\Models\Ticket;

class QueuePosition
{
    /**
     * Jumlah tiket WAITING yang akan dipanggil sebelum tiket ini (perkiraan urutan panggil).
     * Tiket prioritas hanya didahului prioritas lain; tiket reguler didahului semua prioritas
     * dan reguler berperingkat lebih kecil. Penjaga rasio prioritas tidak dihitung (perkiraan).
     */
    public static function ahead(Ticket $ticket)
    {
        $q = Ticket::where('service_id', $ticket->service_id)
            ->where('queue_date', $ticket->queue_date instanceof \DateTimeInterface
                ? $ticket->queue_date->format('Y-m-d')
                : $ticket->queue_date)
            ->where('status', Ticket::STATUS_WAITING)
            ->where('id', '<>', $ticket->id);

        if ($ticket->is_priority) {
            $q->where('is_priority', true)->where('queue_rank', '<', $ticket->queue_rank);
        } else {
            $rank = $ticket->queue_rank;
            $q->where(function ($w) use ($rank) {
                $w->where('is_priority', true)
                    ->orWhere(function ($r) use ($rank) {
                        $r->where('is_priority', false)->where('queue_rank', '<', $rank);
                    });
            });
        }

        return $q->count();
    }
}
