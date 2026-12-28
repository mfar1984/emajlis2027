<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureStaffIsActive;
use App\Models\Staff;
use App\Support\Audit;
use App\Support\Firewall;
use App\Support\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SessionController extends Controller
{
    // Had kedua untuk satu alamat IP yang mencuba banyak e-mel.
    private const ATTEMPTS_PER_IP = 30;

    private const IP_LOCK_SECONDS = 60 * 60;

    // Had kedua untuk kod 2FA satu akaun, daripada mana-mana IP.
    private const CODES_PER_STAFF = 50;

    public function create(): Response
    {
        return Inertia::render('Login', ['mayRemember' => ! config('admin.security.idle_minutes')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $email = Str::lower($credentials['email']);
        $limits = [
            'staff-login:'.sha1($email.'|'.$request->ip()) => $this->limit(),
            'staff-login-ip:'.sha1((string) $request->ip()) => [self::ATTEMPTS_PER_IP, self::IP_LOCK_SECONDS],
        ];
        $this->stopIfLocked($limits, 'email');

        $suspended = false;
        $needsCode = null;
        // Log keluar automatik tidak bermakna jika pelayar boleh masuk semula sendiri.
        $remember = $request->boolean('remember') && ! config('admin.security.idle_minutes');

        $signedIn = Auth::guard('staff')->attemptWhen(
            ['email' => $email, 'password' => $credentials['password']],
            function (Staff $staff) use (&$suspended, &$needsCode) {
                $suspended = ! $staff->isActive();
                $needsCode = ! $suspended && $staff->hasTwoFactor() ? $staff : null;

                return ! $suspended && ! $needsCode;
            },
            $remember,
        );

        if ($needsCode) {
            RateLimiter::clear(array_key_first($limits));
            TwoFactor::ask($request, $needsCode, $remember);

            return redirect()->route('admin.login.code');
        }

        if (! $signedIn) {
            Audit::security($suspended ? 'login_suspended' : 'login_failed', $email, status: 'bad');

            $this->countFailure($limits, 'email', $email);

            throw ValidationException::withMessages(['email' => __($suspended ? 'admin.login.suspended' : 'admin.login.failed')]);
        }

        RateLimiter::clear(array_key_first($limits));
        $request->session()->regenerate();
        Audit::security('login');

        return redirect()->intended(route('admin.overview'));
    }

    /**
     * Langkah kedua: kod daripada aplikasi pengesah, atau kod pemulihan.
     */
    public function code(Request $request): Response|RedirectResponse
    {
        $pending = TwoFactor::pending($request);

        return $pending ? Inertia::render('LoginCode', ['email' => $pending['staff']->email]) : redirect()->route('admin.login');
    }

    public function verify(Request $request): RedirectResponse
    {
        if (! $pending = TwoFactor::pending($request)) {
            return redirect()->route('admin.login')->withErrors(['email' => __('admin.login.start_again')]);
        }

        $code = $request->validate(['code' => ['required', 'string', 'max:40']])['code'];
        $staff = $pending['staff'];
        $limits = [
            'staff-code:'.$staff->id.'|'.sha1((string) $request->ip()) => $this->limit(),
            'staff-code-all:'.$staff->id => [self::CODES_PER_STAFF, self::IP_LOCK_SECONDS],
        ];
        $this->stopIfLocked($limits, 'code');

        if (! $used = TwoFactor::use($staff, $code)) {
            Audit::security('login_code_failed', $staff->email, status: 'bad');
            $this->countFailure($limits, 'code', $staff->email);

            throw ValidationException::withMessages(['code' => __('admin.login.code_failed')]);
        }

        RateLimiter::clear(array_key_first($limits));
        TwoFactor::forgetPending($request);
        Auth::guard('staff')->login($staff->refresh(), $pending['remember']);
        $request->session()->regenerate();
        Audit::security($used === 'recovery' ? 'login_recovery' : 'login');

        return redirect()->intended(route('admin.overview'));
    }

    /**
     * Ditanya oleh halaman yang terbuka: baki saat sebelum log keluar automatik. EnsureStaffIsActive yang mengira masanya.
     */
    public function active(Request $request): JsonResponse
    {
        return response()->json(['left' => max(0, $request->session()->get(EnsureStaffIsActive::LAST_USED) + config('admin.security.idle_minutes') * 60 - now()->getTimestamp())]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Audit::security('logout');
        Auth::guard('staff')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return redirect()->route('admin.login');
    }

    public function language(Request $request): RedirectResponse
    {
        $locale = $request->validate(['locale' => ['required', Rule::in(array_keys(config('admin.locales')))]])['locale'];

        $request->session()->put('admin_locale', $locale);
        $request->user('staff')?->update(['locale' => $locale]);

        return back();
    }

    /**
     * Had yang ditetapkan dalam Settings, tab Security.
     *
     * @return array{int, int}
     */
    private function limit(): array
    {
        return [config('admin.security.login_attempts'), config('admin.security.lock_minutes') * 60];
    }

    /**
     * @param  array<string, array{int, int}>  $limits
     */
    private function stopIfLocked(array $limits, string $field): void
    {
        foreach ($limits as $key => [$attempts]) {
            if (RateLimiter::tooManyAttempts($key, $attempts)) {
                throw $this->locked($key, $field);
            }
        }
    }

    /**
     * @param  array<string, array{int, int}>  $limits
     */
    private function countFailure(array $limits, string $field, string $email): void
    {
        app(Firewall::class)->record(request(), Firewall::PASSWORD);
        $full = null;

        foreach ($limits as $key => [$attempts, $seconds]) {
            if (RateLimiter::hit($key, $seconds) >= $attempts) {
                $full ??= $key;
            }
        }

        if ($full) {
            Audit::security('login_locked', $email, status: 'bad');

            throw $this->locked($full, $field);
        }
    }

    private function locked(string $key, string $field): ValidationException
    {
        return ValidationException::withMessages([
            $field => __('admin.login.locked', ['minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))]),
        ])->status(429);
    }
}
