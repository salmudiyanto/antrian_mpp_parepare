<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Counter extends Model
{
    protected $fillable = [
        'service_id',
        'number',
        'name',
        'is_active',
    ];

    protected $casts = [
        'number' => 'integer',
        'is_active' => 'boolean',
    ];

    /** "Loket N · Meja M" (sama dengan layar TV); hanya "Meja M" bila layanannya tidak aktif. */
    public function getLabelAttribute()
    {
        $loket = Service::loketNumbers();

        return (isset($loket[$this->service_id]) ? 'Loket ' . $loket[$this->service_id] . ' · ' : '') . 'Meja ' . $this->number;
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function sessions()
    {
        return $this->hasMany(CounterSession::class);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }
}
