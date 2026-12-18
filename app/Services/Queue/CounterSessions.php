<?php

namespace App\Services\Queue;

use App\Models\Counter;
use App\Models\CounterSession;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Siapa duduk di loket mana. UNIQUE pada active_counter_key dan active_user_key menjamin
 * paling banyak satu sesi aktif per loket dan per petugas, tanpa partial index (MariaDB 10.1).
 */
class CounterSessions
{
    public function start(User $user, Counter $counter)
    {
        if (!$user->isOperator() || !$user->is_active) {
            throw new QueueException('NOT_OPERATOR', 'Hanya petugas loket aktif yang bisa memilih loket.');
        }

        $service = $counter->service;
        if (!$counter->is_active || !$service->is_active) {
            throw new QueueException('COUNTER_INACTIVE', 'Loket ini tidak aktif.');
        }

        if (!$user->isAssignedTo($service)) {
            throw new QueueException('NOT_ASSIGNED', 'Anda tidak ditugaskan pada layanan ini.');
        }

        try {
            return DB::transaction(function () use ($user, $counter) {
                $now = now();
                $date = $now->toDateString();

                $existing = CounterSession::where('user_id', $user->id)->whereNull('ended_at')->get();
                foreach ($existing as $old) {
                    if ((int) $old->counter_id === (int) $counter->id) {
                        return $old;
                    }
                    $this->close($old, $now);
                }

                return CounterSession::create([
                    'counter_id' => $counter->id,
                    'user_id' => $user->id,
                    'queue_date' => $date,
                    'started_at' => $now,
                    'active_counter_key' => $counter->id,
                    'active_user_key' => $user->id,
                ]);
            });
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                throw new QueueException('COUNTER_TAKEN', 'Loket ini sedang dipakai petugas lain.');
            }
            throw $e;
        }
    }

    public function end(User $user)
    {
        $now = now();

        foreach (CounterSession::where('user_id', $user->id)->whereNull('ended_at')->get() as $session) {
            $this->close($session, $now);
        }
    }

    /** Sesi aktif milik petugas, atau null. */
    public function active(User $user)
    {
        return CounterSession::where('user_id', $user->id)->whereNull('ended_at')->first();
    }

    protected function close(CounterSession $session, $now)
    {
        $session->update([
            'ended_at' => $now,
            'active_counter_key' => null,
            'active_user_key' => null,
        ]);
    }
}
