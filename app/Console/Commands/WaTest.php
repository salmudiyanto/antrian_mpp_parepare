<?php

namespace App\Console\Commands;

use App\Services\Queue\PhoneNumber;
use App\Services\Wa\GatewayException;
use App\Services\Wa\Gateways;
use Illuminate\Console\Command;

/** Uji gateway dan TLS keluar langsung (tanpa outbox). Dipakai pada spike Hari 1. */
class WaTest extends Command
{
    protected $signature = 'wa:test {phone : Nomor tujuan, mis. 0812xxxxxxxx} {--gateway=http}';
    protected $description = 'Kirim satu pesan uji lewat gateway WA';

    public function handle()
    {
        $phone = PhoneNumber::normalize($this->argument('phone'));
        if ($phone === null) {
            $this->error('Nomor tidak valid. Contoh: 081234567890');

            return 1;
        }

        try {
            $id = Gateways::make($this->option('gateway'))->send($phone, 'Uji gateway WA Antrean MPP Parepare. Abaikan pesan ini.');
        } catch (GatewayException $e) {
            $this->error('GAGAL: ' . $e->getMessage());

            return 1;
        }
        $this->info('Terkirim' . ($id ? ' (id ' . $id . ')' : '') . '.');

        return 0;
    }
}
