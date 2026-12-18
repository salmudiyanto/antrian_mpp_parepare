<?php

/**
 * Printer struk kiosk untuk jalur ESC/POS (dijalankan oleh `php artisan kiosk:print-work` di PC kiosk).
 * Jalur Chrome (--kiosk-printing) tidak memakai berkas ini.
 */
return [
    // network = kirim langsung ke IP:port printer (port LAN XS-80, tanpa spooler Windows)
    // windows = lewat printer Windows (nama printer lokal / berbagi)
    'driver' => env('KIOSK_PRINTER_DRIVER', 'network'),
    'host' => env('KIOSK_PRINTER_HOST', ''),
    'port' => (int) env('KIOSK_PRINTER_PORT', 9100),
    'timeout' => (int) env('KIOSK_PRINTER_TIMEOUT', 5),
    'name' => env('KIOSK_PRINTER_NAME', 'POS80'),

    // Lebar kertas 80 mm = 48 karakter (font A).
    'columns' => (int) env('KIOSK_PRINTER_COLUMNS', 48),
    'cut' => (bool) env('KIOSK_PRINTER_CUT', true),

    // Percobaan, jeda (detik) sebelum percobaan ke-2 dan ke-3, dan batas waktu pekerjaan.
    'max_attempts' => 3,
    'backoff_seconds' => [5, 15],
    'stale_seconds' => 60,
    'expire_minutes' => 10,

    // Cetak ulang di kiosk (struk hilang, printer mati, kertas habis): batas per tiket.
    'max_reprints' => 3,
];
