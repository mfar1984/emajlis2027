<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Event;
use App\Models\Rsvp;
use App\Models\Song;
use App\Support\Guests;
use App\Support\Invitation;
use App\Support\Seating;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Kad yang dibuka tetamu. Tanpa sesi dan log masuk: pautan umum untuk semua, atau pautan peribadi satu keluarga.
 */
class CardPageController extends Controller
{
    /** Alamat salah yang dibenarkan dari satu IP dalam 10 minit. */
    private const GUESSES = 60;

    private const FILES = ['gambar' => 'photo', 'qr' => 'gift_qr'];

    public function __construct(private readonly Invitation $invitation) {}

    public function show(Request $request, string $slug, ?string $token = null): Response
    {
        $event = $this->find($slug);
        $rsvp = $token ? $this->invited($event, $token) : null;

        if (! $request->has('dijawab')) {
            $event->newQuery()->whereKey($event->id)->toBase()->increment('views');
        }

        return $this->page($event, $rsvp, answered: $request->boolean('dijawab'));
    }

    public function reply(Request $request, string $slug, ?string $token = null): Response|RedirectResponse
    {
        $event = $this->find($slug);
        abort_unless($event->rsvp_on && ! $event->isOver(), 403);

        // Borang umum yang dihantar dua kali mengemas kini jawapan yang sama dan tidak menambah keluarga kedua.
        // Kunci hanya diterima dalam bentuk yang dijana oleh borang, kerana ia membawa kepada pautan peribadi satu keluarga.
        $kunci = $request->post('kunci');
        $kunci = is_string($kunci) && preg_match('/^[A-Za-z0-9]{20}$/', $kunci) ? $kunci : null;
        $key = ! $token && $kunci ? 'rsvp-'.sha1("$event->id|$kunci") : null;
        $earlier = $key ? Cache::get($key) : null;
        $rsvp = $token ? $this->invited($event, $token)
            : (($earlier ? $event->rsvps()->where('token', $earlier)->first() : null) ?? $event->rsvps()->make(['max' => $event->open_max]));
        $rsvp->setRelation('event', $event);

        // Medan tersembunyi: orang tidak nampak, robot mengisinya.
        if ($request->filled('laman')) {
            return redirect()->to($event->url(), 303);
        }

        $input = ['kunci' => $kunci, 'reply' => $request->input('reply'), 'people' => Guests::people($request->input('people')), 'wish' => $request->input('wish'), 'phone' => is_string($request->input('phone')) ? Customer::normalise($request->input('phone')) : null];
        $form = Validator::make($input, [
            'reply' => ['required', Rule::in([Rsvp::YES, Rsvp::NO])],
            'people' => ['required', 'array', "max:$rsvp->max"],
            'people.*.name' => ['string', 'max:80'],
            'wish' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'digits_between:9,15'],
        ], [
            'reply' => __('jemput.error.reply'), 'people.required' => __('jemput.error.name'), 'people.max' => __('jemput.error.max', ['n' => $rsvp->max]),
            'people.*.name.max' => __('jemput.error.long'), 'wish' => __('jemput.error.wish'), 'phone' => __('akaun.error.phone'),
        ]);
        $form->after(function ($form) use ($input) {
            if ($input['reply'] === Rsvp::YES && $input['people'] && ! array_filter(array_column($input['people'], 'coming'))) {
                $form->errors()->add('people', __('jemput.error.nobody'));
            }
        });

        if ($form->fails()) {
            return $this->page($event, $rsvp, $form->errors(), $input)->setStatusCode(422);
        }

        if (! $rsvp->exists) {
            if ($event->rsvps()->count() >= Rsvp::FAMILIES) {
                return $this->page($event, $rsvp, new MessageBag(['people' => __('jemput.error.full')]), $input)->setStatusCode(422);
            }

            $rsvp->fill(['name' => $input['people'][0]['name'], 'phone' => $input['phone']]);
        }

        if ($event->wishes_on) {
            $rsvp->wish = trim((string) $input['wish']) ?: null;
        }

        if (! Guests::answer($event, $rsvp, $input['reply'], $input['people'])) {
            return $this->page($event, $rsvp, new MessageBag(['people' => __('jemput.error.full')]), $input)->setStatusCode(422);
        }

        if ($key) {
            Cache::put($key, $rsvp->token, now()->addDay());
        }

        return redirect()->to($rsvp->url().'?dijawab=1#rsvp', 303);
    }

    /**
     * Gambar muka depan dan QR DuitNow yang dimuat naik oleh tuan rumah.
     */
    public function file(string $slug, string $file): BinaryFileResponse
    {
        $path = $this->known(Event::query()->where('slug', $slug)->first())->{self::FILES[$file]};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, max-age=604800', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function song(string $slug): BinaryFileResponse
    {
        $song = $this->known(Event::query()->where('slug', $slug)->first())->song;
        abort_unless($song, 404);

        return self::audio($song);
    }

    public static function audio(Song $song): BinaryFileResponse
    {
        abort_unless(Storage::disk('local')->exists($song->path), 404);

        return response()->file(Storage::disk('local')->path($song->path), ['Cache-Control' => 'private, max-age=86400']);
    }

    /**
     * Gambar yang muncul apabila pautan dikongsi dalam WhatsApp.
     */
    public function image(string $slug): BinaryFileResponse
    {
        return response()->file($this->invitation->shareImage($this->find($slug)) ?? public_path('images/og-cover.jpg'), ['Cache-Control' => 'public, max-age=86400']);
    }

    /**
     * Kad yang sama untuk pratonton dalam dashboard, sebelum atau selepas dibayar.
     */
    public function preview(Event $event): Response
    {
        app()->setLocale($event->locale);

        return $this->page($event, null, preview: true);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function page(Event $event, ?Rsvp $rsvp, ?MessageBag $errors = null, array $input = [], bool $answered = false, bool $preview = false): Response
    {
        $rsvp = $rsvp?->exists ? $rsvp : null;

        return response()->view('kad.papar', [
            'event' => $event,
            'design' => $this->invitation->design($event) ?? abort(404),
            'content' => $this->invitation->content($event),
            'maps' => $this->invitation->maps($event),
            'qr' => $event->gift_qr ? $this->invitation->fileUrl($event, 'gift_qr') : null,
            'rsvp' => $rsvp,
            'table' => $rsvp && $event->plan ? Seating::label($event, $rsvp) : null,
            'wishes' => $event->wishes_on ? $event->rsvps()->whereNotNull('wish')->latest('answered_at')->latest('id')->limit(40)->get(['name', 'wish']) : collect(),
            'problems' => $errors ?? new MessageBag,
            'input' => $input,
            'answered' => $answered,
            'preview' => $preview,
        ])->withHeaders(['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'strict-origin-when-cross-origin', ...$preview ? [] : ['X-Frame-Options' => 'DENY']]);
    }

    private function find(string $slug): Event
    {
        $event = $this->known(Event::query()->where('slug', $slug)->where('active', true)->first());
        app()->setLocale($event->locale);

        return $event;
    }

    private function invited(Event $event, string $token): Rsvp
    {
        return $event->rsvps()->where('token', $token)->firstOrFail();
    }

    /**
     * Hanya alamat yang salah dikira, supaya kad tidak boleh dicari dengan meneka tetapi tetamu yang berkongsi satu WiFi tidak disekat.
     */
    private function known(?Event $event): Event
    {
        $key = 'kad-salah:'.request()->ip();
        abort_if(RateLimiter::tooManyAttempts($key, self::GUESSES), 429);

        if (! $event) {
            RateLimiter::hit($key, 10 * 60);
            abort(404);
        }

        return $event;
    }
}
