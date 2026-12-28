<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Kata laluan staf diminta sekali lagi sebelum kunci diubah, supaya komputer yang ditinggalkan terbuka tidak cukup untuk menukarnya.
 */
class ConfirmPassword
{
    public static function wanted(): bool
    {
        return (bool) config('admin.keys.confirm_password');
    }

    public static function check(Request $request): void
    {
        if (self::wanted()) {
            $request->validate(['current_password' => ['required', 'string', 'current_password:staff']]);
        }
    }
}
