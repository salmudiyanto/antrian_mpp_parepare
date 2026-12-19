<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WaInbox extends Model
{
    protected $table = 'wa_inbox';

    protected $guarded = [];

    protected $casts = ['replied' => 'boolean'];

    public function registration()
    {
        return $this->belongsTo(OnlineRegistration::class);
    }
}
