<?php

namespace App\Services\Queue;

use Illuminate\Support\Facades\DB;

/**
 * Baris service_day_state: satu per layanan per hari. Baris inilah yang dikunci
 * (SELECT ... FOR UPDATE) oleh setiap operasi yang mengubah antrean sebuah layanan,
 * jadi penomoran, pemanggilan, lewati, sisip, dan turunkan prioritas saling berurutan.
 * Tanpa SKIP LOCKED (MariaDB 10.1): operasi kedua menunggu, lalu mendapat giliran berikutnya.
 */
class DayState
{
    /** Pastikan baris ada (INSERT IGNORE aman dijalankan paralel). */
    public static function ensure($serviceId, $date)
    {
        $now = now()->toDateTimeString();

        DB::insert(
            'INSERT IGNORE INTO service_day_state '
            . '(service_id, queue_date, last_seq, consecutive_priority, issuing_closed, created_at, updated_at) '
            . 'VALUES (?, ?, 0, 0, 0, ?, ?)',
            [$serviceId, $date, $now, $now]
        );
    }

    /** Harus dipanggil di dalam transaksi. Mengembalikan baris yang terkunci. */
    public static function lock($serviceId, $date)
    {
        return DB::table('service_day_state')
            ->where('service_id', $serviceId)
            ->where('queue_date', $date)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Jalankan $callback($state) di dalam transaksi dengan baris state terkunci.
     * Percobaan ulang otomatis bila terjadi deadlock (jarang, tapi dimungkinkan InnoDB).
     */
    public static function withLock($serviceId, $date, callable $callback)
    {
        static::ensure($serviceId, $date);

        return DB::transaction(function () use ($serviceId, $date, $callback) {
            $state = static::lock($serviceId, $date);

            return $callback($state);
        }, 3);
    }

    public static function update($serviceId, $date, array $values)
    {
        $values['updated_at'] = now()->toDateTimeString();

        DB::table('service_day_state')
            ->where('service_id', $serviceId)
            ->where('queue_date', $date)
            ->update($values);
    }
}
