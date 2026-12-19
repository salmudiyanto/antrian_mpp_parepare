<?php

/*
 * Gateway WhatsApp tidak resmi. Rahasia (URL, token) hanya di .env, tidak di database.
 * Gateway yang dipakai dipilih admin di Pengaturan (wa_gateway): null | http.
 * Bentuk permintaan dibuat generik supaya bisa disesuaikan dengan penyedia apa pun lewat .env.
 */
return [
    'url' => env('WA_GATEWAY_URL'),
    'token' => env('WA_GATEWAY_TOKEN'),
    // Nama header untuk token, mis. Authorization atau X-Api-Key. Kosongkan bila token dikirim di badan.
    'auth_header' => env('WA_GATEWAY_AUTH_HEADER', 'Authorization'),
    'auth_prefix' => env('WA_GATEWAY_AUTH_PREFIX', ''),
    'target_field' => env('WA_GATEWAY_TARGET_FIELD', 'target'),
    'message_field' => env('WA_GATEWAY_MESSAGE_FIELD', 'message'),
    // form | json
    'format' => env('WA_GATEWAY_FORMAT', 'form'),
    'timeout' => (int) env('WA_GATEWAY_TIMEOUT', 10),

    // Pesan yang sudah lewat jatuh tempo sekian menit tidak dikirim lagi (sudah basi).
    'expire_minutes' => [
        'TICKET_ISSUED' => 120,
        'NEAR_TURN' => 15,
        'CALLED' => 10,
        'QR_REQUEST' => 10,
        'QR_INFO' => 10,
    ],
    // Permintaan QR lewat WhatsApp. Rahasia webhook dikirim bot lewat header X-Webhook-Secret (atau ?key=).
    'webhook_secret' => env('WA_WEBHOOK_SECRET'),
    // Nomor WhatsApp gateway (628...) yang dituju tombol "Kirim QR ke WhatsApp".
    'gateway_number' => env('WA_GATEWAY_NUMBER'),
    // Alamat publik untuk tautan dan gambar di pesan (bot memanggil lewat alamat internal). Kosong = APP_URL.
    'public_url' => env('WA_PUBLIC_URL'),
    // Nama isian alamat gambar pada gateway (Fonnte: url) dan nama berkas (opsional, kosong = tidak dikirim).
    'media_field' => env('WA_GATEWAY_MEDIA_FIELD', 'url'),
    'media_filename_field' => env('WA_GATEWAY_MEDIA_FILENAME_FIELD'),
    'qr_max_replies' => 3,
    // Berapa kali pemohon boleh mengoreksi nomor WhatsApp pada satu pendaftaran.
    'phone_max_changes' => 2,
    'inbound_per_minute' => 5,
    'max_attempts' => 3,
    // Jeda sebelum percobaan ulang ke-1, ke-2 (detik).
    'backoff_seconds' => [30, 120],
];
