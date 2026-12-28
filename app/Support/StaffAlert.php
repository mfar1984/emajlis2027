<?php

namespace App\Support;

use App\Models\Staff;
use App\Notifications\SecurityAlert;
use Illuminate\Database\Eloquent\Builder;

/**
 * E-mel amaran kepada setiap Administrator yang aktif.
 */
class StaffAlert
{
    /**
     * @param  array<string, string|int>  $values  Untuk teks admin.mail.alerts.$kind
     */
    public static function send(string $kind, array $values, string $path): void
    {
        Staff::query()->where('status', Staff::ACTIVE)->whereHas('role', fn (Builder $role) => $role->where('is_administrator', true))->get()
            ->each(fn (Staff $staff) => Post::send($staff, (new SecurityAlert($kind, $values, $path))->locale($staff->locale ?? config('admin.default_locale'))));
    }

    /**
     * Selepas halaman dijawab, supaya staf atau penyerang tidak menunggu pelayan e-mel.
     *
     * @param  array<string, string|int>  $values
     */
    public static function later(string $kind, array $values, string $path): void
    {
        defer(fn () => self::send($kind, $values, $path))->always();
    }
}
