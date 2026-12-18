<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicketEvent extends Model
{
    const ISSUED = 'ISSUED';
    const CALLED = 'CALLED';
    const RECALLED = 'RECALLED';
    const SERVING = 'SERVING';
    const DONE = 'DONE';
    const SKIPPED = 'SKIPPED';
    const REACTIVATED = 'REACTIVATED';
    const DEMOTED = 'DEMOTED';
    const CANCELLED = 'CANCELLED';
    const REPRINTED = 'REPRINTED';

    /** Tabel hanya punya created_at (diisi aplikasi). */
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function counter()
    {
        return $this->belongsTo(Counter::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
