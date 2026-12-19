<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WaInbox;
use App\Models\WaOutbox;
use App\Services\Wa\Gateways;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WaLogController extends Controller
{
    public function index(Request $request)
    {
        if ($request->input('tab') === 'masuk') {
            return $this->masuk();
        }

        $status = $request->input('status');
        $q = WaOutbox::with('ticket')->orderByDesc('id');
        if (in_array($status, ['PENDING', 'PROCESSING', 'SENT', 'FAILED'], true)) {
            $q->where('status', $status);
        } else {
            $status = null;
        }

        $since = now()->startOfDay()->toDateTimeString();
        $counts = DB::table('wa_outbox')->where('created_at', '>=', $since)
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.walog', [
            'rows' => $q->limit(100)->get(),
            'counts' => $counts,
            'status' => $status,
            'gateway' => Gateways::activeName(),
        ]);
    }

    /** Pesan masuk (permintaan QR lewat WhatsApp). Hanya baca. */
    protected function masuk()
    {
        $since = now()->startOfDay()->toDateTimeString();
        $counts = DB::table('wa_inbox')->where('created_at', '>=', $since)
            ->selectRaw('result, COUNT(*) as n')->groupBy('result')->pluck('n', 'result');

        return view('admin.wainbox', [
            'rows' => WaInbox::with('registration')->orderByDesc('id')->limit(100)->get(),
            'counts' => $counts,
            'gateway' => Gateways::activeName(),
        ]);
    }

    public function kirimUlang(WaOutbox $message)
    {
        if ($message->status !== WaOutbox::STATUS_FAILED) {
            return back()->with('galat', 'Hanya pesan yang gagal yang bisa dikirim ulang.');
        }

        $message->update([
            'status' => WaOutbox::STATUS_PENDING, 'retry_count' => 0, 'locked_at' => null,
            'next_attempt_at' => now(), 'last_error' => null,
        ]);

        return back()->with('info', 'Pesan dijadwalkan kirim ulang. Worker akan mengirimnya dalam beberapa detik.');
    }
}
