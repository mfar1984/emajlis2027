<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Support\Album;
use App\Support\HallScreen;
use App\Support\Invitation;
use App\Support\QrSvg;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Skrin dewan pada projektor atau TV. Komputer dewan tidak log masuk, jadi alamat rahsia ialah kuncinya.
 */
class ScreenController extends Controller
{
    use FindsCards;

    public function __construct(private readonly Invitation $invitation) {}

    public function show(string $token): Response
    {
        $event = $this->withScreen($token);

        return $this->screen($event, $event->screenOver() ? ['photos' => [], 'wishes' => []] : HallScreen::feed($event), route('skrin.data', $token));
    }

    /**
     * Tanpa $feed, skrin tidak bertanya apa-apa kepada pelayan (cubaan dengan contoh).
     *
     * @param  array{photos: list<array<string, mixed>>, wishes: list<array<string, mixed>>}  $items
     */
    public function screen(Event $event, array $items, ?string $feed = null): Response
    {
        return $this->guarded(response()->view('kad.skrin', [
            'event' => $event,
            'over' => $feed && $event->screenOver(),
            'design' => $this->invitation->design($event),
            'content' => $this->invitation->content($event),
            'qr' => QrSvg::make($event->cameraUrl()),
            'setup' => ['feed' => $feed, 'version' => self::version($items), 'items' => $items, 'from' => __('features.wall.from')],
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

    public function photo(string $token, string $media): HttpResponse
    {
        $event = $this->withScreen($token);
        abort_if(! $event->starts_at || $event->screenOver(), 404);

        return Album::response(HallScreen::photos($event)->findOrFail($media));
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
