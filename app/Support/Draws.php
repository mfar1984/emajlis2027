<?php

namespace App\Support;

use App\Models\Event;
use App\Models\LuckyDraw;
use App\Models\Media;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * Cabutan bertuah di skrin dewan.
 *
 * Setiap telefon yang gambarnya boleh dipaparkan mendapat satu peluang, walau berapa banyak gambar yang dihantarnya.
 * Pemenang dipilih di pelayan, jadi skrin hanya memainkan animasi menuju kepada pemenang itu.
 */
class Draws
{
    /** Saat sebelum animasi bermula, supaya semua skrin yang bertanya setiap 4 saat bermula serentak. */
    public const LEAD = 5;

    /** Saat gambar berputar sebelum pemenang didedahkan. */
    public const SPIN = 7;

    /** Minit pemenang kekal di skrin jika tuan rumah terlupa menutupnya. */
    private const STAY = 10;

    /**
     * Gambar yang membawa peluang: yang boleh dipaparkan, daripada telefon yang belum menang.
     */
    private static function pool(Event $event): HasMany
    {
        return HallScreen::photos($event)->whereNotNull('device')->whereNotIn('device', $event->draws()->select('device'));
    }

    /** Berapa telefon yang masih boleh menang. */
    public static function left(Event $event): int
    {
        return self::pool($event)->distinct()->count('device');
    }

    /**
     * Pilih seorang pemenang, atau null jika tiada telefon yang tinggal.
     * Ketikan berganda atau dua pembantu serentak mendapat cabutan yang sedang berjalan, bukan pemenang kedua.
     */
    public static function pick(Event $event, ?string $prize): ?LuckyDraw
    {
        return Cache::lock("cabutan-$event->id", 20)->block(10, function () use ($event, $prize) {
            $last = $event->draws()->latest('id')->first();

            if ($last && self::wait($last) > 0) {
                return $last;
            }

            $devices = self::pool($event)->distinct()->orderBy('device')->pluck('device');

            if ($devices->isEmpty()) {
                return null;
            }

            $device = $devices[random_int(0, $devices->count() - 1)];
            /** @var Media $photo */
            $photo = self::pool($event)->where('device', $device)->latest('id')->first();
            self::close($event);

            return $event->draws()->create([
                'media_id' => $photo->id, 'device' => $device, 'table_label' => $photo->table_label, 'prize' => $prize,
                // Nama tidak wajib, dan tetamu mungkin menulisnya pada gambar lain sahaja.
                'guest' => $photo->guest ?? HallScreen::photos($event)->where('device', $device)->whereNotNull('guest')->latest('id')->value('guest'),
            ]);
        });
    }

    /** Skrin kembali kepada tayangan gambar. */
    public static function close(Event $event): void
    {
        $event->draws()->where('shown', true)->update(['shown' => false]);
    }

    /** Saat yang tinggal sebelum pemenang didedahkan di skrin. */
    public static function wait(LuckyDraw $draw): int
    {
        return max(0, (int) $draw->created_at->timestamp + self::LEAD + self::SPIN - now()->timestamp);
    }

    /**
     * Cabutan yang dipaparkan sekarang, untuk skrin dewan.
     *
     * @return array{id: int, at: int, spin: int, photo: ?int, name: ?string, table: ?string, prize: ?string}|null
     */
    public static function live(Event $event): ?array
    {
        $draw = $event->draws()->where('shown', true)->where('created_at', '>', now()->subMinutes(self::STAY))->latest('id')->first();

        return $draw ? [
            'id' => $draw->id, 'at' => ($draw->created_at->timestamp + self::LEAD) * 1000, 'spin' => self::SPIN * 1000,
            // Gambar yang disorok selepas cabutan tidak dipaparkan lagi.
            'photo' => $draw->media_id && HallScreen::photos($event)->whereKey($draw->media_id)->exists() ? $draw->media_id : null,
            'name' => $draw->guest, 'table' => $draw->table_label, 'prize' => $draw->prize,
        ] : null;
    }
}
