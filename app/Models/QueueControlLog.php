<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QueueControlLog extends Model
{
    const CLOSE_ISSUING = 'CLOSE_ISSUING';
    const OPEN_ISSUING = 'OPEN_ISSUING';
    const CLOSE_COUNTER = 'CLOSE_COUNTER';
    const OPEN_COUNTER = 'OPEN_COUNTER';

    const REASON_CODES = ['ISTIRAHAT', 'KELUAR_LOKET', 'KUOTA_PENUH', 'KENDALA_SISTEM', 'LAINNYA'];

    /** Tabel hanya punya created_at (diisi aplikasi). */
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function service()
    {
        return $this->belongsTo(Service::class);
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
