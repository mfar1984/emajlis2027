<?php

namespace App\Support;

use App\Models\Staff;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pengesahan dua langkah bagi staf: aplikasi pengesah, dan kod pemulihan jika telefon hilang.
 */
class TwoFactor
{
    public const CODES = 8;

    /** Tanpa aksara yang mudah tersilap baca, seperti 0 dan o. */
    private const LETTERS = 'abcdefghjkmnpqrstuvwxyz23456789';

    private const PENDING = 'staff_code';

    private const PENDING_MINUTES = 10;

    /**
     * Hidupkan dan pulangkan kod pemulihan, yang hanya dipaparkan sekali.
     *
     * @return array<int, string>
     */
    public static function enable(Staff $staff, string $secret, int $step): array
    {
        // Peranti lain yang menyimpan log masuk perlu masuk semula, kali ini dengan kod.
        $staff->forceFill(['two_factor_secret' => Crypt::encryptString($secret), 'two_factor_step' => $step, 'remember_token' => Str::random(60)]);

        return self::newCodes($staff);
    }

    /**
     * @return array<int, string>
     */
    public static function newCodes(Staff $staff): array
    {
        $letter = fn () => self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        $codes = array_map(fn () => implode('-', str_split(implode('', array_map($letter, range(1, 12))), 4)), range(1, self::CODES));

        $staff->forceFill(['recovery_codes' => array_map(self::hash(...), $codes)])->save();

        return $codes;
    }

    public static function disable(Staff $staff): void
    {
        $staff->forceFill(['two_factor_secret' => null, 'recovery_codes' => null, 'two_factor_step' => null])->save();
    }

    /**
     * Semak kod aplikasi atau kod pemulihan. Kedua-duanya hanya boleh digunakan sekali.
     *
     * @return 'app'|'recovery'|null
     */
    public static function use(Staff $staff, string $code): ?string
    {
        $code = Str::lower((string) preg_replace('/[^A-Za-z0-9]/', '', $code));

        return DB::transaction(function () use ($staff, $code) {
            // Dikunci supaya dua permintaan serentak tidak memakai kod yang sama.
            $fresh = Staff::query()->lockForUpdate()->find($staff->id);

            if (! $fresh?->hasTwoFactor()) {
                return null;
            }

            if (preg_match('/^\d{6}$/', $code)) {
                $step = self::step($fresh, $code);

                if ($step === null || $step <= (int) $fresh->two_factor_step) {
                    return null;
                }

                $fresh->forceFill(['two_factor_step' => $step])->save();

                return 'app';
            }

            $left = array_values(array_diff($fresh->recovery_codes ?? [], [self::hash($code)]));

            if (count($left) === count($fresh->recovery_codes ?? [])) {
                return null;
            }

            $fresh->forceFill(['recovery_codes' => $left])->save();

            return 'recovery';
        });
    }

    /**
     * Kata laluan sudah betul, tetapi staf belum dianggap log masuk sehingga kodnya disemak.
     */
    public static function ask(Request $request, Staff $staff, bool $remember = false): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::PENDING, ['id' => $staff->id, 'remember' => $remember, 'password' => sha1((string) $staff->password), 'until' => now()->addMinutes(self::PENDING_MINUTES)->getTimestamp()]);
    }

    /**
     * @return array{staff: Staff, remember: bool}|null
     */
    public static function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING);
        $staff = $pending && $pending['until'] > now()->getTimestamp() ? Staff::query()->find($pending['id']) : null;

        // Digantung, kata laluan ditukar atau 2FA ditetapkan semula sementara menunggu: mula semula dari kata laluan.
        if (! $staff?->isActive() || ! $staff->hasTwoFactor() || ! hash_equals($pending['password'], sha1((string) $staff->password))) {
            $request->session()->forget(self::PENDING);

            return null;
        }

        return ['staff' => $staff, 'remember' => $pending['remember']];
    }

    public static function forgetPending(Request $request): void
    {
        $request->session()->forget(self::PENDING);
    }

    private static function step(Staff $staff, string $code): ?int
    {
        try {
            return Totp::match(Crypt::decryptString($staff->two_factor_secret), $code);
        } catch (DecryptException $error) {
            // APP_KEY telah bertukar. Kod pemulihan masih boleh digunakan, begitu juga php artisan admin:reset-2fa.
            report($error);

            return null;
        }
    }

    private static function hash(string $code): string
    {
        return hash('sha256', str_replace('-', '', $code));
    }
}
