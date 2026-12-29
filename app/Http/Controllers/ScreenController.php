<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Song;
use App\Support\Album;
use App\Support\HallScreen;
use App\Support\Invitation;
use App\Support\QrSvg;
use App\Support\ScreenDecor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Skrin dewan pada projektor atau TV. Komputer dewan tidak log masuk, jadi alamat rahsia ialah kuncinya.
 */
class ScreenController extends Controller
{
    use FindsCards;

    /** Teks yang ditulis oleh skrin.js. */
    private const TEXT = [
        'photos', 'guests', 'count', 'count.year', 'count.done', 'scan', 'scan.about', 'fresh', 'prev', 'next', 'pause', 'play', 'mute', 'sound', 'full', 'exit', 'set', 'set.about', 'close',
        'g.style', 'g.music', 'g.show', 'g.qr', 'g.lang', 'lampu', 'lampu.about', 'songket', 'songket.about', 'album', 'album.about', 'dinding', 'dinding.about', 'filem', 'filem.about', 'taman', 'taman.about', 'langit', 'langit.about', 'mercun', 'mercun.about', 'sukan', 'sukan.about', 'sample', 'sample.on', 'sample.off',
        'bg', 'bg.gelap', 'bg.cerah', 'bg.kad', 'secs', 'secs.about', 'seconds', 'cap', 'cap.about', 'wishes', 'wishes.about', 'move', 'move.about',
        'song', 'song.none', 'song.own', 'song.own.about', 'song.error', 'volume', 'qr', 'qr.about', 'size', 'smaller', 'bigger', 'line', 'back', 'logo', 'logo.about', 'logo.off', 'lang', 'reset',
        'draw', 'draw.soon', 'draw.won', 'draw.photo', 'draw.show',
    ];

    public function __construct(private readonly Invitation $invitation) {}

    public function show(string $token): Response
    {
        $event = $this->withScreen($token);

        return $this->screen($event, $event->screenOver() ? ['photos' => [], 'wishes' => []] : HallScreen::feed($event), route('skrin.data', $token), route('skrin.fail', [$token, ':id']), fn (Song $song) => route('skrin.lagu', [$token, $song->id]));
    }

    /**
     * Tanpa $feed, skrin tidak bertanya apa-apa kepada pelayan (cubaan dengan contoh).
     *
     * @param  array{photos: list<array<string, mixed>>, wishes: list<array<string, mixed>>}  $items
     * @param  string  $file  Alamat latar dan logo, dengan :id sebagai ganti namanya
     * @param  Closure(Song): string  $song  Alamat fail sebuah lagu
     */
    public function screen(Event $event, array $items, ?string $feed, string $file, Closure $song): Response
    {
        $locales = array_keys(config('site.locales'));
        $items = ['style' => $event->screen_style, 'decor' => ScreenDecor::of($event), 'draw' => null, 'count' => [0, 0], ...$items];

        return $this->guarded(response()->view('kad.skrin', [
            'event' => $event,
            'over' => $feed && $event->screenOver(),
            'design' => $this->invitation->design($event),
            'content' => $this->invitation->content($event),
            'qr' => QrSvg::make($event->cameraUrl()),
            'setup' => [
                'feed' => $feed,
                'photo' => $feed ? route('skrin.gambar', [$event->screen_token, ':id']) : null,
                'file' => $file,
                'version' => self::version($items),
                'items' => $items,
                // Tetapan disimpan dalam pelayar komputer dewan, berasingan bagi setiap majlis.
                'key' => $feed ? "skrin-$event->id" : null,
                'name' => $event->name,
                // Masa pelayan dihantar sekali, kerana jam komputer dewan mungkin salah.
                'until' => $event->countsTo()?->getTimestampMs(),
                'now' => now()->getTimestampMs(),
                'year' => $event->countsTo()?->isStartOfYear() ? $event->countsTo()->year : null,
                'lang' => $event->locale,
                'design' => (bool) $this->invitation->design($event),
                'songs' => HallScreen::songs($event)->map(fn (Song $each) => ['id' => $each->id, 'title' => $each->title, 'url' => $song($each)])->all(),
                'song' => $event->song_id,
                // Bahasa boleh ditukar di skrin tanpa memuat semula halaman.
                'text' => array_combine($locales, array_map(fn (string $locale) => [...self::text($locale), 'kind' => $this->invitation->content($event, $locale)['kind']], $locales)),
                'langs' => array_map(fn (array $locale) => $locale['name'], config('site.locales')),
                'tags' => array_map(fn (array $locale) => $locale['html'], config('site.locales')),
                'styles' => HallScreen::STYLES,
                'samples' => self::samples(),
            ],
        ]));
    }

    /**
     * Ditanya setiap beberapa saat, kerana hosting kongsi tidak boleh menyimpan sambungan terbuka. 204 bermaksud tiada perubahan.
     */
    public function feed(Request $request, string $token): Response
    {
        $event = $this->withScreen($token);
        abort_if($event->screenOver(), 410);
        HallScreen::seen($event);
        $items = HallScreen::feed($event);
        $version = self::version($items);

        return $this->guarded($request->query('v') === $version ? response()->noContent() : response(['version' => $version, 'items' => $items]));
    }

    public function photo(Request $request, string $token, string $media): HttpResponse
    {
        $event = $this->withScreen($token);
        abort_if(! $event->starts_at || $event->screenOver(), 404);

        return Album::response(HallScreen::photos($event)->findOrFail($media), $request->boolean('small') ? 'thumb' : 'path');
    }

    public function file(string $token, string $file): HttpResponse
    {
        return ScreenDecor::response($this->withScreen($token), $file);
    }

    public function song(string $token, string $song): HttpResponse
    {
        return CardPageController::audio(HallScreen::songs($this->withScreen($token))->firstWhere('id', (int) $song) ?? abort(404));
    }

    /**
     * Gambar contoh, untuk melihat gaya sebelum tetamu menghantar gambar pertama.
     *
     * @return list<array<string, mixed>>
     */
    public static function samples(): array
    {
        $images = ['jamuan' => 'Mak Teh', 'meja' => 'Hafiz', 'tangan' => 'Kavitha', 'tabur' => 'Jia Wen', 'ungu' => 'Aina', 'lampu' => 'Pak Long', 'akad' => 'Farid', 'merenjis' => 'Mak Ngah', 'dewan-malam' => 'Mei Ling', 'cincin' => 'Priya'];

        return collect($images)->map(fn (string $guest, string $image) => ['name' => $guest, 'url' => asset("images/$image.webp"), 'small' => asset(is_file(public_path("images/kecil-$image.webp")) ? "images/kecil-$image.webp" : "images/$image.webp")])
            ->values()->map(fn (array $photo, int $at) => ['id' => -$at - 1, 'table' => 'M'.($at + 1), ...$photo])->all();
    }

    /**
     * @return array<string, string>
     */
    private static function text(string $locale): array
    {
        return array_combine(self::TEXT, array_map(fn (string $key) => __("skrin.$key", locale: $locale), self::TEXT));
    }

    private function withScreen(string $token): Event
    {
        $event = $this->known(Event::query()->where('screen_token', $token)->where('active', true)->where('hall_display', true)->whereNotNull('plan')->first());
        app()->setLocale($event->locale);

        return $event;
    }

    private static function version(array $items): string
    {
        return substr(md5(json_encode($items)), 0, 12);
    }

    private function guarded(Response $response): Response
    {
        return $response->withHeaders(['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'same-origin', 'X-Frame-Options' => 'DENY']);
    }
}
