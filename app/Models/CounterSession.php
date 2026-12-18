<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CounterSession extends Model
{
    protected $guarded = [];

    protected $casts = [
        'queue_date' => 'date:Y-m-d',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function counter()
    {
        return $this->belongsTo(Counter::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive($query)
    {
        return $query->whereNull('ended_at');
    }
}
