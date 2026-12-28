<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dashboard sentiasa dalam bahasa yang dipilih oleh pelanggan, walaupun pautan yang dibuka dalam bahasa lain.
 */
class OwnLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user('customer')->preferredLocale();

        if ($locale !== app()->getLocale()) {
            if ($request->isMethodSafe()) {
                $request->session()->reflash();

                return redirect()->to(lcurrent($locale, query: true));
            }

            app()->setLocale($locale);
        }

        return $next($request);
    }
}
