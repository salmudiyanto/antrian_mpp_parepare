<?php

namespace App\Services\Printing;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Jalur cetak kiosk. File .bat yang memakai flag --kiosk-printing membuka kiosk dengan &cetak=chrome.
 * Tanpa penanda, struk dicetak lewat ESC/POS (antrean print_jobs), bukan dialog peramban.
 * Penanda hanya menyatakan flag dipakai; tidak bisa dibuktikan oleh halaman web.
 */
class PrintMode
{
    const CHROME = 'chrome';
    const ESCPOS = 'escpos';
    const COOKIE = 'kiosk_cetak';

    /** Catat penanda dari alamat ke cookie sesi peramban (hilang saat peramban ditutup). */
    public static function remember(Request $request)
    {
        $param = $request->query('cetak');
        if ($param === self::CHROME || $param === self::ESCPOS) {
            Cookie::queue(Cookie::make(self::COOKIE, $param, 0));
        }
    }

    public static function for(Request $request)
    {
        $param = $request->query('cetak');
        $value = in_array($param, [self::CHROME, self::ESCPOS], true) ? $param : $request->cookie(self::COOKIE);

        return $value === self::CHROME ? self::CHROME : self::ESCPOS;
    }
}
