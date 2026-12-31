<?php

namespace App\Support;

use App\Models\Event;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Nama yang ditaip pada kamera tetamu. Satu nama untuk satu telefon dalam satu acara, supaya gambar dua tetamu tidak tertukar.
 */
class GuestName
{
    /** Nama ditempah untuk telefon ini walaupun gambarnya belum tiba. Selepas itu, gambarnya sendiri yang memegang nama. */
    private const DAYS = 3;

    /**
     * Tempah nama untuk satu telefon. False bermaksud tetamu lain sudah memakainya.
     */
    public static function claim(Event $event, string $name, string $device): bool
    {
        $name = self::plain($name);
        $device = Album::device($device);
        $holders = $event->media()->whereNotNull('guest')->whereNotNull('device')->distinct()->get(['guest', 'device'])
            ->filter(fn ($media) => self::plain($media->guest) === $name)->pluck('device');

        // Telefon yang sudah menghantar gambar dengan nama ini sentiasa boleh memakainya semula.
        if (! $holders->contains($device)) {
            $key = self::key($event, 'nama', $name);

            // Cache::add hanya berjaya untuk seorang, walaupun dua tetamu menaip nama yang sama serentak.
            if ($holders->isNotEmpty() || (! Cache::add($key, $device, now()->addDays(self::DAYS)) && Cache::get($key) !== $device)) {
                return false;
            }
        }

        self::release($event, $name, $device);

        return true;
    }

    /**
     * Tetamu yang membetulkan namanya melepaskan nama yang ditempah sebelum ini.
     */
    private static function release(Event $event, string $name, string $device): void
    {
        $mine = self::key($event, 'telefon', $device);
        $new = self::key($event, 'nama', $name);
        $old = Cache::get($mine);

        if ($old && $old !== $new && Cache::get($old) === $device) {
            Cache::forget($old);
        }

        Cache::put($mine, $new, now()->addDays(self::DAYS));
    }

    /** Huruf besar dan jarak tambahan tidak menjadikannya nama yang lain. */
    private static function plain(string $name): string
    {
        return Str::lower(Str::squish($name));
    }

    private static function key(Event $event, string $what, string $value): string
    {
        return "tetamu-$what:$event->id:".hash('sha256', $value);
    }
}
