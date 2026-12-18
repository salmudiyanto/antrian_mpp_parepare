<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tutup Loket per hari, kunci gabungan (counter_id, queue_date).
 * Tidak ada baris = loket terbuka. Ubah lewat query eksplisit, bukan save()/find().
 */
class CounterDayState extends Model
{
    protected $table = 'counter_day_state';

    protected $primaryKey = null;

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = [
        'is_closed' => 'boolean',
        'closed_at' => 'datetime',
    ];

    public function counter()
    {
        return $this->belongsTo(Counter::class);
    }
}
