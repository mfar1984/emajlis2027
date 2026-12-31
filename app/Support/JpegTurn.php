<?php

namespace App\Support;

use RuntimeException;

/**
 * Pusing gambar JPEG 90° ikut arah jam dengan mengubah tanda orientasinya sahaja. Data gambar tidak disentuh,
 * jadi mutunya kekal dan empat kali pusingan memulangkan fail yang sama bait demi bait.
 */
class JpegTurn
{
    /** Orientasi EXIF selepas satu pusingan lagi. */
    private const NEXT = [1 => 6, 6 => 3, 3 => 8, 8 => 1];

    /** EXIF paling kecil: satu medan sahaja, iaitu orientasi. Nombornya berada selepas teks ini. */
    private const EXIF = "Exif\0\0MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0";

    public static function right(string $jpeg): string
    {
        if (! str_starts_with($jpeg, "\xFF\xD8")) {
            throw new RuntimeException('Fail ini bukan JPEG');
        }

        // EXIF diletakkan selepas pengepala JFIF, iaitu segmen pertama yang ditulis oleh GD.
        $at = substr($jpeg, 2, 2) === "\xFF\xE0" ? 4 + self::length($jpeg, 4) : 2;
        $now = 1;
        $rest = $at;

        if (substr($jpeg, $at, 2) === "\xFF\xE1" && substr($jpeg, $at + 4, strlen(self::EXIF)) === self::EXIF) {
            $now = ord($jpeg[$at + 4 + strlen(self::EXIF)]);
            $rest = $at + 2 + self::length($jpeg, $at + 2);
        }

        $next = self::NEXT[$now] ?? 1;
        $exif = self::EXIF.chr($next)."\0\0\0\0\0\0";

        return substr($jpeg, 0, $at).($next === 1 ? '' : "\xFF\xE1".pack('n', strlen($exif) + 2).$exif).substr($jpeg, $rest);
    }

    private static function length(string $jpeg, int $at): int
    {
        return unpack('n', $jpeg, $at)[1];
    }
}
