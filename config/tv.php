<?php

return [
    // Bagian layar TV yang sama untuk semua TV (panggilan, sel layanan, pengumuman, teks berjalan)
    // dihitung sekali lalu dipakai bersama selama sekian detik. 0 = tanpa cache.
    'cache_seconds' => (int) env('TV_CACHE_SECONDS', 2),
];
