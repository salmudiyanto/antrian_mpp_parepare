<?php

namespace App\Support;

use App\Models\Ticket;

/**
 * Isi struk kiosk: SATU sumber untuk jalur Chrome (HTML/CSS) dan jalur ESC/POS.
 * Tampilan berbeda (CSS vs perintah printer), teks dan urutan baris sama.
 *
 * @return array daftar ['type' => title|line|strong|number|rule, 'text' => string]
 */
class Receipt
{
    /**
     * Urutan mengikuti design/06-struk-80mm.png.
     * Jenis baris: title, sub, label, number, service, chip (prioritas, hitam terbalik), bold, line, rule.
     *
     * @param int $copy 0 = struk pertama; >0 = cetak ulang (diberi tanda agar tidak dikira tiket kedua)
     */
    public static function lines(Ticket $ticket, $ahead, $copy = 0)
    {
        $lines = [
            ['type' => 'title', 'text' => 'MPP Kota Parepare'],
            ['type' => 'sub', 'text' => 'Mal Pelayanan Publik'],
            ['type' => 'rule', 'text' => ''],
            ['type' => 'label', 'text' => 'Nomor antrian'],
            ['type' => 'number', 'text' => $ticket->ticket_number],
            ['type' => 'service', 'text' => $ticket->service->name],
        ];
        if ($ticket->is_priority) {
            $lines[] = ['type' => 'chip', 'text' => 'Prioritas · ' . ucfirst(strtolower(str_replace('_', ' ', $ticket->priority_category)))];
        }
        $lines[] = ['type' => 'bold', 'text' => 'Di depan Anda: ' . (int) $ahead . ' orang'];
        $lines[] = ['type' => 'line', 'text' => $ticket->issued_at->copy()->locale('id')->translatedFormat('l, j M Y') . ' · ' . $ticket->issued_at->format('H.i')];
        if ($ticket->source === 'online') {
            $lines[] = ['type' => 'line', 'text' => 'Pendaftaran online'];
        }
        if ((int) $copy > 0) {
            $lines[] = ['type' => 'bold', 'text' => 'CETAK ULANG (salinan, bukan nomor baru)'];
        }
        $lines[] = ['type' => 'rule', 'text' => ''];
        $lines[] = ['type' => 'line', 'text' => 'Pantau nomor Anda di layar TV ruang tunggu. Simpan struk ini sampai selesai dilayani.'];

        return $lines;
    }}
