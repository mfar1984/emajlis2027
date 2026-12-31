<?php

namespace App\Support;

use App\Models\Event;
use App\Models\EventHelper;
use App\Models\Media;
use App\Models\Rsvp;
use App\Models\Song;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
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

    /**
     * Gaya tayangan: gambar pada tali lampu, satu gambar di sebalik songket, album yang diselak,
     * dua baris Polaroid, roll filem, bingkai bunga, tanglung di langit malam,
     * atau Polaroid dengan bunga api atau di stadium.
     */
    public const STYLES = ['lampu', 'songket', 'album', 'dinding', 'filem', 'taman', 'langit', 'mercun', 'sukan'];

    /** Had keselamatan sahaja: semua gambar majlis biasa berputar di skrin, bukan yang terbaharu sahaja. */
    private const PHOTOS = 5000;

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
     * Ucapan yang dimatikan atau disembunyikan pada kad tidak dipaparkan di mana-mana.
     *
     * @param  value-of<self::STATES>  $state
     */
    public static function wishes(Event $event, string $state = 'showing'): HasMany
    {
        return self::in($event->rsvps()->whereNotNull('wish')->when(! $event->wishes_on || ! $event->screen_wishes, fn ($wishes) => $wishes->whereRaw('1 = 0')), $state, $event, 'wish_hidden_at');
    }

    /**
     * Apa yang dipaparkan sekarang, yang terbaharu dahulu. Tanpa tarikh, skrin tidak tahu bila ia patut ditutup,
     * jadi ia hanya memaparkan nama majlis dan kod QR. Alamat gambar dibina oleh skrin daripada id, supaya jawapan kekal kecil.
     *
     * @return array{style: string, decor: array<string, mixed>, clock: array{until: int|null, year: int|null}, draw?: array<string, mixed>|null, photos: list<array<string, mixed>>, wishes: list<array<string, mixed>>, count: array{int, int}}
     */
    public static function feed(Event $event): array
    {
        if (! $event->starts_at) {
            return ['style' => $event->screen_style, 'decor' => ScreenDecor::of($event), 'clock' => $event->clock(), 'photos' => [], 'wishes' => [], 'count' => [0, 0]];
        }

        $words = $event->takesWishes();

        return [
            'style' => $event->screen_style,
            'decor' => ScreenDecor::of($event),
            // Tarikh acara boleh dibetulkan semasa skrin sedang terbuka.
            'clock' => $event->clock(),
            // Kod QR disorok selepas kamera ditutup, supaya tetamu tidak mengimbas kamera yang tidak lagi menerima gambar.
            'closed' => $event->cameraState() === 'closed',
            'draw' => Draws::live($event),
            // Jumlah gambar, dan berapa telefon yang menghantarnya.
            'count' => [self::photos($event)->count(), self::photos($event)->distinct()->count('device')],
            // Gambar yang dipusing ialah gambar baharu bagi skrin, jadi yang terbaring terus diganti walaupun skrin tidak dimuat semula.
            'photos' => self::photos($event)->latest('id')->limit(self::PHOTOS)->get(['id', 'path', 'guest', 'table_label', ...$words ? ['wish'] : []])
                ->map(fn (Media $photo) => ['id' => $photo->turned() ? $photo->id.'-'.$photo->turned() : $photo->id, 'name' => $photo->guest, 'table' => $photo->table_label, ...$words && $photo->wish ? ['words' => $photo->wish] : []])->all(),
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

    /**
     * Lagu yang boleh dimainkan di dewan: lagu pada kad ini dahulu, kemudian semua yang lesennya masih sah.
     *
     * @return Collection<int, Song>
     */
    public static function songs(Event $event): Collection
    {
        return Song::query()->where(fn (Builder $songs) => $songs->available()->orWhere('id', $event->song_id))->orderBy('title')->get()
            ->sortByDesc(fn (Song $song) => $song->id === $event->song_id)->values();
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
