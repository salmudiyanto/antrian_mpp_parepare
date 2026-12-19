<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Menghapus pesan WhatsApp masuk (wa_inbox) yang sudah lewat masa simpan. Dijalankan otomatis sehari sekali oleh wa:work. */
class WaPrune extends Command
{
    protected $signature = 'wa:prune {--days=30 : Masa simpan pesan masuk (hari)}';
    protected $description = 'Hapus pesan WhatsApp masuk yang lebih tua dari masa simpan';

    public function handle()
    {
        $days = max(1, (int) $this->option('days'));
        $deleted = DB::table('wa_inbox')->where('created_at', '<', now()->subDays($days)->toDateTimeString())->delete();
        $this->info("Pesan masuk dihapus: {$deleted} (lebih tua dari {$days} hari).");

        return 0;
    }
}
