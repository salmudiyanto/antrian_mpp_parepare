<?php

namespace App\Services\Wa;

use App\Models\OnlineRegistration;
use App\Models\WaInbox;
use App\Models\WaOutbox;
use App\Services\Queue\PhoneNumber;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Memproses pesan WhatsApp masuk "QR <kode>" dan menaruh balasan di wa_outbox.
 * Tidak pernah mengirim langsung (worker yang mengirim) dan tidak pernah membalas pesan di luar format itu.
 * Balasan hanya untuk pemegang nomor yang terdaftar; kode + nomor pengirim harus cocok.
 */
class InboundHandler
{
    const PATTERN = '/^\s*QR\s+([A-Za-z0-9]{6})\s*$/i';

    /**
     * @param string      $sender    nomor pengirim dari gateway
     * @param string      $message   isi pesan
     * @param string|null $messageId id pesan masuk dari gateway (untuk idempotensi)
     * @return string hasil: DUPLICATE | INVALID_SENDER | NO_CODE | RATE | UNKNOWN_CODE | PHONE_MISMATCH | EXPIRED | CLAIMED | LIMIT | MATCHED
     */
    public function handle($sender, $message, $messageId = null)
    {
        $phone = PhoneNumber::normalize($sender);
        if ($phone === null) {
            return 'INVALID_SENDER';
        }

        $row = new WaInbox([
            'gateway_message_id' => $messageId !== null && $messageId !== '' ? mb_substr($phone . ':' . $messageId, 0, 100) : null,
            'phone' => $phone,
            'body' => mb_substr((string) $message, 0, 500),
            'result' => 'NO_CODE',
        ]);

        $recent = WaInbox::where('phone', $phone)->where('created_at', '>=', now()->subMinute())->count();

        try {
            $row->save();
        } catch (QueryException $e) {
            // Kunci unik gateway_message_id: pesan yang sama sudah pernah diproses.
            return 'DUPLICATE';
        }

        if (!preg_match(self::PATTERN, (string) $message, $m)) {
            return 'NO_CODE';
        }
        if ($recent >= (int) config('wa.inbound_per_minute', 5)) {
            return $this->finish($row, 'RATE');
        }

        $code = strtoupper($m[1]);
        $reg = OnlineRegistration::with('ticket')->where('queue_date', now()->toDateString())->where('wa_code', $code)->first();

        // Kode salah dan nomor tidak cocok dijawab sama persis, agar kode orang lain tidak bisa dites.
        if (!$reg || $reg->phone !== $phone) {
            $result = $reg ? 'PHONE_MISMATCH' : 'UNKNOWN_CODE';
            $row->registration_id = null;

            return $this->reply($row, $phone, $result, 'Kode tidak ditemukan atau tidak cocok dengan nomor WhatsApp ini. '
                . 'Periksa kode di halaman QR pendaftaran. Bila nomor yang terdaftar salah, ubah nomornya di halaman itu lalu kirim ulang kodenya.');
        }

        $row->registration_id = $reg->id;

        if ($reg->status === OnlineRegistration::STATUS_CLAIMED) {
            $link = $reg->ticket ? ' Buka tiket digital: ' . Links::url('/tiket/' . $reg->ticket->public_token) : '';

            return $this->reply($row, $phone, 'CLAIMED', 'QR ini sudah dipakai untuk mengambil nomor antrean.' . $link);
        }
        if ($reg->isExpired()) {
            return $this->reply($row, $phone, 'EXPIRED', 'QR sudah kedaluwarsa. Daftar ulang lewat ' . Links::url('/') . ' atau ambil nomor langsung di kiosk MPP.');
        }

        if (!$this->sendQr($reg)) {
            $max = (int) config('wa.qr_max_replies', 3);

            return $this->reply($row, $phone, 'LIMIT', "QR sudah dikirim {$max} kali untuk pendaftaran ini. Buka halaman QR: " . Links::url('/daftar/' . $reg->token));
        }

        return $this->finish($row, 'MATCHED', true);
    }

    /**
     * Menaruh QR di antrean kirim ke nomor pendaftaran. false bila jatah balasan habis.
     * Jatah dihitung atomik: dua permintaan serentak tidak bisa melewati batas.
     */
    public function sendQr(OnlineRegistration $reg)
    {
        $max = (int) config('wa.qr_max_replies', 3);
        $taken = DB::table('online_registrations')->where('id', $reg->id)->where('wa_replies', '<', $max)->increment('wa_replies');
        if ($taken !== 1) {
            return false;
        }

        $this->queue($reg->phone, $reg->id, $this->qrText($reg), WaOutbox::TYPE_QR_REQUEST, Links::url('/daftar/' . $reg->token . '/qr.png'));

        return true;
    }

    protected function qrText(OnlineRegistration $reg)
    {
        $reg->loadMissing('service');
        $until = $reg->expires_at->format('H.i');

        return "QR pendaftaran antrean MPP Kota Parepare atas nama {$reg->customer_name} ({$reg->service->name}). "
            . "Tunjukkan QR ke pemindai di kiosk. Berlaku hari ini sampai pukul {$until}. Halaman QR: " . Links::url('/daftar/' . $reg->token);
    }

    /** Balasan penjelasan; paling banyak satu per pengirim per menit supaya tidak bisa dipakai membanjiri. */
    protected function reply(WaInbox $row, $phone, $result, $text)
    {
        $already = WaInbox::where('phone', $phone)->where('replied', true)->where('created_at', '>=', now()->subMinute())->exists();
        if ($already) {
            return $this->finish($row, $result);
        }

        $this->queue($phone, $row->registration_id, $text);

        return $this->finish($row, $result, true);
    }

    protected function queue($phone, $registrationId, $body, $type = WaOutbox::TYPE_QR_INFO, $mediaUrl = null)
    {
        $now = now()->toDateTimeString();
        DB::table('wa_outbox')->insert([
            'ticket_id' => null,
            'registration_id' => $registrationId,
            'phone' => $phone,
            'message_type' => $type,
            'body' => $body,
            'media_url' => $mediaUrl,
            'status' => WaOutbox::STATUS_PENDING,
            'retry_count' => 0,
            'next_attempt_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    protected function finish(WaInbox $row, $result, $replied = false)
    {
        $row->result = $result;
        $row->replied = $replied;
        $row->save();

        return $result;
    }
}
