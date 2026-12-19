<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OnlineRegistration extends Model
{
    const STATUS_REGISTERED = 'REGISTERED';
    const STATUS_CLAIMED = 'CLAIMED';

    /** Awalan isi QR; huruf besar agar QR memakai mode alfanumerik (lebih kecil, lebih mudah dipindai). */
    const QR_PREFIX = 'MPP';

    protected $guarded = [];

    protected $casts = [
        'queue_date' => 'date:Y-m-d',
        'expires_at' => 'datetime',
        'claimed_at' => 'datetime',
    ];

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    /** Huruf kode pendek WhatsApp: tanpa 0/O/1/I agar tidak salah ketik. */
    const WA_CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** Isi QR yang dipindai di kiosk. */
    public function qrPayload()
    {
        return self::QR_PREFIX . strtoupper($this->token);
    }

    public function isExpired()
    {
        return $this->status === self::STATUS_REGISTERED && $this->expires_at->lt(now());
    }

    /** Ambil token dari isi QR; null bila bentuknya salah. Tidak peka huruf besar-kecil (Caps Lock pada pemindai). */
    public static function tokenFromPayload($payload)
    {
        $payload = strtolower(trim((string) $payload));

        return preg_match('/^' . strtolower(self::QR_PREFIX) . '([a-z0-9]{32})$/', $payload, $m) ? $m[1] : null;
    }
}
