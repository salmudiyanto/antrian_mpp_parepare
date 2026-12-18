<?php

namespace App\Console\Commands;

use App\Models\Setting;
use GuzzleHttp\Client;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pemeriksaan lingkungan untuk spike Hari 1 (dan setiap deploy). Tidak mengubah data.
 * Kode keluar 1 bila ada GAGAL, supaya bisa dipakai di skrip deploy.
 */
class SpikeCheck extends Command
{
    protected $signature = 'spike:check {--url=https://www.google.com : Alamat HTTPS untuk uji TLS keluar} {--skip-net : Lewati uji TLS keluar}';
    protected $description = 'Periksa PHP, ekstensi, database, folder, dan TLS keluar untuk server produksi';

    private $rows = [];
    private $fail = 0;
    private $warn = 0;

    public function handle()
    {
        $this->section('PHP');
        $this->check('Versi PHP', version_compare(PHP_VERSION, '7.3.0', '>='), PHP_VERSION, 'Butuh 7.3.0 atau lebih baru');
        $this->info_row('Target produksi', PHP_VERSION === '7.3.0' ? 'PHP ' . PHP_VERSION . ' (sama dengan target)' : 'PHP ' . PHP_VERSION . ' (target produksi 7.3.0; ulangi di server)');
        foreach (['openssl', 'curl', 'mbstring', 'pdo_mysql', 'fileinfo', 'json', 'ctype', 'tokenizer', 'xml', 'xmlwriter', 'bcmath', 'intl', 'zlib'] as $ext) {
            $this->check('Ekstensi ' . $ext, extension_loaded($ext), 'aktif', 'Aktifkan di php.ini');
        }
        $this->check('Folder waktu PHP', date_default_timezone_get() === 'Asia/Makassar', date_default_timezone_get(), 'Harus Asia/Makassar (config/app.php)');

        $this->section('Berkas dan folder');
        $this->check('APP_KEY terisi', (bool) config('app.key'), 'ada', 'Jalankan php artisan key:generate');
        $this->warnIf('APP_DEBUG mati di produksi', !(config('app.env') === 'production' && config('app.debug')), config('app.env') . ' / debug=' . var_export(config('app.debug'), true), 'APP_ENV=production dan APP_DEBUG=false di server');
        foreach (['storage/app', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $dir) {
            $this->check('Bisa ditulis: ' . $dir, is_writable(base_path($dir)), 'ya', 'Beri akun Apache dan akun Task Scheduler hak tulis');
        }
        $this->warnIf('storage:link (media pengumuman)', is_link(public_path('storage')) || is_dir(public_path('storage')), is_dir(public_path('storage')) ? 'ada' : 'belum', 'Jalankan php artisan storage:link (butuh hak administrator di Windows)');
        $this->info_row('upload_max_filesize / post_max_size', ini_get('upload_max_filesize') . ' / ' . ini_get('post_max_size'));
        $this->warnIf('Batas unggah >= 50M (video pengumuman)', $this->bytes(ini_get('upload_max_filesize')) >= 50 * 1048576 && $this->bytes(ini_get('post_max_size')) >= 52 * 1048576, 'cukup', 'Naikkan upload_max_filesize=50M dan post_max_size=52M');

        $this->section('Database');
        try {
            $pdo = DB::connection()->getPdo();
            $ver = (string) DB::selectOne('SELECT VERSION() AS v')->v;
            $this->check('Koneksi database', true, DB::connection()->getDatabaseName(), '');
            $this->info_row('Versi server', $ver);
            $isMaria = stripos($ver, 'mariadb') !== false;
            $num = (float) preg_replace('/^(\d+\.\d+).*/', '$1', preg_replace('/^5\.5\.5-/', '', $ver));
            $this->warnIf('MariaDB 10.1 atau lebih baru', $isMaria ? $num >= 10.1 : $num >= 5.6, $ver, 'Target produksi MariaDB 10.1.37');
            $engine = DB::selectOne("SELECT @@default_storage_engine AS e")->e;
            $this->check('Mesin penyimpanan bawaan InnoDB', strtolower($engine) === 'innodb', $engine, 'Penguncian baris butuh InnoDB');
            $tz = DB::selectOne('SELECT @@session.time_zone AS tz')->tz;
            $this->info_row('Zona waktu sesi DB', $tz . ' (konfigurasi koneksi memakai ' . config('database.connections.mysql.timezone', '+08:00') . ')');
            $this->check('Migrasi sudah dijalankan', Schema::hasTable('tickets') && Schema::hasTable('service_day_state'), 'ya', 'Jalankan php artisan migrate --force');
            if (Schema::hasTable('settings')) {
                $this->warnIf('kiosk_key sudah dibuat', Setting::getValue('kiosk_key', '') !== '', Setting::getValue('kiosk_key', '') !== '' ? 'ada' : 'belum', 'Jalankan php artisan kiosk:key');
                $this->info_row('wa_gateway', Setting::getValue('wa_gateway', 'null') . ' (null = pesan WA tidak dikirim)');
            }
            if (Schema::hasTable('users')) {
                $this->warnIf('Ada akun admin aktif', DB::table('users')->where('role', 'admin')->where('is_active', 1)->exists(), 'ada', 'Jalankan php artisan db:seed --class=AdminSeeder');
            }
        } catch (\Exception $e) {
            $this->check('Koneksi database', false, '', $e->getMessage());
        }

        $this->section('TLS keluar (gateway WA)');
        $this->info_row('curl.cainfo', ini_get('curl.cainfo') ?: '(kosong)');
        $this->info_row('openssl.cafile', ini_get('openssl.cafile') ?: '(kosong)');
        if ($this->option('skip-net')) {
            $this->info_row('Uji HTTPS keluar', 'dilewati (--skip-net)');
        } else {
            $url = $this->option('url');
            try {
                $res = (new Client(['timeout' => 10, 'connect_timeout' => 5, 'http_errors' => false]))->request('GET', $url);
                $this->check('HTTPS keluar ke ' . $url, $res->getStatusCode() > 0 && $res->getStatusCode() < 500, 'HTTP ' . $res->getStatusCode(), '');
            } catch (\Exception $e) {
                $this->check('HTTPS keluar ke ' . $url, false, '', mb_substr($e->getMessage(), 0, 160) . ' | Pasang cacert.pem dan set curl.cainfo + openssl.cafile di php.ini');
            }
        }

        $this->newLine();
        $this->table(['Pemeriksaan', 'Hasil', 'Keterangan'], $this->rows);
        $this->line(sprintf('GAGAL: %d | PERINGATAN: %d', $this->fail, $this->warn));
        $this->line($this->fail ? 'Belum layak. Perbaiki yang GAGAL lalu jalankan ulang.' : 'Tidak ada yang GAGAL.' . ($this->warn ? ' Tinjau PERINGATAN.' : ''));

        return $this->fail ? 1 : 0;
    }

    private function section($name)
    {
        $this->rows[] = ['<fg=cyan>' . $name . '</>', '', ''];
    }

    private function check($label, $ok, $value, $hint)
    {
        if (!$ok) {
            $this->fail++;
        }
        $this->rows[] = [$label, $ok ? '<info>OK</info>' : '<error>GAGAL</error>', $ok ? $value : $hint];
    }

    private function warnIf($label, $ok, $value, $hint)
    {
        if (!$ok) {
            $this->warn++;
        }
        $this->rows[] = [$label, $ok ? '<info>OK</info>' : '<comment>PERINGATAN</comment>', $ok ? $value : $hint];
    }

    private function info_row($label, $value)
    {
        $this->rows[] = [$label, '-', $value];
    }

    private function bytes($v)
    {
        $v = trim((string) $v);
        $n = (float) $v;
        switch (strtolower(substr($v, -1))) {
            case 'g': $n *= 1024;
            // no break
            case 'm': $n *= 1024;
            // no break
            case 'k': $n *= 1024;
        }

        return $n;
    }
}
