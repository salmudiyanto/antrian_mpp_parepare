<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;

/**
 * Kiosk tidak punya akun. Alamatnya memuat kunci rahasia (?key=...) yang diatur dengan
 * "php artisan kiosk:key" dan diset sekali di Chrome kiosk. Tanpa kunci benar: 403.
 */
class KioskKey
{
    public function handle($request, Closure $next)
    {
        $expected = (string) Setting::getValue('kiosk_key', '');
        $given = (string) $request->input('key', '');

        if ($expected === '' || !hash_equals($expected, $given)) {
            abort(403, 'Alamat kiosk tidak valid.');
        }

        return $next($request);
    }
}
