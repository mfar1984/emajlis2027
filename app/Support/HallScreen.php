<?php

namespace App\Support;

use App\Models\Event;
use App\Models\EventHelper;
use App\Models\Media;
use App\Models\Rsvp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * Skrin dewan: gambar dan ucapan mana yang boleh dipaparkan, dan alamat rahsia yang membukanya.
 *
 * Gambar yang disorok dalam album tidak pernah dipaparkan. Selain itu, 'on_screen' pada setiap gambar dan ucapan
 * menyimpan keputusan tuan rumah: null (belum diputuskan), true (tunjuk) atau false (jangan tunjuk).
 */
class HallScreen
{
    public const STATES = ['waiting', 'showing', 'off'];

    /** Gambar dan ucapan terbaharu yang berputar di skrin. */
    private const PHOTOS = 300;

    private const WISHES = 150;

    /** Huruf yang mudah dibezakan apabila alamat ditaip pada komputer dewan. */
    private const LETTERS = 'abcdefghjkmnpqrstuvwxyz23456789';

    /** Skrin bertanya setiap beberapa saat. Selepas tempoh ini tanpa berita, ia dianggap tertutup. */
    private const SEEN = 45;

    public static function url(Event $event): string
    {
        if (! $event->screen_token) {
            // Dua tab yang dibuka serentak mesti mendapat alamat yang sama.
            Event::query()->whereKey($event->id)->whereNull('screen_token')->update(['screen_token' => self::token()]);
            $event->refresh();
        }

        return route('skrin', $event->screen_token);
    }

    /**
     * Alamat lama terus berhenti berfungsi.
     */
    public static function renew(Event $event): void
    {
        $event->forceFill(['screen_token' => self::token(), 'screen_known_by' => null])->save();
    }

    /**
     * Alamat skrin dibuka tanpa log masuk, jadi pemilik diingatkan apabila seseorang yang pernah melihatnya hilang akses.
     * Ia tidak ditukar sendiri, kerana projektor di dewan mungkin sedang memakainya.
     */
    public static function lostBy(Event $event, EventHelper $helper): void
    {
        if ($helper->joined_at && $helper->may('screen') && $event->screen_token) {
            $event->forceFill(['screen_known_by' => $helper->name])->save();
        }
    }

    public static function seen(Event $event): void
    {
        Cache::put("skrin-dewan:$event->id", true, self::SEEN);
    }

    public static function isOn(Event $event): bool
    {
        return Cache::has("skrin-dewan:$event->id");
    }

    /**
     * @param  value-of<self::STATES>  $state
     */
    public static function photos(Event $event, string $state = 'showing'): HasMany
    {
        return self::in($event->media()->where('kind', 'photo'), $state, $event, 'hidden_at');
    }

    /**
     * Ucapan yang dimatikan pada kad tidak dipaparkan di mana-mana.
     *
     * @param  value-of<self::STATES>  $state
     */
    public static function wishes(Event $event, string $state = 'showing'): HasMany
    {
        return self::in($event->rsvps()->whereNotNull('wish')->when(! $event->wishes_on || ! $event->screen_wishes, fn ($wishes) => $wishes->whereRaw('1 = 0')), $state, $event);
    }

    /**
     * Apa yang dipaparkan sekarang, yang terbaharu dahulu. Tanpa tarikh, skrin tidak tahu bila ia patut ditutup,
     * jadi ia hanya memaparkan nama majlis dan kod QR.
     *
     * @return array{photos: list<array<string, mixed>>, wishes: list<array<string, mixed>>}
     */
    public static function feed(Event $event): array
    {
        if (! $event->starts_at) {
            return ['photos' => [], 'wishes' => []];
        }

        return [
            'photos' => self::photos($event)->latest('id')->limit(self::PHOTOS)->get(['id', 'guest', 'table_label'])
                ->map(fn (Media $photo) => ['id' => $photo->id, 'name' => $photo->guest, 'table' => $photo->table_label, 'url' => route('skrin.gambar', [$event->screen_token, $photo->id])])->all(),
            'wishes' => self::wishes($event)->latest('answered_at')->latest('id')->limit(self::WISHES)->get(['id', 'name', 'wish'])
                // Ucapan yang disunting ialah ucapan baharu bagi skrin.
                ->map(fn (Rsvp $rsvp) => ['id' => $rsvp->id.'-'.self::stamp($rsvp->wish), 'name' => $rsvp->name, 'text' => $rsvp->wish])->all(),
        ];
    }

    /**
     * Cap isi satu ucapan, supaya kelulusan hanya terpakai pada teks yang dibaca oleh tuan rumah.
     */
    public static function stamp(string $wish): string
    {
        return substr(md5($wish), 0, 12);
    }

    private static function in(HasMany $rows, string $state, Event $event, ?string $hidden = null): HasMany
    {
        if ($state === 'off') {
            return $rows->where('on_screen', false);
        }

        $rows->where(fn (Builder $query) => $query->whereNull('on_screen')->orWhere('on_screen', true));

        if ($state === 'showing') {
            return $rows->when($hidden, fn ($query) => $query->whereNull($hidden))->when($event->screen_review, fn ($query) => $query->where('on_screen', true));
        }

        return $rows->where(fn (Builder $query) => $query->whereRaw('1 = 0')
            ->when($hidden, fn ($query) => $query->orWhereNotNull($hidden))
            ->when($event->screen_review, fn ($query) => $query->orWhereNull('on_screen')));
    }

    private static function token(): string
    {
        return implode('-', array_map(fn () => implode('', array_map(fn () => self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)], range(1, 4))), range(1, 3)));
    }
}
