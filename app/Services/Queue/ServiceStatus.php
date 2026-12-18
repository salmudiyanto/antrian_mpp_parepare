<?php

namespace App\Services\Queue;

use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Status layanan untuk pemohon (kiosk, web, TV): kode, kalimat, dan apakah nomor bisa diambil sekarang.
 * Istirahat hanya menjeda panggilan, jadi nomor tetap bisa diambil.
 */
class ServiceStatus
{
    public static function for(Service $service, Carbon $at)
    {
        $state = DB::table('service_day_state')
            ->where('service_id', $service->id)->where('queue_date', $at->toDateString())->first();

        try {
            Availability::assertCanIssue($service, $at, $state);
        } catch (QueueException $e) {
            $map = [
                'SERVICE_INACTIVE' => 'Tidak tersedia',
                'HOLIDAY' => 'Libur',
                'NO_SCHEDULE' => 'Tidak buka hari ini',
                'ISSUING_CLOSED' => 'Ditutup sementara',
            ];
            $label = isset($map[$e->reason]) ? $map[$e->reason] : $e->getMessage();
            if ($e->reason === 'NOT_OPEN_YET') {
                $label = 'Belum buka. Buka pukul ' . Availability::hm(Availability::schedule($service, $at)->open_time);
            } elseif ($e->reason === 'PAST_CLOSE') {
                $label = 'Sudah tutup';
            }

            return ['code' => $e->reason, 'label' => $label, 'can_issue' => false];
        }

        $schedule = Availability::schedule($service, $at);
        $closeAt = Availability::hm($schedule->close_time);

        if (Availability::onBreak($service, $at)) {
            return [
                'code' => 'BREAK',
                'label' => 'Istirahat sampai ' . Availability::breakEnd($service, $at) . '. Nomor tetap bisa diambil',
                'can_issue' => true,
            ];
        }

        return ['code' => 'OPEN', 'label' => 'Buka sampai ' . $closeAt, 'can_issue' => true];
    }
}
