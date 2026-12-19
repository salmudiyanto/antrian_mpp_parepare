<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\KioskController;
use App\Http\Controllers\OperatorController;
use App\Http\Controllers\PemohonController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TvController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

// Web pemohon (publik): pilih layanan, isi data, tiket digital live.
Route::get('/', [PemohonController::class, 'index'])->name('pemohon.index');
Route::get('/ambil/{service}', [PemohonController::class, 'form'])->name('pemohon.form');
Route::post('/ambil/{service}', [PemohonController::class, 'ambil'])->name('pemohon.ambil');
Route::get('/daftar/{token}', [PemohonController::class, 'daftar'])->name('pemohon.daftar');
Route::get('/daftar/{token}/data', [PemohonController::class, 'daftarData'])->name('pemohon.daftar.data');
Route::get('/daftar/{token}/qr.png', [PemohonController::class, 'qrPng'])->middleware('throttle:60,1')->name('pemohon.daftar.qrpng');
Route::post('/daftar/{token}/kirim-ulang', [PemohonController::class, 'kirimUlang'])->middleware('throttle:6,1')->name('pemohon.daftar.kirim-ulang');
Route::post('/daftar/{token}/nomor', [PemohonController::class, 'ubahNomor'])->middleware('throttle:6,1')->name('pemohon.daftar.nomor');
Route::get('/tiket/{token}', [PemohonController::class, 'tiket'])->name('pemohon.tiket');
Route::get('/tiket/{token}/data', [PemohonController::class, 'data'])->name('pemohon.tiket.data');

Route::middleware('guest')->group(function () {
    Route::get('/masuk', [LoginController::class, 'show'])->name('login');
    Route::post('/masuk', [LoginController::class, 'login'])->name('login.attempt');
});

Route::post('/keluar', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

// Layar TV ruang tunggu: hanya menampilkan nomor tiket, loket, dan status layanan (tanpa data pribadi).
Route::post('/wa/webhook', [\App\Http\Controllers\WaWebhookController::class, 'receive'])->middleware(['throttle:120,1', 'nocache'])->name('wa.webhook');
Route::get('/tv', [TvController::class, 'index'])->middleware('nocache')->name('tv.index');
Route::get('/tv/data', [TvController::class, 'data'])->name('tv.data');
Route::get('/media/pengumuman/{announcement}', [TvController::class, 'media'])->name('tv.media');

Route::middleware(['kiosk', 'nocache'])->prefix('kiosk')->name('kiosk.')->group(function () {
    Route::get('/', [KioskController::class, 'index'])->name('index');
    Route::get('/layanan/{service}', [KioskController::class, 'jenis'])->name('jenis');
    Route::post('/layanan/{service}', [KioskController::class, 'ambil'])->name('ambil');
    Route::post('/scan', [KioskController::class, 'scan'])->name('scan');
    Route::get('/cetak-ulang', [KioskController::class, 'cetakUlang'])->name('ulang');
    Route::post('/cetak-ulang', [KioskController::class, 'cetakUlangProses'])->name('ulang.proses');
    Route::get('/tiket/{token}', [KioskController::class, 'tiket'])->name('tiket');
});

Route::middleware(['auth', 'role:' . User::ROLE_ADMIN])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/monitor', [Admin\MonitorController::class, 'index'])->name('monitor');
    Route::post('/monitor/{service}/tutup', [Admin\MonitorController::class, 'tutup'])->name('monitor.tutup');
    Route::post('/monitor/{service}/buka', [Admin\MonitorController::class, 'buka'])->name('monitor.buka');

    Route::get('/layanan', [Admin\ServiceController::class, 'index'])->name('layanan.index');
    Route::get('/layanan/baru', [Admin\ServiceController::class, 'create'])->name('layanan.create');
    Route::post('/layanan', [Admin\ServiceController::class, 'store'])->name('layanan.store');
    Route::get('/layanan/{service}', [Admin\ServiceController::class, 'edit'])->name('layanan.edit');
    Route::put('/layanan/{service}', [Admin\ServiceController::class, 'update'])->name('layanan.update');
    Route::put('/layanan/{service}/jadwal', [Admin\ServiceController::class, 'jadwal'])->name('layanan.jadwal');
    Route::post('/layanan/{service}/loket', [Admin\ServiceController::class, 'tambahLoket'])->name('loket.store');
    Route::put('/loket/{counter}', [Admin\ServiceController::class, 'ubahLoket'])->name('loket.update');

    Route::get('/libur', [Admin\ClosureController::class, 'index'])->name('libur.index');
    Route::post('/libur', [Admin\ClosureController::class, 'store'])->name('libur.store');
    Route::delete('/libur/{closure}', [Admin\ClosureController::class, 'destroy'])->name('libur.destroy');

    Route::get('/pengumuman', [Admin\AnnouncementController::class, 'index'])->name('pengumuman.index');
    Route::post('/pengumuman', [Admin\AnnouncementController::class, 'store'])->name('pengumuman.store');
    Route::put('/pengumuman/{announcement}', [Admin\AnnouncementController::class, 'update'])->name('pengumuman.update');
    Route::delete('/pengumuman/{announcement}', [Admin\AnnouncementController::class, 'destroy'])->name('pengumuman.destroy');

    Route::get('/walog', [Admin\WaLogController::class, 'index'])->name('walog.index');
    Route::post('/walog/{message}/ulang', [Admin\WaLogController::class, 'kirimUlang'])->name('walog.ulang');

    Route::get('/pengguna', [Admin\UserController::class, 'index'])->name('pengguna.index');
    Route::get('/pengguna/baru', [Admin\UserController::class, 'create'])->name('pengguna.create');
    Route::post('/pengguna', [Admin\UserController::class, 'store'])->name('pengguna.store');
    Route::get('/pengguna/{user}', [Admin\UserController::class, 'edit'])->name('pengguna.edit');
    Route::put('/pengguna/{user}', [Admin\UserController::class, 'update'])->name('pengguna.update');

    Route::get('/pengaturan', [Admin\SettingController::class, 'index'])->name('pengaturan.index');
    Route::put('/pengaturan', [Admin\SettingController::class, 'update'])->name('pengaturan.update');
});

Route::middleware(['auth', 'role:' . User::ROLE_OPERATOR])->prefix('operator')->name('operator.')->group(function () {
    Route::get('/', [OperatorController::class, 'dashboard'])->name('dashboard');
    Route::get('/daftar', [OperatorController::class, 'daftar'])->name('daftar');
    Route::post('/loket', [OperatorController::class, 'pilihLoket'])->name('loket.pilih');
    Route::post('/loket/akhiri', [OperatorController::class, 'akhiriSesi'])->name('loket.akhiri');
    Route::post('/panggil', [OperatorController::class, 'panggil'])->name('panggil');
    Route::post('/nomor/tutup', [OperatorController::class, 'tutupNomor'])->name('nomor.tutup');
    Route::post('/nomor/buka', [OperatorController::class, 'bukaNomor'])->name('nomor.buka');
    Route::post('/loket/tutup', [OperatorController::class, 'tutupLoket'])->name('loket.tutup');
    Route::post('/loket/buka', [OperatorController::class, 'bukaLoket'])->name('loket.buka');
    Route::post('/tiket/{ticket}/panggil-ulang', [OperatorController::class, 'panggilUlang'])->name('tiket.ulang');
    Route::post('/tiket/{ticket}/mulai', [OperatorController::class, 'mulai'])->name('tiket.mulai');
    Route::post('/tiket/{ticket}/nama', [OperatorController::class, 'nama'])->name('tiket.nama');
    Route::post('/tiket/{ticket}/selesai', [OperatorController::class, 'selesai'])->name('tiket.selesai');
    Route::post('/tiket/{ticket}/lewati', [OperatorController::class, 'lewati'])->name('tiket.lewati');
    Route::post('/tiket/{ticket}/turunkan', [OperatorController::class, 'turunkan'])->name('tiket.turunkan');
    Route::post('/tiket/{ticket}/sisipkan', [OperatorController::class, 'sisipkan'])->name('tiket.sisipkan');
});

Route::middleware([
    'auth',
    'role:' . implode(',', [User::ROLE_ADMIN, User::ROLE_KEPALA_MPP, User::ROLE_PIMPINAN]),
])->group(function () {
    Route::get('/laporan', [ReportController::class, 'index'])->name('laporan.index');
    Route::get('/laporan/unduh', [ReportController::class, 'unduh'])->name('laporan.unduh');
});
