<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * Peraturan kata laluan staf daripada Settings, tab Security. Hanya untuk kata laluan baharu.
 */
class StaffPassword
{
    public static function rule(): Password
    {
        $rule = Password::min(config('admin.security.password_min'));

        if (config('admin.security.password_mixed')) {
            $rule->mixedCase();
        }

        if (config('admin.security.password_numbers')) {
            $rule->numbers();
        }

        if (config('admin.security.password_symbols')) {
            $rule->symbols();
        }

        return $rule;
    }

    /**
     * Untuk petunjuk di bawah medan kata laluan.
     *
     * @return array{min: int, needs: array<int, string>}
     */
    public static function facts(): array
    {
        return [
            'min' => config('admin.security.password_min'),
            'needs' => array_values(array_filter(['mixed', 'numbers', 'symbols'], fn (string $need) => config("admin.security.password_$need"))),
        ];
    }
}
