<?php

namespace App\Services\Wa;

interface WhatsAppGateway
{
    /**
     * Kirim satu pesan. Mengembalikan id pesan dari gateway (boleh kosong).
     * Gagal => lempar GatewayException (retryable true bila masuk akal dicoba lagi).
     *
     * @param string $phone format 628xxxxxxxxxx
     * @param string $body
     * @return string|null
     */
    public function send($phone, $body);
}
