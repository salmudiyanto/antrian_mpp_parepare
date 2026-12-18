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
