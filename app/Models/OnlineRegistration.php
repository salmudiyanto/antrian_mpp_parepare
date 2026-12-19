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

    /** Tombol "Kirim QR ke WhatsApp" tersedia bila gateway aktif dan nomor gateway diisi. Mengembalikan tautan wa.me atau null. */
    public function waLink()
    {
        $number = preg_replace('/\D+/', '', (string) config('wa.gateway_number'));
        if ($number === '' || \App\Services\Wa\Gateways::activeName() !== 'http' || !$this->wa_code) {
            return null;
        }

        return 'https://wa.me/' . $number . '?text=' . rawurlencode('QR ' . $this->wa_code);
    }

    /** Status pengiriman QR ke WhatsApp nomor pendaftaran saat ini: NONE | QUEUED | SENT | FAILED. */
    public function waStatus()
    {
        $out = WaOutbox::where('registration_id', $this->id)->where('message_type', WaOutbox::TYPE_QR_REQUEST)
            ->where('phone', $this->phone)->orderByDesc('id')->first();
        if (!$out) {
            return 'NONE';
        }

        return $out->status === WaOutbox::STATUS_SENT ? 'SENT' : ($out->status === WaOutbox::STATUS_FAILED ? 'FAILED' : 'QUEUED');
    }

    public function waLeft()
    {
        return max(0, (int) config('wa.qr_max_replies', 3) - (int) $this->wa_replies);
    }

    /** Kirim ulang hanya bila pemilik nomor ini sudah pernah mengirim kodenya (kita tidak memulai percakapan) dan jatah masih ada. */
    public function canResendQr()
    {
        return $this->status === self::STATUS_REGISTERED && $this->waLeft() > 0
            && WaInbox::where('registration_id', $this->id)->where('phone', $this->phone)->where('result', 'MATCHED')->exists();
    }

    public function phoneChangesLeft()
    {
        return max(0, (int) config('wa.phone_max_changes', 2) - (int) $this->phone_changes);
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
