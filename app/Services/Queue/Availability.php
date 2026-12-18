<?php

namespace App\Services\Queue;

use App\Models\Service;
use App\Models\ServiceClosure;
use App\Models\ServiceSchedule;
use Carbon\Carbon;

/**
 * Aturan buka/tutup sebuah layanan pada waktu tertentu.
 * Penerbitan nomor: butuh layanan aktif, bukan libur, ada jadwal hari itu, sudah jam buka,
 * belum jam tutup (batas pengaman), dan nomor tidak ditutup petugas. Jam istirahat TIDAK menghalangi.
 * Pemanggilan: tidak boleh saat jam istirahat layanan.
 */
class Availability
{
    public static function schedule(Service $service, Carbon $at)
    {
        return ServiceSchedule::where('service_id', $service->id)
            ->where('weekday', $at->dayOfWeekIso)
            ->first();
    }

    public static function closure(Service $service, Carbon $at)
    {
        return ServiceClosure::where('closure_date', $at->toDateString())
            ->where(function ($q) use ($service) {
                $q->whereNull('service_id')->orWhere('service_id', $service->id);
            })
            ->first();
    }

    /** Lempar QueueException bila nomor tidak boleh diterbitkan sekarang. $state = baris terkunci. */
    public static function assertCanIssue(Service $service, Carbon $at, $state)
    {
        if (!$service->is_active) {
            throw new QueueException('SERVICE_INACTIVE', 'Layanan ini tidak aktif.');
        }

        $closure = static::closure($service, $at);
        if ($closure) {
            $why = $closure->reason ? ' (' . $closure->reason . ')' : '';
            throw new QueueException('HOLIDAY', 'Layanan libur hari ini' . $why . '.');
        }

        $schedule = static::schedule($service, $at);
        if (!$schedule) {
            throw new QueueException('NO_SCHEDULE', 'Layanan ini tidak buka hari ini.');
        }

        $time = $at->format('H:i:s');
        if ($time < $schedule->open_time) {
            throw new QueueException('NOT_OPEN_YET', 'Layanan belum buka. Buka pukul ' . static::hm($schedule->open_time) . '.');
        }
        if ($time >= $schedule->close_time) {
            throw new QueueException('PAST_CLOSE', 'Layanan sudah tutup (pukul ' . static::hm($schedule->close_time) . ').');
        }

        if ($state && $state->issuing_closed) {
            throw new QueueException('ISSUING_CLOSED', 'Nomor antrean ditutup oleh petugas. Silakan coba lagi nanti.');
        }
    }

    /** Sedang jam istirahat layanan (hanya menjeda panggilan)? */
    public static function onBreak(Service $service, Carbon $at)
    {
        $schedule = static::schedule($service, $at);
        if (!$schedule || !$schedule->break_start || !$schedule->break_end) {
            return false;
        }

        $time = $at->format('H:i:s');

        return $time >= $schedule->break_start && $time < $schedule->break_end;
    }

    public static function breakEnd(Service $service, Carbon $at)
    {
        $schedule = static::schedule($service, $at);

        return $schedule && $schedule->break_end ? static::hm($schedule->break_end) : null;
    }

    public static function hm($time)
    {
        return str_replace(':', '.', substr($time, 0, 5));
    }
}
