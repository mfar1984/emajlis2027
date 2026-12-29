<?php

namespace App\Support;

use App\Models\Event;
use App\Notifications\AlbumEnding;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Penghujung sebuah album. Gambar yang dipadam tidak boleh dipulihkan, jadi ia hanya dipadam selepas tuan rumah menerima
 * dua e-mel dan tarikh yang ditulis dalam e-mel itu sudah berlalu. E-mel yang gagal dihantar menangguhkan pemadaman.
 *
 * Tarikh yang dijanjikan dibuang oleh model Event apabila tarikh majlis atau tempoh album berubah, dan semuanya bermula semula.
 */
class AlbumLife
{
    /** Hari sebelum album tamat apabila e-mel pertama dihantar. */
    public const NOTICE = 14;

    /** Hari paling sedikit antara e-mel terakhir dengan pemadaman. */
    public const LAST = 7;

    /** E-mel yang gagal sebelum pusingan ini berhenti mencuba, contohnya apabila pelayan e-mel tidak menjawab. */
    private const FAILURES = 5;

    public const PROMISE = ['album_kept_until' => null, 'album_warned_at' => null, 'album_last_warned_at' => null];

    /**
     * Hari terakhir gambar disimpan seperti yang diberitahu kepada tuan rumah, atau null jika tiada pemadaman dijadualkan.
     */
    public static function keptUntil(Event $event): ?CarbonImmutable
    {
        return self::applies($event) && $event->album_kept_until ? self::day($event->album_kept_until) : null;
    }

    /**
     * Album ini akan dipadam suatu hari nanti.
     */
    public static function applies(Event $event): bool
    {
        return config('site.album.delete') && ! $event->album_keep && $event->albumUntil() !== null;
    }

    /**
     * Album sudah tamat atau hampir tamat, jadi tuan rumah patut tahu.
     */
    public static function near(Event $event): bool
    {
        return self::applies($event) && self::today()->gte($event->albumUntil()->startOfDay()->subDays(self::NOTICE));
    }

    /**
     * Sebab tuan rumah tidak dapat diberi amaran atau tidak dapat memuat turun gambarnya. Selagi ada sebab, tiada apa-apa dipadam.
     *
     * @return 'mail'|'email'|'unverified'|'blocked'|null
     */
    public static function obstacle(Event $event): ?string
    {
        return match (true) {
            $event->customer->blocked_at !== null => 'blocked',
            ! $event->customer->email => 'email',
            // Alamat yang tersalah taip menerima amaran tanpa tuan rumah mengetahuinya.
            ! $event->customer->email_verified_at => 'unverified',
            ! Post::ready() => 'mail',
            default => null,
        };
    }

    /**
     * Hantar amaran yang sudah sampai masanya dan padam album yang sudah cukup tempohnya. Kerja yang belum siap disambung pada pusingan seterusnya.
     *
     * @return array{warned: int, deleted: int}
     */
    public static function run(int $seconds = 600): array
    {
        // Dua pusingan serentak akan menghantar e-mel yang sama dua kali.
        return Cache::lock('album-expire', $seconds + 300)->get(fn () => self::work($seconds)) ?: ['warned' => 0, 'deleted' => 0];
    }

    /**
     * @return array{warned: int, deleted: int}
     */
    private static function work(int $seconds): array
    {
        $done = ['warned' => 0, 'deleted' => 0];
        $failed = 0;
        $stop = now()->addSeconds($seconds);

        if (! config('site.album.delete')) {
            return $done;
        }

        // Susunan rawak, supaya alamat e-mel yang sentiasa gagal tidak menghalang album lain setiap kali.
        foreach (self::ending()->pluck('id')->shuffle() as $id) {
            $event = Event::query()->with('customer')->find($id);

            if (now()->gte($stop)) {
                break;
            }

            if (! $event) {
                continue;
            }

            if (self::due($event)) {
                $done['deleted'] += self::empty($event, $stop);
            } elseif ($failed < self::FAILURES && $warning = self::warning($event)) {
                self::warn($event, ...$warning) ? $done['warned']++ : $failed++;
            }
        }

        return $done;
    }

    /**
     * Bilangan album yang sudah tamat tetapi tuan rumahnya belum dapat diberi amaran.
     */
    public static function waiting(): int
    {
        return self::ending()->whereNull('album_last_warned_at')->with('customer')->get()
            ->filter(fn (Event $event) => self::near($event) && $event->albumUntil()->isPast() && self::obstacle($event) !== null
                && (! ($kept = self::keptUntil($event)) || self::today()->gte($kept->subDays(self::LAST))))->count();
    }

    /**
     * Pemadaman dimatikan: tarikh yang pernah dijanjikan tidak lagi sah, walaupun ia dihidupkan semula kemudian.
     */
    public static function forget(): void
    {
        Event::query()->whereNotNull('album_kept_until')->update(self::PROMISE);
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::today(config('admin.timezone'));
    }

    /**
     * Majlis yang ada gambar dan mungkin sudah hampir ke penghujung albumnya.
     */
    private static function ending(): Builder
    {
        return Event::query()->where('album_days', '>', 0)->where('album_keep', false)->where('starts_at', '<', now()->addDays(self::NOTICE))->whereHas('media');
    }

    /**
     * E-mel yang patut dihantar hari ini, bersama tarikh yang dijanjikan di dalamnya. Amaran yang lewat menolak tarikh itu ke hadapan.
     *
     * @return array{until: CarbonImmutable, last: bool}|null
     */
    private static function warning(Event $event): ?array
    {
        if (! self::near($event) || self::obstacle($event)) {
            return null;
        }

        $kept = self::keptUntil($event);

        if (! $kept) {
            return ['until' => self::today()->max($event->albumUntil()->startOfDay())->addDays(config('site.album.grace')), 'last' => false];
        }

        return ! $event->album_last_warned_at && self::today()->gte($kept->subDays(self::LAST))
            ? ['until' => $kept->max(self::today()->addDays(self::LAST)), 'last' => true]
            : null;
    }

    private static function warn(Event $event, CarbonImmutable $until, bool $last): bool
    {
        $end = $event->albumUntil();

        if (! Post::send($event->customer, new AlbumEnding($event, $until, $last))) {
            return false;
        }

        // Tarikh majlis mungkin diubah semasa e-mel dihantar. Janji itu tidak lagi benar, jadi ia tidak disimpan.
        if ($event->refresh()->albumUntil()?->equalTo($end) && self::applies($event)) {
            $event->forceFill(['album_kept_until' => $until->toDateString(), $last ? 'album_last_warned_at' : 'album_warned_at' => now()])->save();
        }

        Audit::activity($last ? 'event_album_last_warned' : 'event_album_warned', $event->name, [['field' => 'album_kept_until', 'old' => null, 'new' => $until->toDateString()]]);

        return true;
    }

    /**
     * Kedua-dua amaran sudah dihantar dan tarikh yang dijanjikan sudah berlalu.
     */
    private static function due(Event $event): bool
    {
        $kept = self::keptUntil($event);

        return $kept && $event->album_warned_at && $event->album_last_warned_at && in_array(self::obstacle($event), [null, 'mail'], true)
            && self::today()->gt($kept) && self::today()->gt($event->albumUntil()->startOfDay())
            && self::today()->gte(CarbonImmutable::parse($event->album_last_warned_at)->setTimezone(config('admin.timezone'))->startOfDay()->addDays(self::LAST));
    }

    /**
     * Padam satu demi satu. Album dibaca semula sebelum setiap fail, supaya staf masih boleh menghentikannya.
     */
    private static function empty(Event $event, CarbonImmutable|\DateTimeInterface $stop): int
    {
        $before = $event->media()->count();
        // Dicatat dahulu, supaya album yang kosong tetap ditanda walaupun proses ini terhenti di tengah jalan.
        $event->forceFill(['album_deleted_at' => now()])->save();

        while (now()->lt($stop) && ($event = Event::query()->with('customer')->find($event->id)) && self::due($event)) {
            $media = $event->media()->orderBy('id')->first();

            if (! $media) {
                // Nama pemenang cabutan tidak disimpan lebih lama daripada gambarnya.
                $event->draws()->delete();
                $event->forceFill(self::PROMISE)->save();
                break;
            }

            $media->delete();
        }

        $left = $event?->media()->count() ?? 0;

        if ($event && $left < $before) {
            Audit::activity('event_album_deleted', $event->name, [['field' => 'album_files', 'old' => $before, 'new' => $left]]);
        }

        return $before - $left;
    }

    private static function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10), config('admin.timezone'));
    }
}
