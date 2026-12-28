<?php

namespace App\Support;

use App\Models\Customer;
use App\Notifications\VerifyEmail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Pengesahan e-mel pelanggan. Ia hanya peringatan: pelanggan yang belum mengesahkan e-mel masih boleh membayar dan
 * mengurus majlis, dan tiada apa-apa yang diminta selagi SMTP belum disambungkan.
 */
class EmailVerification
{
    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const LIMITED = 'limited';

    /** E-mel pengesahan yang dihantar kepada satu akaun setiap jam, walaupun alamatnya ditukar. */
    private const LIMIT = 5;

    public static function needed(Customer $customer): bool
    {
        return $customer->email && ! $customer->email_verified_at && Post::ready();
    }

    public static function send(Customer $customer): string
    {
        if (! RateLimiter::attempt("customer-verify:$customer->id", self::LIMIT, fn () => true, 60 * 60)) {
            return self::LIMITED;
        }

        $sent = Post::send($customer, new VerifyEmail);
        $customer->forceFill(['verification_sent_at' => $sent ? now() : null])->save();

        return $sent ? self::SENT : self::FAILED;
    }

    /**
     * Hantar selepas halaman dipaparkan, supaya pelayan e-mel yang perlahan tidak menahan pendaftaran.
     */
    public static function sendLater(Customer $customer): void
    {
        if (self::needed($customer)) {
            defer(fn () => self::send($customer));
        }
    }
}
