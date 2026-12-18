<?php

namespace App\Services\Queue;

class PhoneNumber
{
    /**
     * Ubah ke format 628xxxxxxxxx. Mengembalikan null bila bukan nomor seluler Indonesia yang masuk akal.
     * Menerima 08xx, +628xx, 628xx, atau 8xx dengan spasi/tanda hubung.
     */
    public static function normalize($input)
    {
        $digits = preg_replace('/\D+/', '', (string) $input);

        if ($digits === '') {
            return null;
        }

        if (strpos($digits, '62') === 0) {
            $local = substr($digits, 2);
        } elseif (strpos($digits, '0') === 0) {
            $local = substr($digits, 1);
        } else {
            $local = $digits;
        }

        // Nomor seluler Indonesia: 8 diikuti 8-11 digit lagi.
        if (!preg_match('/^8\d{8,11}$/', $local)) {
            return null;
        }

        return '62' . $local;
    }

    /** 6281******890: empat digit awal dan tiga digit akhir saja. Untuk pimpinan loket dan log. */
    public static function mask($phone)
    {
        $phone = (string) $phone;
        if (strlen($phone) < 8) {
            return $phone;
        }

        return substr($phone, 0, 4) . str_repeat('*', strlen($phone) - 7) . substr($phone, -3);
    }
}
