<?php

namespace App\Support;

use App\Models\Event;
use Closure;

/**
 * Frame acara pada gambar yang dikongsi atau disimpan oleh tetamu. Ia dilukis dalam telefon, lihat resources/js/kamera/kongsi.js.
 */
class ShareFrame
{
    /** Reka bentuk frame yang boleh dipilih oleh tuan rumah. Rupanya dalam STYLES, resources/js/kamera/kongsi.js. */
    public const STYLES = ['polaroid', 'penuh', 'emas', 'filem'];

    private const TEXT = ['error', 'saved'];

    /**
     * Null bermaksud tuan rumah menutupnya.
     *
     * @param  ?Closure(string): string  $logo  Alamat logo daripada idnya
     * @return ?array{name: string, line: string, style: string, logos: list<string>, site: string, file: string, text: array<string, string>}
     */
    public static function of(Event $event, ?Closure $logo = null): ?array
    {
        if (! $event->photo_share) {
            return null;
        }

        $logo ??= fn (string $id) => route('kad.logo', [$event->slug, $id]);

        return [
            'name' => $event->name,
            'line' => implode('  ·  ', array_filter([$event->typeName(), $event->localStart()?->locale(app()->getLocale())->isoFormat('LL')])),
            'style' => $event->photo_frame,
            'logos' => array_map($logo, self::logos($event)),
            'site' => 'emajlis.my',
            'file' => str($event->name)->slug()->limit(40, '')->toString() ?: 'gambar',
            'text' => array_combine(self::TEXT, array_map(fn (string $key) => __("kongsi.$key"), self::TEXT)),
        ];
    }

    /**
     * Logo yang sama seperti pada skrin dewan. Tanpa skrin dewan, tuan rumah tidak boleh menguruskannya, jadi ia tidak dipakai.
     *
     * @return list<string>
     */
    public static function logos(Event $event): array
    {
        return $event->hall_display ? array_column(ScreenDecor::of($event)['logos'], 'id') : [];
    }
}
