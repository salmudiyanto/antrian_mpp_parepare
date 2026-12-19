<?php

namespace App\Http\Controllers;

use App\Services\Wa\Gateways;
use App\Services\Wa\InboundHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Menerima pesan WhatsApp masuk yang diteruskan bot (server ke server).
 * Selalu menjawab cepat dan hanya memasukkan balasan ke wa_outbox; pengiriman oleh worker.
 */
class WaWebhookController extends Controller
{
    public function receive(Request $request, InboundHandler $handler)
    {
        $secret = (string) config('wa.webhook_secret');
        if ($secret === '') {
            return response()->json(['status' => false, 'alasan' => 'belum dikonfigurasi'], 503);
        }
        $given = (string) ($request->header('X-Webhook-Secret') ?: $request->query('key', ''));
        if (!hash_equals($secret, $given)) {
            Log::warning('Webhook WA ditolak: rahasia salah', ['ip' => $request->ip()]);

            return response()->json(['status' => false, 'alasan' => 'ditolak'], 403);
        }

        $field = function ($name) use ($request) {
            $v = $request->input($name);

            return is_scalar($v) ? trim((string) $v) : '';
        };
        $sender = $field('sender');
        $message = $field('message');
        $messageId = $field('inboxid');
        $messageId = ($messageId === '' || $messageId === '0') ? null : $messageId;

        // Sama dengan saringan bot: pesan kosong, grup, dan nomor bot sendiri diabaikan.
        if ($message === '' || $sender === '' || $request->filled('member') || strpos($sender, '@g.us') !== false
            || ($field('device') !== '' && $sender === $field('device'))) {
            return response()->json(['status' => true, 'aksi' => 'diabaikan']);
        }
        if (Gateways::activeName() === 'null') {
            return response()->json(['status' => true, 'aksi' => 'nonaktif']);
        }

        $result = $handler->handle($sender, $message, $messageId);

        return response()->json(['status' => true, 'aksi' => $result])->header('Cache-Control', 'no-store');
    }
}
