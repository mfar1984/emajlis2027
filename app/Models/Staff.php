<?php

namespace App\Models;

use Database\Factories\StaffFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Table('staff')]
#[Fillable(['name', 'email', 'locale'])]
#[Hidden(['password', 'remember_token', 'invite_token', 'two_factor_secret', 'recovery_codes'])]
class Staff extends Authenticatable
{
    /** @use HasFactory<StaffFactory> */
    use HasFactory, Notifiable;

    public const INVITED = 'invited';

    public const ACTIVE = 'active';

    public const SUSPENDED = 'suspended';

    protected $attributes = ['status' => self::INVITED];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'invite_expires_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'recovery_codes' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_secret !== null;
    }

    public function isAdministrator(): bool
    {
        return $this->role->is_administrator;
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, $this->role->granted(), true);
    }

    /**
     * Staf hanya boleh memberi kebenaran yang mereka sendiri ada, supaya tiada siapa boleh menaikkan kuasa sendiri.
     *
     * @param  array<int, string>  $permissions
     */
    public function mayGrant(array $permissions): bool
    {
        return $this->isAdministrator() || array_diff($permissions, $this->role->granted()) === [];
    }

    public function mayManageRole(Role $role): bool
    {
        return $this->isAdministrator() || (! $role->is_administrator && $this->mayGrant($role->granted()));
    }

    public function mayManage(self $other): bool
    {
        return ! $this->is($other) && $this->mayManageRole($other->role);
    }

    /**
     * Pautan sekali guna untuk menetapkan kata laluan. Hanya cincangannya disimpan.
     */
    public function issueLink(): string
    {
        $token = Str::random(64);

        $this->invite_token = hash('sha256', $token);
        $this->invite_expires_at = now()->addDays(config('admin.invitation_days'));
        $this->save();

        return route('admin.invitation', $token);
    }

    public static function findByLink(string $token): ?self
    {
        return self::query()
            ->where('invite_token', hash('sha256', $token))
            ->where('invite_expires_at', '>', now())
            ->where('status', '!=', self::SUSPENDED)
            ->first();
    }
}
