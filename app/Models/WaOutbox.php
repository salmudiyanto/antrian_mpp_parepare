<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WaOutbox extends Model
{
    const STATUS_PENDING = 'PENDING';
    const STATUS_PROCESSING = 'PROCESSING';
    const STATUS_SENT = 'SENT';
    const STATUS_FAILED = 'FAILED';

    const TYPE_TICKET_ISSUED = 'TICKET_ISSUED';
    const TYPE_NEAR_TURN = 'NEAR_TURN';
    const TYPE_CALLED = 'CALLED';
    /** QR dikirim ke pemohon. */
    const TYPE_QR_REQUEST = 'QR_REQUEST';
    /** Penjelasan singkat untuk permintaan QR yang tidak bisa dipenuhi (kode salah, kedaluwarsa, dsb.). */
    const TYPE_QR_INFO = 'QR_INFO';

    protected $table = 'wa_outbox';

    protected $guarded = [];

    protected $casts = [
        'retry_count' => 'integer',
        'next_attempt_at' => 'datetime',
        'locked_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }
}
