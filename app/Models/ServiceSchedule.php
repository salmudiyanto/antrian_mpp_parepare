<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceSchedule extends Model
{
    protected $fillable = [
        'service_id',
        'weekday',
        'open_time',
        'close_time',
        'break_start',
        'break_end',
    ];

    protected $casts = [
        'weekday' => 'integer',
    ];

    public function service()
    {
        return $this->belongsTo(Service::class);
    }
}
