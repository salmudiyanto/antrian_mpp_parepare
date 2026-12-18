<?php

namespace App\Services\Queue;

use App\Models\Counter;
use App\Models\CounterDayState;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;

/**
 * Semua perubahan status tiket oleh petugas loket. Setiap operasi:
 * 1) memeriksa wewenang (petugas ditugaskan pada layanan dan duduk di loket itu),
 * 2) mengunci baris state layanan (DayState::withLock), lalu
 * 3) memuat ulang tiket dan memeriksa status di dalam kunci, jadi dua petugas tidak bisa
 *    mengubah/memanggil tiket yang sama bersamaan.
 */
class TicketCaller
{
    /** Panggil tiket berikutnya ke loket ini. */
    public function callNext(User $user, Counter $counter)
    {
        $service = $this->authorizeCounter($user, $counter);
        $now = now();
        $date = $now->toDateString();

        return DayState::withLock($service->id, $date, function ($state) use ($user, $counter, $service, $now, $date) {
            $this->assertCounterOpen($counter, $date);

            if (Availability::onBreak($service, $now)) {
                $end = Availability::breakEnd($service, $now);
                throw new QueueException('ON_BREAK', 'Jam istirahat layanan. Panggilan aktif lagi pukul ' . $end . '.');
            }

            $busy = Ticket::where('counter_id', $counter->id)
                ->where('queue_date', $date)
                ->whereIn('status', [Ticket::STATUS_CALLED, Ticket::STATUS_SERVING])
                ->first();
            if ($busy) {
                throw new QueueException('COUNTER_BUSY', 'Selesaikan atau lewati ' . $busy->ticket_number . ' lebih dulu.');
            }

            $waiting = Ticket::where('service_id', $service->id)
                ->where('queue_date', $date)
                ->where('status', Ticket::STATUS_WAITING);

            $priority = (clone $waiting)->where('is_priority', true)->orderBy('queue_rank')->orderBy('id')->first();
            $regular = (clone $waiting)->where('is_priority', false)->orderBy('queue_rank')->orderBy('id')->first();

            $ratio = max(1, (int) $service->priority_ratio);
            $consecutive = (int) $state->consecutive_priority;

            // Penjaga: setelah $ratio panggilan prioritas berturut-turut, satu reguler dipanggil.
            if ($priority && $regular && $consecutive >= $ratio) {
                $pick = $regular;
            } elseif ($priority) {
                $pick = $priority;
            } else {
                $pick = $regular;
            }

            if (!$pick) {
                throw new QueueException('NO_QUEUE', 'Tidak ada antrean yang menunggu.');
            }

            $pick->update([
                'status' => Ticket::STATUS_CALLED,
                'counter_id' => $counter->id,
                'called_by' => $user->id,
                'call_count' => 1,
                'called_at' => $now,
                'first_called_at' => $pick->first_called_at ?: $now,
            ]);

            DayState::update($service->id, $date, [
                'consecutive_priority' => $pick->is_priority ? min($consecutive + 1, 250) : 0,
            ]);

            $this->event($pick, TicketEvent::CALLED, $counter, $user, $now);
            WaMessages::called($pick, $counter);
            $this->queueNearTurn($service->id, $date);

            return $pick->fresh();
        });
    }

    /** Panggil ulang tiket yang sedang dipanggil di loket ini (maksimal setting max_recall panggilan). */
    public function recall(User $user, Ticket $ticket)
    {
        return $this->transition($user, $ticket, function ($t, $counter, $now) use ($user) {
            $this->assertStatus($t, [Ticket::STATUS_CALLED], 'Hanya tiket yang sedang dipanggil yang bisa dipanggil ulang.');

            $max = (int) Setting::getValue('max_recall', 3);
            if ((int) $t->call_count >= $max) {
                throw new QueueException('RECALL_LIMIT', 'Batas panggilan tercapai (' . $max . ' kali). Lewati tiket ini.');
            }

            $t->update(['call_count' => $t->call_count + 1, 'called_at' => $now]);
            $this->event($t, TicketEvent::RECALLED, $counter, $user, $now);
        });
    }

    /** Pemohon hadir: mulai dilayani. */
    public function startServing(User $user, Ticket $ticket)
    {
        return $this->transition($user, $ticket, function ($t, $counter, $now) use ($user) {
            $this->assertStatus($t, [Ticket::STATUS_CALLED], 'Hanya tiket yang sedang dipanggil yang bisa mulai dilayani.');

            $t->update(['status' => Ticket::STATUS_SERVING, 'serving_started_at' => $now]);
            $this->event($t, TicketEvent::SERVING, $counter, $user, $now);
        });
    }

    /** Selesai. Syarat: nama pemohon sudah terisi (untuk laporan). */
    public function finish(User $user, Ticket $ticket)
    {
        return $this->transition($user, $ticket, function ($t, $counter, $now) use ($user) {
            $this->assertStatus($t, [Ticket::STATUS_SERVING], 'Hanya tiket yang sedang dilayani yang bisa diselesaikan.');

            if (trim((string) $t->customer_name) === '') {
                throw new QueueException('NAME_REQUIRED', 'Isi nama pemohon dulu sebelum menyelesaikan tiket.');
            }

            $t->update(['status' => Ticket::STATUS_DONE, 'finished_at' => $now]);
            $this->event($t, TicketEvent::DONE, $counter, $user, $now);
        });
    }

    /** Pemohon tidak hadir: lewati. */
    public function skip(User $user, Ticket $ticket)
    {
        return $this->transition($user, $ticket, function ($t, $counter, $now) use ($user) {
            $this->assertStatus($t, [Ticket::STATUS_CALLED], 'Hanya tiket yang sedang dipanggil yang bisa dilewati.');

            $t->update(['status' => Ticket::STATUS_SKIPPED, 'skipped_at' => $now]);
            $this->event($t, TicketEvent::SKIPPED, $counter, $user, $now);
        });
    }

    /** Sisipkan kembali tiket terlewat sebagai yang berikutnya di kelasnya (prioritas/reguler). */
    public function reactivate(User $user, Ticket $ticket)
    {
        $service = $this->authorizeService($user, $ticket->service);
        $date = $ticket->queue_date->format('Y-m-d');
        $now = now();

        return DayState::withLock($service->id, $date, function () use ($user, $ticket, $service, $date, $now) {
            $t = Ticket::whereKey($ticket->id)->lockForUpdate()->first();
            $this->assertStatus($t, [Ticket::STATUS_SKIPPED], 'Hanya tiket terlewat yang bisa disisipkan kembali.');

            $min = Ticket::where('service_id', $service->id)
                ->where('queue_date', $date)
                ->where('status', Ticket::STATUS_WAITING)
                ->where('is_priority', $t->is_priority)
                ->min('queue_rank');

            $rank = $min !== null ? max(1, (int) $min - 1) : (int) $t->queue_rank;

            $t->update([
                'status' => Ticket::STATUS_WAITING,
                'queue_rank' => $rank,
                'counter_id' => null,
                'called_by' => null,
                'call_count' => 0,
                'skipped_at' => null,
            ]);

            $this->event($t, TicketEvent::REACTIVATED, null, $user, $now);

            return $t->fresh();
        });
    }

    /** Turunkan tiket prioritas yang tidak memenuhi syarat menjadi reguler (urutan tetap menurut nomornya). */
    public function demote(User $user, Ticket $ticket)
    {
        $service = $this->authorizeService($user, $ticket->service);
        $date = $ticket->queue_date->format('Y-m-d');
        $now = now();

        return DayState::withLock($service->id, $date, function () use ($user, $ticket, $now) {
            $t = Ticket::whereKey($ticket->id)->lockForUpdate()->first();

            if (!$t->is_priority) {
                throw new QueueException('NOT_PRIORITY', 'Tiket ini bukan tiket prioritas.');
            }
            $this->assertStatus($t, Ticket::ACTIVE_STATUSES, 'Tiket ini sudah tidak aktif.');

            $t->update(['is_priority' => false, 'demoted_by' => $user->id, 'demoted_at' => $now]);
            $this->event($t, TicketEvent::DEMOTED, null, $user, $now, 'Prioritas ' . $t->priority_category . ' diturunkan');

            return $t->fresh();
        });
    }

    /** Isi nama pemohon (tiket kiosk tanpa nama). */
    public function setName(User $user, Ticket $ticket, $name)
    {
        $name = trim(preg_replace('/\s+/', ' ', (string) $name));
        if ($name === '') {
            throw new QueueException('NAME_REQUIRED', 'Nama pemohon tidak boleh kosong.');
        }
        if (mb_strlen($name) > 100) {
            throw new QueueException('NAME_TOO_LONG', 'Nama terlalu panjang (maksimal 100 karakter).');
        }

        return $this->transition($user, $ticket, function ($t) use ($user, $name) {
            $this->assertStatus($t, [Ticket::STATUS_CALLED, Ticket::STATUS_SERVING], 'Nama hanya bisa diisi saat tiket dipanggil atau dilayani.');

            $t->update(['customer_name' => $name, 'name_filled_by' => $user->id]);
        });
    }

    /**
     * Pola umum untuk tiket yang sedang berada di sebuah loket: wewenang, kunci, muat ulang,
     * pastikan tiket milik loket petugas ini, lalu jalankan $apply($ticket, $counter, $now).
     */
    protected function transition(User $user, Ticket $ticket, callable $apply)
    {
        $service = $this->authorizeService($user, $ticket->service);
        $date = $ticket->queue_date->format('Y-m-d');
        $now = now();

        return DayState::withLock($service->id, $date, function () use ($user, $ticket, $apply, $now) {
            $t = Ticket::whereKey($ticket->id)->lockForUpdate()->first();

            $session = (new CounterSessions())->active($user);
            if (!$session || (int) $session->counter_id !== (int) $t->counter_id) {
                throw new QueueException('NOT_YOUR_COUNTER', 'Tiket ini bukan milik loket Anda.');
            }

            $counter = Counter::find($t->counter_id);
            $apply($t, $counter, $now);

            return $t->fresh();
        });
    }

    protected function authorizeCounter(User $user, Counter $counter)
    {
        $service = $this->authorizeService($user, $counter->service);

        $session = (new CounterSessions())->active($user);
        if (!$session || (int) $session->counter_id !== (int) $counter->id) {
            throw new QueueException('NO_SESSION', 'Pilih loket Anda terlebih dulu.');
        }
        if (!$counter->is_active) {
            throw new QueueException('COUNTER_INACTIVE', 'Loket ini tidak aktif.');
        }

        return $service;
    }

    protected function authorizeService(User $user, $service)
    {
        if (!$user->is_active || !$user->isOperator() || !$user->isAssignedTo($service)) {
            throw new QueueException('FORBIDDEN', 'Anda tidak berwenang atas layanan ini.');
        }

        return $service;
    }

    protected function assertCounterOpen(Counter $counter, $date)
    {
        $closed = CounterDayState::where('counter_id', $counter->id)
            ->where('queue_date', $date)
            ->where('is_closed', true)
            ->exists();

        if ($closed) {
            throw new QueueException('COUNTER_CLOSED', 'Loket ini sedang ditutup. Buka loket untuk memanggil.');
        }
    }

    protected function assertStatus(Ticket $t, array $allowed, $message)
    {
        if (!in_array($t->status, $allowed, true)) {
            throw new QueueException('BAD_STATUS', $message);
        }
    }

    protected function event(Ticket $t, $type, $counter, User $user, $now, $note = null)
    {
        TicketEvent::create([
            'ticket_id' => $t->id,
            'event_type' => $type,
            'counter_id' => $counter ? $counter->id : null,
            'user_id' => $user->id,
            'note' => $note,
            'created_at' => $now,
        ]);
    }

    /**
     * Kirim "giliran hampir tiba" ke tiket pada urutan ke-near_turn_threshold dalam urutan panggil
     * (prioritas dulu, lalu peringkat). Perkiraan: penjaga rasio prioritas tidak dihitung.
     */
    protected function queueNearTurn($serviceId, $date)
    {
        $threshold = max(1, (int) Setting::getValue('near_turn_threshold', 2));

        $target = Ticket::where('service_id', $serviceId)
            ->where('queue_date', $date)
            ->where('status', Ticket::STATUS_WAITING)
            ->orderByDesc('is_priority')
            ->orderBy('queue_rank')
            ->orderBy('id')
            ->skip($threshold - 1)
            ->first();

        if ($target) {
            WaMessages::nearTurn($target, $threshold);
        }
    }
}
