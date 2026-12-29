<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bahasa panel (English secara lalai) dan pengepala keselamatan untuk semua halaman panel.
 */
class AdminRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        // Pautan kepada pelanggan (kad, resit, tiket, webhook) dibuka di laman awam. Hanya laluan admin.* dan fail panel berada di domain ini.
        URL::useAssetOrigin($request->root());
        URL::forceRootUrl(config('app.url'));

        $locale = $request->user('staff')?->locale ?? $request->session()->get('admin_locale');
        $locales = config('admin.locales');

        app()->setLocale(isset($locales[$locale]) ? $locale : config('admin.default_locale'));

        $response = $next($request);

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        // Pratonton kad dipaparkan dalam bingkai di Studio, borang rekaan dan penyunting skrin dewan.
        $response->headers->set('X-Frame-Options', $request->routeIs('admin.events.preview', 'admin.cards.preview', 'admin.events.screen.preview') ? 'SAMEORIGIN' : 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
