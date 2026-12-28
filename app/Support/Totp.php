<?php

namespace App\Support;

/**
 * Kod 6 digit daripada aplikasi pengesah (RFC 6238: SHA-1, 30 saat), seperti Google Authenticator.
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIOD = 30;

    /** Jam telefon boleh lari sedikit: kod sebelum dan selepas turut diterima. */
    private const DRIFT = 1;

    public static function secret(): string
    {
        // 32 aksara base32 = 160 bit, seperti yang disyorkan oleh RFC 4226.
        return implode('', array_map(fn () => self::ALPHABET[random_int(0, 31)], range(1, 32)));
    }

    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode("$issuer:$account").'?'.http_build_query(['secret' => $secret, 'issuer' => $issuer], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Tempoh masa bagi kod yang betul, atau null jika kod salah.
     */
    public static function match(string $secret, string $code): ?int
    {
        $now = intdiv(now()->getTimestamp(), self::PERIOD);

        for ($step = $now - self::DRIFT; $step <= $now + self::DRIFT; $step++) {
            if (hash_equals(self::at($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public static function at(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::decode($secret), true);
        $offset = ord($hash[19]) & 0xF;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    private static function decode(string $secret): string
    {
        $bits = implode('', array_map(fn (string $letter) => str_pad(decbin((int) strpos(self::ALPHABET, $letter)), 5, '0', STR_PAD_LEFT), str_split($secret)));

        return implode('', array_map(fn (string $byte) => chr((int) bindec($byte)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
    }
}
