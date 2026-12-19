<?php

namespace Database\Seeders;

use App\Models\Counter;
use App\Models\Service;
use App\Models\ServiceSchedule;
use Illuminate\Database\Seeder;

/**
 * Daftar instansi MPP Kota Parepare (15 layanan, kode A-O sesuai urutan jadwal resmi) beserta jam layanan.
 * Dijalankan manual: php artisan db:seed --class=InstansiMppSeeder
 * Aman dijalankan ulang: mencocokkan menurut kode, memperbarui nama dan jadwal, dan hanya membuat
 * loket bila layanan belum punya loket. Tidak menghapus apa pun. Catatan: nama dan jam yang pernah
 * diubah admin untuk kode A-O akan ditimpa kembali.
 */
class InstansiMppSeeder extends Seeder
{
    public function run()
    {
        $instansi = [
            'DPMPTSP 1' => 'DPMPTSP 1',
            'DPMPTSP 2' => 'DPMPTSP 2',
            'POLRES PAREPARE' => 'POLRES',
            'BANK SULSELBAR' => 'SULSELBAR',
            'KEJAKSAAN NEGERI' => 'KEJARI',
            'SAMSAT' => 'SAMSAT',
            'DISNAKER' => 'DISNAKER',
            'KEMENTRIAN AGAMA (KEMENAG)' => 'KEMENAG',
            'PENGADILAN NEGERI' => 'PN',
            'PENGADILAN AGAMA' => 'PA',
            'DINAS KEPENDUDUKAN DAN PENCATATAN SIPIL' => 'DISDUKCAPIL',
            'BADAN PENGELOLA KEUANGAN DAN PENDAPATAN DAERAH' => 'BPKPD',
            'ATR / BPN' => 'ATR/BPN',
            'PT. MANDIRI TASPEN' => 'TASPEN',
            'BPJS KESEHATAN' => 'BPJS KES',
        ];

        $i = -1;
        foreach ($instansi as $nama => $singkat) {
            $i++;
            $code = chr(ord('A') + $i);

            $service = Service::query()->where('code', $code)->first();
            if ($service) {
                $service->update(['name' => $nama, 'short_name' => $singkat, 'sort_order' => $i + 1]);
            } else {
                $service = Service::query()->create([
                    'code' => $code,
                    'name' => $nama,
                    'short_name' => $singkat,
                    'priority_ratio' => 3,
                    'sort_order' => $i + 1,
                    'is_active' => true,
                ]);
            }

            if (!Counter::query()->where('service_id', $service->id)->exists()) {
                Counter::query()->create(['service_id' => $service->id, 'number' => 1, 'name' => 'Loket 1', 'is_active' => true]);
            }

            // Senin-Kamis 08:00-16:00, Jumat 08:00-16:30; BPJS Kesehatan (O) 08:00-12:00 tiap hari kerja. Tanpa istirahat.
            for ($day = 1; $day <= 5; $day++) {
                if ($code === 'O') {
                    $close = '12:00:00';
                } else {
                    $close = $day === 5 ? '16:30:00' : '16:00:00';
                }

                ServiceSchedule::query()->updateOrCreate(
                    ['service_id' => $service->id, 'weekday' => $day],
                    ['open_time' => '08:00:00', 'close_time' => $close, 'break_start' => null, 'break_end' => null]
                );
            }

            // Sabtu dan Minggu libur.
            ServiceSchedule::query()->where('service_id', $service->id)->whereIn('weekday', [6, 7, 0])->delete();
        }
    }
}
