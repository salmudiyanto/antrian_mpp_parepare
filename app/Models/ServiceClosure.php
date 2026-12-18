<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceClosure extends Model
{
    protected $fillable = [
        'service_id',
        'closure_date',
        'reason',
        'created_by',
    ];

    protected $casts = [
        'closure_date' => 'date:Y-m-d',
    ];

    /** service_id NULL = berlaku untuk semua layanan. */
    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
