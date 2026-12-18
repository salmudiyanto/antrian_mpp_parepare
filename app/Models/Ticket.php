<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    const STATUS_WAITING = 'WAITING';
    const STATUS_CALLED = 'CALLED';
    const STATUS_SERVING = 'SERVING';
    const STATUS_DONE = 'DONE';
    const STATUS_SKIPPED = 'SKIPPED';
    const STATUS_CANCELLED = 'CANCELLED';

    /** Status yang dihitung sebagai "tiket aktif" (aturan 1 WA = 1 tiket aktif per layanan). */
    const ACTIVE_STATUSES = [self::STATUS_WAITING, self::STATUS_CALLED, self::STATUS_SERVING];

    const SOURCE_ONLINE = 'online';
    const SOURCE_KIOSK = 'kiosk';

    const PRIORITY_LANSIA = 'LANSIA';
    const PRIORITY_DISABILITAS = 'DISABILITAS';
    const PRIORITY_IBU_HAMIL = 'IBU_HAMIL';
    const PRIORITY_CATEGORIES = [
        self::PRIORITY_LANSIA,
        self::PRIORITY_DISABILITAS,
        self::PRIORITY_IBU_HAMIL,
    ];

    protected $guarded = [];

    protected $hidden = ['created_ip'];

    protected $casts = [
        'queue_date' => 'date:Y-m-d',
        'seq' => 'integer',
        'queue_rank' => 'integer',
        'is_priority' => 'boolean',
        'call_count' => 'integer',
        'issued_at' => 'datetime',
        'first_called_at' => 'datetime',
        'called_at' => 'datetime',
        'serving_started_at' => 'datetime',
        'finished_at' => 'datetime',
        'skipped_at' => 'datetime',
        'demoted_at' => 'datetime',
        'last_reprint_at' => 'datetime',
        'reprint_count' => 'integer',
    ];

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function counter()
    {
        return $this->belongsTo(Counter::class);
    }

    public function caller()
    {
        return $this->belongsTo(User::class, 'called_by');
    }

    public function events()
    {
        return $this->hasMany(TicketEvent::class);
    }

    public function waMessages()
    {
        return $this->hasMany(WaOutbox::class);
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    /** Nomor WA tersamar untuk laporan pimpinan, mis. 0812****345. */
    public function maskedPhone()
    {
        $phone = (string) $this->phone;
        if (strlen($phone) < 8) {
            return $phone;
        }

        return substr($phone, 0, 4) . str_repeat('*', strlen($phone) - 7) . substr($phone, -3);
    }
}
