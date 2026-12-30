<?php

namespace App\Http\Middleware;

use App\Models\Event;
use App\Models\EventActivity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Majlis hanya boleh dibuka oleh pemiliknya dan orang yang dijemputnya. Bagi orang lain, ia seolah-olah tidak wujud.
 * Peranan dibaca semula pada setiap permintaan, jadi pembantu yang dibuang terus hilang akses.
 */
class OwnEvent
{
    /** Perubahan yang direkodkan apabila majlis diurus bersama, mengikut kaedah dan alamat selepas /events/{event}/. */
    private const ACTIVITY = [
        'POST card' => 'card', 'POST details' => 'details', 'POST album' => 'camera', 'POST album/hours' => 'camera', 'POST album/{media}' => 'photos', 'DELETE album/{media}' => 'photo_gone',
        'POST guests' => 'guest_new', 'PUT guests/{rsvp}' => 'guest', 'DELETE guests/{rsvp}' => 'guest_gone', 'POST guests/{rsvp}/send' => 'sent', 'POST guests/limits' => 'limits',
        'PUT tables' => 'tables', 'POST screen' => 'screen', 'POST screen/items' => 'screen', 'POST screen/design' => 'screen', 'POST screen/draw' => 'draw', 'POST screen/link' => 'screen_link',
    ];

    /** Halaman kad, tetamu dan meja, yang tidak wujud bagi acara kamera sahaja. */
    private const CARD_PAGES = ['card', 'preview', 'guests', 'tables'];

    public function handle(Request $request, Closure $next): Response
    {
        $event = $request->route('event');
        $customer = $request->user('customer');
        $page = trim(Str::after($request->route()->uri(), 'events/{event}'), '/');

        if ($event->customer_id !== $customer->id) {
            $event->viewer = $event->helpers()->where('customer_id', $customer->id)->first() ?? abort(404);
            abort_unless($event->may($page, ! $request->isMethodSafe()), 403);
        }

        if ($event->camera_only && in_array(Str::before($page, '/'), self::CARD_PAGES, true)) {
            return $request->isMethodSafe() ? redirect()->to(lroute('urus', ['event' => $event])) : abort(404);
        }

        $response = $next($request);
        $what = self::ACTIVITY["{$request->method()} $page"] ?? null;

        if ($what && $response->getStatusCode() < 400 && ! ($response->exception ?? null) && rescue(fn () => $event->helpers()->exists(), false)) {
            $this->record($request, $event, $what);
        }

        return $response;
    }

    private function record(Request $request, Event $event, string $what): void
    {
        if (in_array($what, ['card', 'details', 'camera', 'limits'], true) && ! $event->getChanges()) {
            return;
        }

        // Akaun untuk hadiah wang disebut sendiri, kerana tetamu menghantar wang ke situ.
        if ($what === 'card' && $event->wasChanged(['gift_bank', 'gift_name', 'gift_account', 'gift_qr'])) {
            $what = 'gift';
        }

        $name = $request->route('rsvp')?->name ?? ($what === 'guest_new' ? $request->input('name') : null);
        EventActivity::record($event, $request->user('customer'), $what, $name);
    }
}
