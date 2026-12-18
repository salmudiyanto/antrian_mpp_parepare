<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrintJob extends Model
{
    const STATUS_PENDING = 'PENDING';
    const STATUS_PRINTING = 'PRINTING';
    const STATUS_DONE = 'DONE';
    const STATUS_FAILED = 'FAILED';

    protected $guarded = [];

    protected $casts = [
        'attempts' => 'integer',
        'available_at' => 'datetime',
        'claimed_at' => 'datetime',
        'printed_at' => 'datetime',
    ];

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    /** Satu salinan satu pekerjaan: dipanggil dua kali dengan salinan yang sama tetap satu baris. */
    public static function enqueue(Ticket $ticket, $copy = 0)
    {
        return static::firstOrCreate(['ticket_id' => $ticket->id, 'copy' => (int) $copy], [
            'status' => self::STATUS_PENDING,
            'attempts' => 0,
            'available_at' => now(),
        ]);
    }
}
