<?php

namespace App\Services\Wa;

/** Gateway nonaktif. Worker tidak memakainya untuk mengirim; kelas ini ada agar pemilihan gateway selalu menghasilkan objek. */
class NullGateway implements WhatsAppGateway
{
    public function send($phone, $body)
    {
        throw new GatewayException('Gateway WhatsApp belum diaktifkan.', false);
    }
}
