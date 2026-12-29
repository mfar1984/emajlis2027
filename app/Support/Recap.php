<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Media;
use App\Models\Song;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Video ringkasan majlis. Ia dibina dalam pelayar tuan rumah (resources/js/video), jadi pelayan hanya
 * memberikan gambar dan lagu, dan mengingati pilihan mereka. Gambar yang disorok atau dipadam tidak pernah masuk.
 */
class Recap
{
    /** Tegak untuk telefon dan Status, melintang untuk TV. */
    public const SHAPES = ['tall', 'wide'];

    /** Bilangan gambar bagi setiap panjang yang ditawarkan. */
    public const SIZES = ['short' => 12, 'medium' => 20, 'long' => 32];

    /** Paling banyak gambar dalam satu video, supaya telefon mampu membinanya. */
    public const MOST = 40;

    /** Gambar yang dinilai oleh pelayar untuk pilihan automatik. */
    private const POOL = 90;

    /**
     * Harga dalam RM, atau null selagi video belum dijual dalam panel admin.
     */
    public static function price(): ?int
    {
        return config('site.addons.video.on') ? config('site.addons.video.price') : null;
    }

    /**
     * Video ini dijual, atau sudah dibuka untuk majlis ini. Hanya ketika itu suisnya ditunjukkan.
     */
    public static function available(Event $event): bool
    {
        return $event->plan && ($event->recap_on || self::price() !== null && ! $event->viewer);
    }

    /**
     * Halamannya juga hilang apabila tuan rumah atau staf menutup video bagi acara ini.
     */
    public static function offered(Event $event): bool
    {
        return $event->recap_show && self::available($event);
    }

    /**
     * Gambar yang boleh dipilih oleh tuan rumah.
     */
    public static function photos(Event $event): HasMany
    {
        return $event->media()->where('kind', 'photo')->whereNull('hidden_at');
    }

    /**
     * Setiap gambar yang boleh dipilih, mengikut turutan masuk. 'pool' ialah calon pilihan automatik: semua kegemaran,
     * dan gambar lain yang tersebar sepanjang majlis. Gambar yang dibuang dari skrin dewan masih boleh dipilih sendiri, tetapi bukan calon.
     *
     * @return list<array{id: int, star: bool, by: string|null, pool: bool}>
     */
    public static function choices(Event $event): array
    {
        $rows = self::photos($event)->orderBy('id')->get(['id', 'starred_at', 'device', 'on_screen']);
        [$stars, $rest] = $rows->filter(fn (Media $photo) => $photo->on_screen !== false || $photo->starred_at)->partition(fn (Media $photo) => $photo->starred_at !== null);
        $pool = self::spread($stars->values(), self::POOL)->concat(self::spread($rest->values(), max(30, self::POOL - $stars->count())))->pluck('id')->flip();

        // Telefon hanya dinomborkan, supaya gambar daripada tetamu yang sama boleh diagihkan tanpa mendedahkan apa-apa.
        $phones = $rows->map(fn (Media $photo) => $photo->device ?? '')->unique()->values()->flip();

        return $rows->map(fn (Media $photo) => ['id' => $photo->id, 'star' => $photo->starred_at !== null, 'by' => $phones[$photo->device ?? ''], 'pool' => $pool->has($photo->id)])->all();
    }

    /**
     * Lagu dengan lesen yang masih sah sahaja, kerana video ini ialah salinan baharu. Lagu kad ini dahulu.
     *
     * @return Collection<int, Song>
     */
    public static function songs(Event $event): Collection
    {
        return Song::query()->available()->orderBy('title')->get()->sortByDesc(fn (Song $song) => $song->id === $event->song_id)->values();
    }

    /**
     * Pilihan yang disimpan, tanpa gambar dan lagu yang sudah tiada. 'photos' null bermaksud belum pernah dipilih.
     *
     * @return array{photos: list<int>|null, song: int|null, shape: string, title: string, ending: string}
     */
    public static function saved(Event $event): array
    {
        $kept = $event->recap ?? [];
        $songs = self::songs($event);
        // 0 bermaksud tuan rumah memilih video tanpa lagu.
        $song = $kept['song'] ?? null;

        return [
            'photos' => isset($kept['photos']) ? self::photos($event)->whereIn('id', $kept['photos'])->orderBy('id')->pluck('id')->all() : null,
            'song' => $song === 0 ? null : ($songs->firstWhere('id', $song) ?? $songs->first())?->id,
            'shape' => $kept['shape'] ?? self::SHAPES[0],
            'title' => $kept['title'] ?? $event->name,
            'ending' => $kept['ending'] ?? __('video.thanks', locale: $event->locale),
        ];
    }

    /**
     * Fail gambar melalui pelayan ini sendiri. Pautan R2 tidak boleh dipakai, kerana kanvas yang melukis gambar dari domain lain dikunci oleh pelayar.
     */
    public static function file(Media $photo, bool $small): Response
    {
        $path = $small ? $photo->thumb ?? $photo->path : $photo->path;
        $stream = rescue(fn () => Album::stream($photo, $path));
        abort_unless((bool) $stream, 404);

        return new StreamedResponse(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, ['Content-Type' => $photo->mime, 'Cache-Control' => $small ? 'private, max-age=600' : 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * @param  Collection<int, Media>  $rows
     * @return Collection<int, Media>
     */
    private static function spread(Collection $rows, int $most): Collection
    {
        $count = $rows->count();

        return $count <= $most ? $rows : collect(range(0, $most - 1))->map(fn (int $at) => $rows[intdiv($at * $count, $most)]);
    }
}
