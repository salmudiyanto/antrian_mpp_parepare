<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris per layanan per hari, kunci gabungan (service_id, queue_date).
 * Eloquent tidak mendukung primary key gabungan, jadi baca/ubah lewat query
 * eksplisit di dalam transaksi (SELECT ... FOR UPDATE), bukan save()/find().
 */
class ServiceDayState extends Model
{
    protected $table = 'service_day_state';

    protected $primaryKey = null;

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = [
        'last_seq' => 'integer',
        'consecutive_priority' => 'integer',
        'issuing_closed' => 'boolean',
        'closed_at' => 'datetime',
    ];

    public function service()
    {
        return $this->belongsTo(Service::class);
    }
}
