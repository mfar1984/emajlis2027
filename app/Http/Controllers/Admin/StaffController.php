<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Staff;
use App\Notifications\StaffLink;
use App\Support\Audit;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class StaffController extends Controller
{
    private const TABS = [Staff::ACTIVE, Staff::INVITED, Staff::SUSPENDED];

    public function index(Request $request): Response
    {
        $me = $request->user('staff');
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : Staff::ACTIVE;

        return Inertia::render('Staff', [
            'tab' => $tab,
            'counts' => array_replace(array_fill_keys(self::TABS, 0), Staff::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all()),
            'staff' => Staff::query()->with('role')->where('status', $tab)->orderBy('name')->get()->map(fn (Staff $staff) => [
                'id' => $staff->id,
                'name' => $staff->name,
                'email' => $staff->email,
                'role' => $staff->role->name,
                'roleId' => $staff->role_id,
                'status' => $staff->status,
                'seen' => $staff->last_seen_at?->toIso8601String(),
                'expires' => $staff->status === Staff::INVITED ? $staff->invite_expires_at?->toIso8601String() : null,
                'twoFactor' => $staff->hasTwoFactor(),
                'isMe' => $staff->is($me),
                'manageable' => $me->mayManage($staff),
            ]),
            'roles' => Role::query()->orderByDesc('is_administrator')->orderBy('name')->get()
                ->filter(fn (Role $role) => $me->mayManageRole($role))
                ->map(fn (Role $role) => ['id' => $role->id, 'name' => $role->name])
                ->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $role = $this->grantableRole($request, $data['role_id']);

        $staff = new Staff(['name' => $data['name'], 'email' => $data['email']]);
        $staff->role()->associate($role);
        $staff->save();

        Audit::activity('staff_invited', $staff->name, [['field' => 'role', 'old' => null, 'new' => $role->name]]);

        return $this->sendLink($staff, to_route('admin.users', ['tab' => Staff::INVITED]));
    }

    public function update(Request $request, Staff $staff): RedirectResponse
    {
        $this->authorizeManage($request, $staff);
        $data = $this->validated($request, $staff);
        $role = $this->grantableRole($request, $data['role_id']);
        $old = ['name' => $staff->name, 'email' => $staff->email];
        $oldRole = $staff->role;

        DB::transaction(function () use ($staff, $role, $data) {
            if (! $role->is_administrator) {
                $this->keepOneAdministrator($staff, 'role_id');
            }

            $staff->fill(['name' => $data['name'], 'email' => $data['email']]);
            $staff->role()->associate($role);
            $staff->save();
        });

        $changes = [];

        foreach ($old as $field => $value) {
            if ($value !== $staff->$field) {
                $changes[] = ['field' => $field, 'old' => $value, 'new' => $staff->$field];
            }
        }

        if ($changes) {
            Audit::activity('staff_updated', $staff->name, $changes);
        }

        if (! $oldRole->is($role)) {
            Audit::security('role_changed', $staff->name, [['field' => 'role', 'old' => $oldRole->name, 'new' => $role->name]]);
        }

        Inertia::flash('done', 'saved');

        return back();
    }

    public function suspend(Request $request, Staff $staff): RedirectResponse
    {
        $this->authorizeManage($request, $staff);

        DB::transaction(function () use ($staff) {
            $this->keepOneAdministrator($staff, 'staff');
            $staff->forceFill(['status' => Staff::SUSPENDED, 'invite_token' => null, 'remember_token' => Str::random(60)])->save();
        });

        Audit::security('staff_suspended', $staff->name, status: 'bad');

        Inertia::flash('done', 'suspended');

        return back();
    }

    public function activate(Request $request, Staff $staff): RedirectResponse
    {
        $this->authorizeManage($request, $staff);

        // Staf yang belum pernah menetapkan kata laluan kembali ke senarai jemputan.
        $staff->forceFill(['status' => $staff->password ? Staff::ACTIVE : Staff::INVITED])->save();
        Audit::security('staff_activated', $staff->name);

        Inertia::flash('done', 'activated');

        return back();
    }

    public function link(Request $request, Staff $staff): RedirectResponse
    {
        $this->authorizeManage($request, $staff);
        abort_if($staff->status === Staff::SUSPENDED, 403);

        Audit::security('link_created', $staff->name);

        return $this->sendLink($staff, back());
    }

    /**
     * Untuk staf yang kehilangan telefon dan kod pemulihannya.
     */
    public function resetTwoFactor(Request $request, Staff $staff): RedirectResponse
    {
        $this->authorizeManage($request, $staff);

        if ($staff->hasTwoFactor()) {
            TwoFactor::disable($staff);
            Audit::security('two_factor_reset', $staff->name, status: 'bad');
        }

        Inertia::flash('done', 'two_factor_reset');

        return back();
    }

    public function destroy(Request $request, Staff $staff): RedirectResponse
    {
        $this->authorizeManage($request, $staff);

        DB::transaction(function () use ($staff) {
            $this->keepOneAdministrator($staff, 'staff');
            $staff->delete();
        });

        Audit::activity('staff_deleted', $staff->name, [['field' => 'email', 'old' => $staff->email, 'new' => null]]);

        Inertia::flash('done', 'deleted');

        return back();
    }

    /**
     * @return array{name: string, email: string, role_id: int}
     */
    private function validated(Request $request, ?Staff $staff = null): array
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('staff')->ignore($staff)],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
        ]);
    }

    private function grantableRole(Request $request, int $id): Role
    {
        $role = Role::query()->findOrFail($id);
        abort_unless($request->user('staff')->mayManageRole($role), 403);

        return $role;
    }

    private function authorizeManage(Request $request, Staff $staff): void
    {
        abort_unless($request->user('staff')->mayManage($staff), 403);
    }

    /**
     * Mesti dipanggil dalam transaksi: baris Administrator dikunci supaya dua permintaan serentak tidak membuang yang terakhir.
     */
    private function keepOneAdministrator(Staff $staff, string $field): void
    {
        if (! $staff->isAdministrator() || ! $staff->isActive()) {
            return;
        }

        $active = Staff::query()->where('role_id', $staff->role_id)->where('status', Staff::ACTIVE)->lockForUpdate()->pluck('id');

        if ($active->count() <= 1) {
            throw ValidationException::withMessages([$field => __('admin.staff.last_administrator')]);
        }
    }

    /**
     * Pautan dipaparkan sekali kepada penjemput, dan dihantar melalui e-mel jika e-mel sudah disambungkan.
     */
    private function sendLink(Staff $staff, RedirectResponse $response): RedirectResponse
    {
        $url = $staff->issueLink();
        $sent = false;

        if (! in_array(config('mail.default'), ['log', 'array'], true)) {
            try {
                $staff->notify(new StaffLink($url, $staff->status === Staff::INVITED));
                $sent = true;
            } catch (Throwable $error) {
                report($error);
            }
        }

        Inertia::flash('link', ['url' => $url, 'name' => $staff->name, 'sent' => $sent, 'isNew' => $staff->status === Staff::INVITED]);

        return $response;
    }
}
