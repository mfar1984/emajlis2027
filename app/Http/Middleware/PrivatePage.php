<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman pelanggan mengandungi maklumat peribadi, jadi ia tidak disimpan dalam cache atau dimasukkan dalam bingkai.
 */
class PrivatePage
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Robots-Tag', 'noindex');
        // Pratonton kad dan skrin dewan dipaparkan dalam bingkai di dashboard sendiri.
        $response->headers->set('X-Frame-Options', $request->routeIs('*.urus.pratonton', '*.urus.skrin.cuba') ? 'SAMEORIGIN' : 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');

        // Gambar album boleh disimpan dalam pelayar pemiliknya, supaya grid tidak dimuat semula setiap kali.
        if (! $request->routeIs('*.urus.album.fail')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
