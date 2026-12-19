<?php

namespace App\Http\Middleware;

use Closure;

/**
 * Halaman layar (TV dan kiosk) tidak boleh disimpan cache browser atau perantara (CDN/proxy), supaya setelah rilis
 * alamat CSS/JS berversi (?v=) yang baru langsung terbaca. Hanya untuk HTML; berkas statis dan video tetap boleh di-cache.
 */
class NoCache
{
    public function handle($request, Closure $next)
    {
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-cache, private, must-revalidate');

        return $response;
    }
}
