<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Totp;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Pengesahan dua langkah bagi akaun staf sendiri, dalam My account.
 */
class TwoFactorController extends Controller
{
    /** Kunci baharu menunggu dalam sesi, dan hanya disimpan pada akaun selepas kod pertamanya betul. */
    public const SETUP = 'staff_2fa_setup';

    public function store(Request $request): RedirectResponse
    {
        $this->confirmPassword($request);
        abort_if($request->user('staff')->hasTwoFactor(), 409);

        $request->session()->put(self::SETUP, Crypt::encryptString(Totp::secret()));

        return back();
    }

    public function confirm(Request $request): RedirectResponse
    {
        $staff = $request->user('staff');
        $setup = $request->session()->get(self::SETUP);
        abort_if(! $setup || $staff->hasTwoFactor(), 409);

        $code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        $secret = Crypt::decryptString($setup);
        $step = Totp::match($secret, (string) preg_replace('/\D/', '', $code));

        if ($step === null) {
            throw ValidationException::withMessages(['code' => __('admin.two_factor.wrong_setup')]);
        }

        $codes = TwoFactor::enable($staff, $secret, $step);
        $request->session()->forget(self::SETUP);
        Audit::security('two_factor_on');

        Inertia::flash('codes', $codes);

        return back();
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SETUP);

        return back();
    }

    public function codes(Request $request): RedirectResponse
    {
        $this->confirmPassword($request);
        $staff = $request->user('staff');
        abort_unless($staff->hasTwoFactor(), 409);

        Inertia::flash('codes', TwoFactor::newCodes($staff));
        Audit::security('two_factor_codes');

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_if(config('admin.security.require_two_factor'), 403);
        $this->confirmPassword($request);

        TwoFactor::disable($request->user('staff'));
        Audit::security('two_factor_off', status: 'bad');

        Inertia::flash('done', 'two_factor_off');

        return back();
    }

    private function confirmPassword(Request $request): void
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password:staff']]);
    }
}
