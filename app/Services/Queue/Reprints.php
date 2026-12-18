<?php

namespace App\Services\Queue;

use App\Models\Service;
use App\Models\Ticket;
use App\Models\TicketEvent;
use Illuminate\Support\Facades\DB;

/**
 * Cetak ulang struk di kiosk (printer mati, kertas habis, struk hilang). Tidak menerbitkan nomor baru dan
 * tidak menyentuh urutan antrean; hanya mencatat salinan ke-n. Dibatasi per tiket agar tidak disalahgunakan.
 * Kiosk tidak menampilkan data pribadi, hanya nomor dan layanan.
 */
class Reprints
{
    /** @return Ticket tiket hari ini milik layanan dan nomor urut (angka di belakang kode layanan) */
    public function find(Service $service, $number)
    {
        $seq = (int) preg_replace('/\D/', '', (string) $number);
        $ticket = $seq > 0
            ? Ticket::where('service_id', $service->id)->where('queue_date', now()->toDateString())->where('seq', $seq)->first()
            : null;
        if (!$ticket) {
            throw new QueueException('TICKET_NOT_FOUND', 'Nomor tidak ditemukan di layanan ini hari ini. Periksa layanan dan nomornya.');
        }

        return $ticket;
    }

    /** @return int nomor salinan (1, 2, ...) */
    public function reprint(Ticket $ticket)
    {
        return DB::transaction(function () use ($ticket) {
            $locked = Ticket::where('id', $ticket->id)->lockForUpdate()->firstOrFail();

            if ($locked->queue_date->format('Y-m-d') !== now()->toDateString()
                || !in_array($locked->status, [Ticket::STATUS_WAITING, Ticket::STATUS_CALLED], true)) {
                throw new QueueException('NOT_REPRINTABLE', 'Nomor ' . $locked->ticket_number . ' sudah tidak aktif, struk tidak dapat dicetak ulang.');
            }
            $max = (int) config('printer.max_reprints', 3);
            if ((int) $locked->reprint_count >= $max) {
                throw new QueueException('REPRINT_LIMIT', 'Struk nomor ' . $locked->ticket_number . ' sudah dicetak ulang ' . $max . ' kali. Mohon hubungi petugas.');
            }

            $copy = (int) $locked->reprint_count + 1;
            $locked->update(['reprint_count' => $copy, 'last_reprint_at' => now()]);
            TicketEvent::create([
                'ticket_id' => $locked->id,
                'event_type' => TicketEvent::REPRINTED,
                'note' => 'Cetak ulang di kiosk, salinan ke-' . $copy,
                'created_at' => now(),
            ]);
            $ticket->reprint_count = $copy;
            $ticket->last_reprint_at = $locked->last_reprint_at;

            return $copy;
        });
    }
}
