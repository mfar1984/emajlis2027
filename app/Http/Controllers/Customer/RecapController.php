<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ScreenController as Screen;
use App\Models\Event;
use App\Models\Song;
use App\Support\CardCatalog;
use App\Support\CardLook;
use App\Support\Invitation;
use App\Support\Recap;
use App\Support\Sales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Video ringkasan untuk tuan rumah. Sebelum membeli, mereka melihat pratonton dengan gambar mereka sendiri; fail penuh dibuka selepas itu.
 */
class RecapController extends Controller
{
    /** Rupa bagi acara kamera sahaja, yang tidak mempunyai kad. */
    private const PLAIN = ['colours' => ['paper' => '#f7efe8', 'ink' => '#2b211d', 'door' => '#231a17', 'foil' => '#e58d6b'], 'font' => CardLook::FONTS['jakarta']];

    public function show(Event $event, Invitation $invitation, CardCatalog $catalog): View
    {
        abort_unless(Recap::offered($event), 404);
        $design = $invitation->design($event);
        $draw = $design ? CardLook::draw($event, $design, $catalog) : null;
        $choices = Recap::choices($event);

        return view('customer.recap', [
            'event' => $event,
            'price' => Recap::price(),
            'songs' => $songs = Recap::songs($event),
            'count' => count($choices),
            'data' => [
                'choices' => $choices,
                'saved' => Recap::saved($event),
                'samples' => array_column(Screen::samples(), 'url'),
                'songs' => $songs->mapWithKeys(fn (Song $song) => [$song->id => lroute('lagu', ['song' => $song])]),
                'sizes' => Recap::SIZES,
                'most' => Recap::MOST,
                'paid' => $event->recap_on,
                'edit' => $event->may('video', true),
                'look' => $design ? [
                    'colours' => array_intersect_key($draw['colours'], self::PLAIN['colours']),
                    'font' => CardLook::FONTS[$draw['look']['font'] ?? $design['face']],
                ] : self::PLAIN,
                'kicker' => $event->typeName(),
                'date' => $event->localStart()?->locale($event->locale)->isoFormat('LL') ?? '',
                'venue' => (string) $event->venue,
                'brand' => preg_replace('#^https?://(www\.)?#', '', rtrim(config('app.url'), '/')),
                'file' => str($event->name)->slug()->value() ?: 'video',
                'urls' => ['photo' => lroute('urus.video.gambar', ['event' => $event, 'media' => 0]), 'save' => lroute('urus.video', ['event' => $event])],
                'token' => csrf_token(),
                'text' => ['watermark' => __('video.sample')],
            ],
        ]);
    }

    /**
     * Simpan pilihan. Jawapannya ialah gambar yang masih ada, jadi gambar yang baru disorok tidak masuk ke dalam video yang akan dibina.
     */
    public function update(Request $request, Event $event): JsonResponse
    {
        abort_unless(Recap::offered($event), 404);
        $data = $request->validate([
            'photos' => ['present', 'array', 'max:'.Recap::MOST],
            'photos.*' => ['integer'],
            'song' => ['present', 'nullable', 'integer'],
            'shape' => ['required', Rule::in(Recap::SHAPES)],
            'title' => ['present', 'nullable', 'string', 'max:60'],
            'ending' => ['present', 'nullable', 'string', 'max:80'],
        ]);

        $event->recap = [...$data, 'song' => $data['song'] ?? 0, 'title' => $data['title'] ?? '', 'ending' => $data['ending'] ?? ''];
        $photos = Recap::saved($event)['photos'];
        $event->recap = [...$event->recap, 'photos' => $photos];
        $event->save();

        return response()->json(['photos' => $photos]);
    }

    public function photo(Request $request, Event $event, int $media): Response
    {
        $small = $request->boolean('small');
        $photo = Recap::photos($event)->findOrFail($media);
        abort_unless(Recap::offered($event) && ($small || $event->recap_on), 403);

        return Recap::file($photo, $small);
    }

    /**
     * Beli video untuk majlis yang sudah ada kamera. Harga dibaca semula di sini.
     */
    public function buy(Request $request, Event $event, Sales $sales): RedirectResponse
    {
        abort_unless($event->recap_show, 404);

        if ($event->recap_on) {
            return redirect()->to(lroute('urus.video', ['event' => $event]));
        }

        abort_if(! $event->plan || ! $event->active || $event->album_deleted_at || Recap::price() === null, 403);

        if ($request->user('customer')->blocked_at) {
            throw ValidationException::withMessages(['video' => __('tempah.error.blocked')]);
        }

        return Codes::addon($sales, $event, 'video', Codes::read($request));
    }
}
