<?php

namespace App\Services\Queue;

use RuntimeException;

/**
 * Pelanggaran aturan antrean. Pesan sudah dalam Bahasa Indonesia dan aman
 * ditampilkan ke pengguna; $reason adalah kode mesin untuk UI dan tes.
 */
class QueueException extends RuntimeException
{
    public $reason;

    /** Diisi bila galat terkait pendaftaran yang sudah ada (ALREADY_REGISTERED). */
    public $registration;

    public function __construct($reason, $message)
    {
        parent::__construct($message);
        $this->reason = $reason;
    }
}
