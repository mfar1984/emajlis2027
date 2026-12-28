<?php

namespace App\Http\Middleware;

use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Semakan pada setiap permintaan staf: akaun yang digantung dan sesi yang lama ditinggalkan terus terkeluar,
 * dan staf yang wajib memakai pengesahan dua langkah menghidupkannya dahulu.
 */
class EnsureStaffIsActive
{
    /** Masa terakhir staf benar-benar menggunakan panel, dalam sesi. */
    public const LAST_USED = 'staff_used_at';

    /** Laluan yang tetap dibuka semasa staf diminta menghidupkan pengesahan dua langkah. */
    private const SETUP_ROUTES = ['admin.account*', 'admin.logout', 'admin.active'];

    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->user('staff');

        if (! $staff->isActive()) {
            Auth::guard('staff')->logout();

            return $this->leave($request, __('admin.login.suspended'));
        }

        $minutes = config('admin.security.idle_minutes');
        $used = $request->session()->get(self::LAST_USED);
        $expired = $used !== null && $used <= now()->subMinutes($minutes)->getTimestamp();

        // Log masuk yang disimpan sebelum tetapan ini dihidupkan juga tidak boleh membuka sesi baharu sendiri.
        if ($minutes && ($expired || Auth::guard('staff')->viaRemember())) {
            Audit::security('login_idle', $staff->name);
            Auth::guard('staff')->logoutCurrentDevice();

            return $this->leave($request, __('admin.login.idle'));
        }

        // Halaman yang terbuka bertanya sendiri setiap minit. Itu bukan penggunaan, kecuali staf memang sedang menaip atau mengklik.
        if ($used === null || ! $request->routeIs('admin.active') || $request->boolean('used')) {
            $request->session()->put(self::LAST_USED, now()->getTimestamp());
        }

        if (config('admin.security.require_two_factor') && ! $staff->hasTwoFactor() && ! $request->routeIs(self::SETUP_ROUTES)) {
            return redirect()->route('admin.account');
        }

        if (! $staff->last_seen_at || $staff->last_seen_at->lt(now()->subMinute())) {
            $staff->timestamps = false;
            $staff->forceFill(['last_seen_at' => now()])->save();
            $staff->timestamps = true;
        }

        return $next($request);
    }

    private function leave(Request $request, string $message): Response
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $response = redirect()->route('admin.login')->withErrors(['email' => $message]);

        return $request->expectsJson() && ! $request->inertia() ? response()->json(['left' => 0], 401) : $response;
    }
}
