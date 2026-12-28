<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Majlis hanya boleh dibuka oleh pelanggan yang memilikinya. Bagi orang lain, ia seolah-olah tidak wujud.
 */
class OwnEvent
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->route('event')->customer_id === $request->user('customer')->id, 404);

        return $next($request);
    }
}
