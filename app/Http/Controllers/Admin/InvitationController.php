<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Staff;
use App\Support\Audit;
use App\Support\StaffPassword;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pautan jemputan staf baru. Pautan yang sama digunakan untuk menetapkan semula kata laluan.
 */
class InvitationController extends Controller
{
    public function show(string $token): Response
    {
        $staff = Staff::findByLink($token);

        return Inertia::render('Invitation', [
            'token' => $token,
            'rule' => StaffPassword::facts(),
            'staff' => $staff ? ['name' => $staff->name, 'email' => $staff->email, 'isNew' => $staff->status === Staff::INVITED] : null,
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $staff = Staff::findByLink($token);

        if (! $staff) {
            return redirect()->route('admin.invitation', $token);
        }

        $data = $request->validate(['password' => ['required', 'confirmed', StaffPassword::rule(), 'max:72']]);
        $isNew = $staff->status === Staff::INVITED;

        $staff->forceFill([
            'password' => $data['password'],
            'status' => Staff::ACTIVE,
            'invite_token' => null,
            'invite_expires_at' => null,
            'remember_token' => Str::random(60),
        ])->save();

        // Pautan hanya menggantikan kata laluan, bukan langkah kedua.
        if ($staff->hasTwoFactor()) {
            Audit::security('password_reset', staff: $staff);
            TwoFactor::ask($request, $staff);

            return redirect()->route('admin.login.code');
        }

        Auth::guard('staff')->login($staff);
        $request->session()->regenerate();
        Audit::security($isNew ? 'invitation_accepted' : 'password_reset');

        return redirect()->route('admin.overview');
    }
}
