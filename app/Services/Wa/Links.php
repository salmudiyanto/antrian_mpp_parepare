<?php

namespace App\Services\Wa;

/**
 * Alamat publik untuk isi pesan WhatsApp. Webhook dipanggil bot lewat alamat internal (mis. http://localhost/...),
 * jadi url() bawaan akan menghasilkan alamat yang tidak bisa dibuka pemohon. Alamat diambil dari konfigurasi:
 * WA_PUBLIC_URL, atau APP_URL bila kosong (mis. https://dpmptsp.pareparekota.go.id/antrian).
 */
class Links
{
    public static function url($path = '/')
    {
        $base = rtrim((string) (config('wa.public_url') ?: config('app.url')), '/');

        return $base . '/' . ltrim((string) $path, '/');
    }
}
