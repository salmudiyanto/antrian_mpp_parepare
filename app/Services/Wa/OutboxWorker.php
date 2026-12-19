<?php

namespace App\Services\Wa;

use App\Models\WaOutbox;
use Illuminate\Support\Facades\DB;

/**
 * Mengirim pesan dari wa_outbox. Kegagalan di sini tidak pernah menyentuh antrean.
 * Klaim bersifat atomik (UPDATE ... WHERE status='PENDING'), jadi dua worker yang berjalan
 * bersamaan tidak mengirim pesan yang sama dua kali.
 */
class OutboxWorker
{
    protected $gateway;
    protected $throttleMs;

    public function __construct(WhatsAppGateway $gateway, $throttleMs = 0)
    {
        $this->gateway = $gateway;
        $this->throttleMs = (int) $throttleMs;
    }

    /** @return array ['sent' => n, 'failed' => n, 'retry' => n, 'expired' => n] */
    public function runBatch($limit = 10)
    {
        $stats = ['sent' => 0, 'failed' => 0, 'retry' => 0, 'expired' => 0];
        $now = now();

        // Pesan yang tertinggal PROCESSING (worker mati) dikembalikan ke antrean.
        DB::table('wa_outbox')->where('status', WaOutbox::STATUS_PROCESSING)
            ->where('locked_at', '<', $now->copy()->subMinutes(5)->toDateTimeString())
            ->update(['status' => WaOutbox::STATUS_PENDING, 'locked_at' => null]);

        $ids = DB::table('wa_outbox')->where('status', WaOutbox::STATUS_PENDING)
            ->where('next_attempt_at', '<=', $now->toDateTimeString())
            ->orderBy('id')->limit($limit)->pluck('id');

        foreach ($ids as $id) {
            $claimed = DB::table('wa_outbox')->where('id', $id)->where('status', WaOutbox::STATUS_PENDING)
                ->update(['status' => WaOutbox::STATUS_PROCESSING, 'locked_at' => now()->toDateTimeString()]);
            if ($claimed !== 1) {
                continue;
            }

            $row = WaOutbox::find($id);
            if ($this->isStale($row)) {
                $this->finish($row, WaOutbox::STATUS_FAILED, 'Kedaluwarsa: pesan sudah tidak relevan untuk dikirim.');
                $stats['expired']++;
                continue;
            }

            try {
                $note = null;
                $messageId = $this->deliver($row, $note);
                $row->update([
                    'status' => WaOutbox::STATUS_SENT, 'sent_at' => now(), 'locked_at' => null,
                    'gateway_message_id' => $messageId, 'last_error' => $note,
                ]);
                $stats['sent']++;
            } catch (GatewayException $e) {
                $stats[$this->fail($row, $e)]++;
            } catch (\Exception $e) {
                // Apa pun yang tak terduga tetap tidak boleh menjatuhkan worker.
                $stats[$this->fail($row, new GatewayException('Galat tak terduga: ' . $e->getMessage(), true))]++;
            }

            if ($this->throttleMs > 0) {
                usleep($this->throttleMs * 1000);
            }
        }

        return $stats;
    }

    /**
     * Pesan bergambar dikirim sebagai gambar bila gateway mendukung. Bila gambar gagal, dikirim sebagai teks
     * (isi pesan sudah memuat tautan), dan alasan kegagalan gambar dicatat di $note.
     */
    protected function deliver(WaOutbox $row, &$note)
    {
        if ($row->media_url && $this->gateway instanceof SendsMedia) {
            try {
                return $this->gateway->sendMedia($row->phone, $row->body, $row->media_url);
            } catch (GatewayException $e) {
                $note = mb_substr('Gambar gagal, dikirim sebagai teks: ' . $e->getMessage(), 0, 500);
            }
        }

        return $this->gateway->send($row->phone, $row->body);
    }

    protected function isStale(WaOutbox $row)
    {
        $ttl = config('wa.expire_minutes.' . $row->message_type, 60);
        $due = $row->next_attempt_at ?: $row->created_at;

        return $due->copy()->addMinutes($ttl)->lt(now());
    }

    /** @return string kunci statistik: retry|failed */
    protected function fail(WaOutbox $row, GatewayException $e)
    {
        $attempt = (int) $row->retry_count + 1;
        $backoff = config('wa.backoff_seconds');
        $max = (int) config('wa.max_attempts', 3);

        if ($e->retryable && $attempt < $max) {
            $delay = $backoff[min($attempt - 1, count($backoff) - 1)];
            $row->update([
                'status' => WaOutbox::STATUS_PENDING, 'retry_count' => $attempt, 'locked_at' => null,
                'next_attempt_at' => now()->addSeconds($delay), 'last_error' => mb_substr($e->getMessage(), 0, 500),
            ]);

            return 'retry';
        }

        $row->retry_count = $attempt;
        $this->finish($row, WaOutbox::STATUS_FAILED, $e->getMessage());

        return 'failed';
    }

    protected function finish(WaOutbox $row, $status, $error)
    {
        $row->update(['status' => $status, 'locked_at' => null, 'last_error' => mb_substr($error, 0, 500)]);
    }
}
