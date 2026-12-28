<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\QrSvg;
use App\Support\StaffPassword;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function edit(Request $request): Response
    {
        $staff = $request->user('staff');

        return Inertia::render('Account', [
            'rule' => StaffPassword::facts(),
            'twoFactor' => [
                'on' => $staff->hasTwoFactor(),
                'required' => config('admin.security.require_two_factor'),
                'codesLeft' => count($staff->recovery_codes ?? []),
                'setup' => $staff->hasTwoFactor() ? null : $this->setup($request),
            ],
        ]);
    }

    /**
     * @return array{secret: string, qr: array{size: int, path: string}}|null
     */
    private function setup(Request $request): ?array
    {
        if (! $setup = $request->session()->get(TwoFactorController::SETUP)) {
            return null;
        }

        $secret = Crypt::decryptString($setup);

        return ['secret' => $secret, 'qr' => QrSvg::make(Totp::uri($secret, $request->user('staff')->email, config('site.name')))];
    }

    public function update(Request $request): RedirectResponse
    {
        $staff = $request->user('staff');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'locale' => ['required', Rule::in(array_keys(config('admin.locales')))],
        ]);

        $old = $staff->name;
        $staff->update($data);

        if ($old !== $staff->name) {
            Audit::activity('staff_updated', $staff->name, [['field' => 'name', 'old' => $old, 'new' => $staff->name]]);
        }

        Inertia::flash('done', 'saved');

        return back();
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:staff'],
            'password' => ['required', 'confirmed', 'different:current_password', StaffPassword::rule(), 'max:72'],
        ]);

        // Middleware auth.session mengeluarkan semua peranti lain apabila kata laluan berubah.
        $request->user('staff')->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        $request->session()->regenerate();
        Audit::security('password_changed');

        Inertia::flash('done', 'password');

        return back();
    }
}
