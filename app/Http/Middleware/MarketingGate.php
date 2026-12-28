<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bahasa halaman daripada alamatnya, mod penyelenggaraan dan bahasa yang dimatikan dalam panel admin.
 */
class MarketingGate
{
    public function handle(Request $request, Closure $next): Response
    {
        $group = strtok((string) $request->route()->getName(), '.');
        $default = config('site.default_locale');
        $locale = $group === 'main' ? $default : $group;
        app()->setLocale($locale);

        if (config('site.maintenance')) {
            return response()->view('errors.503', [], 503, ['Retry-After' => 600, 'Cache-Control' => 'no-store']);
        }

        // Setiap halaman ada satu alamat sahaja: bahasa asal tanpa awalan. Borang yang sudah dibuka masih diterima.
        if (! isset(site_locales()[$locale]) || ($group === $default && $request->isMethodSafe())) {
            return redirect()->to(lcurrent($default, query: true));
        }

        return $next($request);
    }
}
