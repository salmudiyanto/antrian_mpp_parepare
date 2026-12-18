<?php

namespace App\Services\Queue;

use App\Models\Counter;
use App\Models\QueueControlLog;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Tutup/Buka Nomor (penerbitan) per layanan dan Tutup/Buka Loket, beserta log audit.
 * Petugas hanya untuk layanannya; admin boleh mana pun. Layanan yang ditutup admin hanya bisa dibuka admin.
 */
class QueueControl
{
    public function closeIssuing(User $user, Service $service, $reasonCode, $note = null)
    {
        $this->authorize($user, $service);
        $this->assertReason($reasonCode);
        $date = now()->toDateString();

        DayState::withLock($service->id, $date, function ($state) use ($user, $service, $reasonCode, $note, $date) {
            if ($state->issuing_closed) {
                throw new QueueException('ALREADY_CLOSED', 'Nomor antrean sudah ditutup.');
            }

            DayState::update($service->id, $date, [
                'issuing_closed' => true,
                'closed_by' => $user->id,
                'closed_by_role' => $user->role,
                'closed_reason' => $this->reasonText($reasonCode, $note),
                'closed_at' => now(),
            ]);

            $this->log($service->id, null, $user, QueueControlLog::CLOSE_ISSUING, $reasonCode, $note);
        });
    }

    public function openIssuing(User $user, Service $service)
    {
        $this->authorize($user, $service);
        $date = now()->toDateString();

        DayState::withLock($service->id, $date, function ($state) use ($user, $service, $date) {
            if (!$state->issuing_closed) {
                throw new QueueException('ALREADY_OPEN', 'Nomor antrean sudah dibuka.');
            }

            if ($state->closed_by_role === User::ROLE_ADMIN && !$user->isAdmin()) {
                throw new QueueException('CLOSED_BY_ADMIN', 'Nomor ditutup oleh admin. Hanya admin yang bisa membukanya.');
            }

            DayState::update($service->id, $date, [
                'issuing_closed' => false,
                'closed_by' => null,
                'closed_by_role' => null,
                'closed_reason' => null,
                'closed_at' => null,
            ]);

            $this->log($service->id, null, $user, QueueControlLog::OPEN_ISSUING, null, null);
        });
    }

    public function closeCounter(User $user, Counter $counter, $reasonCode, $note = null)
    {
        $service = $counter->service;
        $this->authorize($user, $service);
        $this->assertReason($reasonCode);
        $date = now()->toDateString();

        DayState::withLock($service->id, $date, function () use ($user, $service, $counter, $reasonCode, $note, $date) {
            $busy = Ticket::where('counter_id', $counter->id)
                ->where('queue_date', $date)
                ->whereIn('status', [Ticket::STATUS_CALLED, Ticket::STATUS_SERVING])
                ->first();
            if ($busy) {
                throw new QueueException('COUNTER_BUSY', 'Selesaikan atau lewati ' . $busy->ticket_number . ' sebelum menutup loket.');
            }

            $now = now()->toDateTimeString();
            $exists = DB::table('counter_day_state')->where('counter_id', $counter->id)->where('queue_date', $date)->exists();
            $values = [
                'is_closed' => true,
                'closed_reason' => $this->reasonText($reasonCode, $note),
                'closed_by' => $user->id,
                'closed_at' => $now,
                'updated_at' => $now,
            ];

            if ($exists) {
                DB::table('counter_day_state')->where('counter_id', $counter->id)->where('queue_date', $date)->update($values);
            } else {
                DB::table('counter_day_state')->insert($values + ['counter_id' => $counter->id, 'queue_date' => $date, 'created_at' => $now]);
            }

            $this->log($service->id, $counter->id, $user, QueueControlLog::CLOSE_COUNTER, $reasonCode, $note);
        });
    }

    public function openCounter(User $user, Counter $counter)
    {
        $service = $counter->service;
        $this->authorize($user, $service);
        $date = now()->toDateString();

        DayState::withLock($service->id, $date, function () use ($user, $service, $counter, $date) {
            $row = DB::table('counter_day_state')->where('counter_id', $counter->id)->where('queue_date', $date)->first();
            if (!$row || !$row->is_closed) {
                throw new QueueException('ALREADY_OPEN', 'Loket ini sudah terbuka.');
            }

            DB::table('counter_day_state')->where('counter_id', $counter->id)->where('queue_date', $date)->update([
                'is_closed' => false,
                'closed_reason' => null,
                'closed_by' => null,
                'closed_at' => null,
                'updated_at' => now()->toDateTimeString(),
            ]);

            $this->log($service->id, $counter->id, $user, QueueControlLog::OPEN_COUNTER, null, null);
        });
    }

    protected function authorize(User $user, Service $service)
    {
        if (!$user->is_active) {
            throw new QueueException('FORBIDDEN', 'Akun tidak aktif.');
        }
        if ($user->isAdmin()) {
            return;
        }
        if (!$user->isOperator() || !$user->isAssignedTo($service)) {
            throw new QueueException('FORBIDDEN', 'Anda tidak berwenang atas layanan ini.');
        }
    }

    protected function assertReason($code)
    {
        if (!in_array($code, QueueControlLog::REASON_CODES, true)) {
            throw new QueueException('BAD_REASON', 'Pilih alasan penutupan.');
        }
    }

    protected function reasonText($code, $note)
    {
        $labels = [
            'ISTIRAHAT' => 'Istirahat',
            'KELUAR_LOKET' => 'Keluar loket sebentar',
            'KUOTA_PENUH' => 'Kuota hari ini penuh',
            'KENDALA_SISTEM' => 'Kendala sistem',
            'LAINNYA' => 'Lainnya',
        ];
        $text = $labels[$code];
        $note = trim((string) $note);

        return mb_substr($note !== '' ? $text . ': ' . $note : $text, 0, 150);
    }

    protected function log($serviceId, $counterId, User $user, $action, $reasonCode, $note)
    {
        QueueControlLog::create([
            'service_id' => $serviceId,
            'counter_id' => $counterId,
            'user_id' => $user->id,
            'action' => $action,
            'reason_code' => $reasonCode,
            'reason_note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 150) : null,
            'created_at' => now(),
        ]);
    }
}
