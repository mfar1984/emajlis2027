<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * e-majlis.my tanpa www dibawa ke www.e-majlis.my, supaya log masuk dan pautan sentiasa pada satu domain.
 */
class MainHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $main = config('app.url');

        if ($request->isMethodSafe() && 'www.'.$request->getHost() === parse_url($main, PHP_URL_HOST)) {
            return redirect()->away(rtrim($main, '/').$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
