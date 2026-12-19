<?php

namespace App\Services\Wa;

/** Gateway yang bisa mengirim gambar (diunduh gateway dari alamat publik). Dipisah dari WhatsAppGateway agar gateway teks saja tetap valid. */
interface SendsMedia
{
    /**
     * @param string $phone    format 628xxxxxxxxxx
     * @param string $caption  keterangan di bawah gambar
     * @param string $mediaUrl alamat gambar yang bisa diunduh dari internet
     * @return string|null id pesan dari gateway
     * @throws GatewayException
     */
    public function sendMedia($phone, $caption, $mediaUrl);
}
