<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ScreenController as Screen;
use App\Models\Event;
use App\Models\Media;
use App\Models\Rsvp;
use App\Models\Song;
use App\Support\HallScreen;
use App\Support\Sales;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Kawalan skrin dewan untuk tuan rumah, biasanya dari telefon semasa majlis berjalan.
 */
class ScreenController extends Controller
{
    /** Yang terbaharu dalam setiap kumpulan, dan had selepas butang "Lagi" ditekan. Nombor pada tab ialah jumlah sebenar. */
    private const ROWS = 60;

    private const MOST = 1200;

    public function show(Event $event): View
    {
        if (! $event->hall_display || ! $event->plan) {
            return view('customer.screen-locked', ['event' => $event, 'price' => self::price()]);
        }

        return view('customer.screen', ['event' => $event, 'url' => HallScreen::url($event), 'board' => $this->board($event)]);
    }

    public function settings(Request $request, Event $event): RedirectResponse
    {
        $this->allowed($event);
        $event->update($request->validate(['screen_review' => ['required', 'boolean'], 'screen_wishes' => ['required', 'boolean'], 'screen_style' => ['sometimes', 'required', Rule::in(HallScreen::STYLES)]]));

        return back()->with('done', __('urus.saved'));
    }

    public function renew(Event $event): RedirectResponse
    {
        $this->allowed($event);
        HallScreen::renew($event);

        return back()->with('done', __('skrin.link.changed'));
    }

    public function items(Request $request, Event $event): JsonResponse
    {
        $this->allowed($event);

        return response()->json($this->board($event, $request->integer('rows')));
    }

    public function mark(Request $request, Event $event): JsonResponse
    {
        $this->allowed($event);
        $data = $request->validate(['kind' => ['required', Rule::in(['photo', 'wish'])], 'id' => ['required', 'integer'], 'show' => ['required', 'boolean'], 'stamp' => ['nullable', 'string', 'max:12']]);
        $show = (bool) $data['show'];
        $rows = $data['kind'] === 'photo' ? $event->media()->where('kind', 'photo') : $event->rsvps()->whereNotNull('wish');
        // Yang sudah dipadam sementara itu diabaikan. Jawapannya ialah senarai terkini.
        $row = $rows->find($data['id']);

        // Tetamu mengubah ucapannya selepas senarai ini dibaca: teks baharu mesti dilihat dahulu.
        if ($show && $row instanceof Rsvp && HallScreen::stamp($row->wish) !== ($data['stamp'] ?? null)) {
            $row = null;
        }

        // Gambar yang ditunjukkan di hadapan semua tetamu tidak lagi disorok dalam album, dan ucapan tidak lagi disembunyikan pada kad.
        $row?->forceFill(['on_screen' => $show, ...$show ? [$row instanceof Media ? 'hidden_at' : 'wish_hidden_at' => null] : []])->save();

        return response()->json($this->board($event, $request->integer('rows')));
    }

    /**
     * Skrin dengan gambar contoh, untuk dicuba pada projektor sebelum majlis atau sebelum membeli.
     */
    public function preview(Event $event, Screen $screen, ?string $file = null, ?Closure $song = null): Response
    {
        app()->setLocale($event->locale);
        // Tanpa kad, ucapan datang bersama gambar.
        $words = [-1 => __('kad.wish2'), -4 => __('kad.wish1')];

        return $screen->screen($event, [
            'photos' => $photos = array_map(fn (array $photo) => [...$photo, ...$event->takesWishes() && isset($words[$photo['id']]) ? ['words' => $words[$photo['id']]] : []], Screen::samples()),
            'count' => [count($photos), count($photos)],
            'wishes' => $event->camera_only ? [] : array_map(fn (int $n, string $guest) => ['id' => "contoh-$n", 'name' => $guest, 'text' => __("kad.wish$n")], [1, 2], ['Pak Long', 'Jia Wen']),
        ], null, $file ?? lroute('urus.skrin.fail', ['event' => $event, 'file' => ':id']), $song ?? fn (Song $song) => lroute('lagu', ['song' => $song]));
    }

    /**
     * Beli skrin dewan untuk majlis yang sudah ada kamera. Harga dibaca semula di sini.
     */
    public function buy(Request $request, Event $event, Sales $sales): RedirectResponse
    {
        if ($event->hall_display) {
            return redirect()->to(lroute('urus.skrin', ['event' => $event]));
        }

        abort_if(! $event->plan || ! $event->active || $event->screenOver() || self::price() === null, 403);

        if ($request->user('customer')->blocked_at) {
            throw ValidationException::withMessages(['screen' => __('tempah.error.blocked')]);
        }

        return Codes::addon($sales, $event, 'hall', Codes::read($request));
    }

    /**
     * Harga dalam RM, atau null selagi skrin dewan belum dijual dalam panel admin.
     */
    private static function price(): ?int
    {
        return config('site.addons.hall.on') ? config('site.addons.hall.price') : null;
    }

    private function allowed(Event $event): void
    {
        abort_unless($event->hall_display && $event->plan, 403);
    }

    /**
     * @return array{on: bool, counts: array<string, int>, items: array<string, list<array<string, mixed>>>}
     */
    private function board(Event $event, int $rows = 0): array
    {
        $rows = max(self::ROWS, min(self::MOST, $rows));
        $counts = $items = [];

        foreach (HallScreen::STATES as $state) {
            [$photos, $wishes] = [HallScreen::photos($event, $state), HallScreen::wishes($event, $state)];
            $counts[$state] = $photos->count() + $wishes->count();
            $items[$state] = collect()
                ->concat($photos->latest('id')->limit($rows)->get()->map(fn (Media $photo) => ['key' => "photo-$photo->id", 'kind' => 'photo', 'id' => $photo->id, 'name' => $photo->guest, 'table' => $photo->table_label, 'text' => $event->takesWishes() ? $photo->wish : null, 'src' => lroute('urus.album.fail', ['event' => $event, 'media' => $photo]).'?small=1&v='.$photo->turned(), 'at' => $photo->created_at?->timestamp ?? 0]))
                ->concat($wishes->latest('answered_at')->latest('id')->limit($rows)->get()->map(fn (Rsvp $rsvp) => ['key' => "wish-$rsvp->id", 'kind' => 'wish', 'id' => $rsvp->id, 'name' => $rsvp->name, 'text' => $rsvp->wish, 'stamp' => HallScreen::stamp($rsvp->wish), 'at' => $rsvp->answered_at?->timestamp ?? 0]))
                ->sortByDesc('at')->take($rows)->values()->all();
        }

        return ['on' => HallScreen::isOn($event), 'counts' => $counts, 'items' => $items];
    }
}
