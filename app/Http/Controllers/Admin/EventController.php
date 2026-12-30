<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Media;
use App\Models\Order;
use App\Models\Rsvp;
use App\Models\Song;
use App\Support\Album;
use App\Support\AlbumLife;
use App\Support\Audit;
use App\Support\CameraHours;
use App\Support\EventForm;
use App\Support\HallScreen;
use App\Support\Invitation;
use App\Support\People;
use App\Support\Recap;
use App\Support\Seating;
use App\Support\ShareFrame;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class EventController extends Controller
{
    private const LISTS = ['today', 'upcoming', 'past'];

    private const TABS = ['details', 'card', 'rsvp', 'album', 'seating', 'payment'];

    private const FIELDS = ['name', 'type', 'type_name', 'starts_at', 'venue', 'guest_limit', 'open_max'];

    private const CARD = ['card', 'song_id', 'rsvp_on', 'wishes_on', 'gift_on', 'map_on', 'count_on', 'hosts', 'locale', 'ends', 'address', 'pin', 'programme', 'gift_bank', 'gift_name', 'gift_account'];

    private const CAMERA = ['shots', 'film_tone', 'photo_stamp', 'photo_share', 'photo_frame', 'album_view', 'album_at', 'album_review', 'recap_show', 'voice_on', 'screen_review', 'screen_wishes', 'screen_style'];

    public function index(Request $request): Response
    {
        $counts = collect(self::LISTS)->mapWithKeys(fn (string $tab) => [$tab => Event::query()->during($tab)->count()]);
        // Tanpa pilihan, buka tab pertama yang ada isinya.
        $tab = in_array($request->query('tab'), self::LISTS, true) ? $request->query('tab') : ($counts['today'] ? 'today' : 'upcoming');
        $text = trim((string) $request->string('q'));

        $page = Event::query()->during($tab)->with('customer')->withSum(['rsvps as guests' => fn (Builder $rsvps) => $rsvps->where('reply', Rsvp::YES)], 'pax')
            ->when($text, fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereAny(['name', 'venue'], 'like', "%$text%")
                ->orWhereHas('customer', fn (Builder $customer) => $customer->whereAny(['name', 'email', 'phone'], 'like', "%$text%"))))
            ->orderByRaw('starts_at is null')->orderBy('starts_at', $tab === 'past' ? 'desc' : 'asc')->orderBy('id')
            ->paginate(50)->withQueryString();

        return Inertia::render('Events', [
            'tab' => $tab,
            'query' => $text,
            'counts' => $counts,
            'camera' => config('site.plans.camera.on'),
            'events' => Paging::of($page, fn (Event $event) => [...People::brief($event), 'customer' => $event->customer->name, 'guests' => (int) $event->guests, 'limit' => $event->guest_limit]),
        ]);
    }

    public function create(Request $request): Response
    {
        $order = Order::query()->with(['customer.events', 'items'])->find($request->integer('order'));
        $customer = $order?->customer ?? Customer::query()->with('events')->find($request->integer('customer'));

        return Inertia::render('EventForm', [
            'customer' => $customer ? People::person($customer) : null,
            'order' => $order && $order->eventsLeft() ? ['id' => $order->id, 'number' => $order->number, 'left' => $order->eventsLeft()] : null,
            'types' => People::types(),
        ]);
    }

    public function customers(Request $request): array
    {
        return People::search((string) $request->string('q'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->whereNull('blocked_at')],
            'order_id' => ['nullable', 'integer', Rule::exists('orders', 'id')->where('customer_id', $request->input('customer_id'))],
            'camera_only' => ['sometimes', 'boolean'],
        ]);
        $values = People::event($request, cameraOnly: (bool) ($data['camera_only'] ?? false));

        $event = DB::transaction(function () use ($data, $values) {
            // Kad bermula dalam bahasa pelanggan, sama seperti majlis yang ditempah sendiri.
            $locale = Customer::query()->findOrFail($data['customer_id'])->preferredLocale();
            $event = Event::query()->create([...$values, 'customer_id' => $data['customer_id'], 'locale' => $locale]);

            if ($data['order_id'] ?? null) {
                // Kunci supaya dua majlis serentak tidak menggunakan baki yang sama.
                $order = Order::query()->with('items')->lockForUpdate()->findOrFail($data['order_id']);

                if (! $order->eventsLeft()) {
                    throw ValidationException::withMessages(['order_id' => __('admin.events.none_left')]);
                }

                $event->forceFill(['covered_by' => $order->id])->save();
                $event->refreshRights();
            }

            return $event;
        });

        Audit::activity('event_created', $event->name);
        Inertia::flash('done', 'saved');

        return to_route('admin.events.show', $event);
    }

    public function show(Request $request, Event $event): Response
    {
        $staff = $request->user('staff');
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'details';

        return Inertia::render('Event', [
            'tab' => $tab,
            'event' => [...People::brief($event->load('customer')), 'card' => $event->card],
            'customer' => People::contact($event->customer),
            'data' => match (true) {
                $tab === 'album' && ! $staff->allows('special.photos'), $tab === 'payment' && ! $staff->allows('orders.view') => null,
                default => $this->$tab($event, $request),
            },
        ]);
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        $limit = $request->validate(['guest_limit' => ['nullable', 'integer', 'between:1,10000'], 'open_max' => ['sometimes', 'required', 'integer', 'between:1,'.Rsvp::MOST]]);
        $this->change($event, [...People::event($request), ...$limit], self::FIELDS);

        return back();
    }

    /**
     * Buka pakej dan skrin dewan tanpa tempahan. Apa yang sudah dibayar oleh pelanggan hanya boleh ditarik balik melalui pulangan wang.
     */
    public function updateRights(Request $request, Event $event): RedirectResponse
    {
        $data = $request->validate(['plan' => ['present', 'nullable', Rule::in(['card', ...self::plans($event)])], 'hall' => ['required', 'boolean:strict'], 'video' => ['sometimes', 'boolean:strict']]);
        $data['video'] ??= $event->recap_on;
        $read = fn () => ['plan' => self::package($event), 'hall_display' => $event->hall_display, 'recap_on' => $event->recap_on];
        $before = $read();

        DB::transaction(function () use ($event, $data) {
            // Kunci supaya bayaran yang masuk pada masa yang sama tidak menulis semula pilihan ini.
            $event->setRawAttributes(Event::query()->lockForUpdate()->findOrFail($event->id)->getAttributes(), true);
            $bought = $event->bought();
            $paid = $bought['plan'] ?? ($bought['active'] ? 'card' : null);
            $plan = $data['plan'] === $paid ? null : $data['plan'];
            // Pakej yang sudah dibuka mengekalkan tempohnya walaupun pakej itu berubah kemudian.
            $days = in_array($plan, [null, 'card'], true) ? null : ($plan === $event->given_plan ? $event->given_days : config("site.plans.$plan.days"));

            if ($paid !== $data['plan'] && $paid !== null && ($days ?? 0) <= $bought['days']) {
                throw ValidationException::withMessages(['plan' => __('admin.events.plan_paid')]);
            }

            if ($bought['hall'] && ! $data['hall']) {
                throw ValidationException::withMessages(['hall' => __('admin.events.hall_paid')]);
            }

            if ($data['hall'] && in_array($data['plan'], [null, 'card'], true)) {
                throw ValidationException::withMessages(['hall' => __('admin.events.hall_needs_camera')]);
            }

            if ($bought['video'] && ! $data['video']) {
                throw ValidationException::withMessages(['video' => __('admin.events.hall_paid')]);
            }

            if ($data['video'] && in_array($data['plan'], [null, 'card'], true)) {
                throw ValidationException::withMessages(['video' => __('admin.events.video_needs_camera')]);
            }

            $event->forceFill(['given_plan' => $plan, 'given_days' => $days, 'given_hall' => $data['hall'] && ! $bought['hall'], 'given_recap' => $data['video'] && ! $bought['video']])->save();
            $event->refreshRights();
        });

        if ($changes = Audit::diff($before, $read())) {
            Audit::activity('event_rights_updated', $event->name, $changes);
        }

        Inertia::flash('done', 'saved');

        return back();
    }

    /**
     * Kamera, album dan skrin dewan. Hanya medan yang dihantar diubah, supaya perubahan pelanggan pada masa yang sama kekal.
     */
    public function updateCamera(Request $request, Event $event): RedirectResponse
    {
        abort_unless((bool) $event->plan, 404);
        $data = $request->validate([
            ...array_map(fn (array $rules) => ['sometimes', ...$rules], EventForm::camera($event)),
            'screen_review' => ['sometimes', 'required', 'boolean'],
            'screen_wishes' => ['sometimes', 'required', 'boolean'],
            'screen_style' => ['sometimes', 'required', Rule::in(HallScreen::STYLES)],
        ]);
        unset($data['album_at']);

        if (isset($data['album_view'])) {
            $data['album_at'] = EventForm::albumAt($data['album_view'], $request->input('album_at'));
        }

        $this->change($event, $data, self::CAMERA);

        return back();
    }

    /**
     * Masa kamera dibuka dan ditutup, atau tutup, buka semula dan lanjutkan sekarang.
     */
    public function updateHours(Request $request, Event $event): RedirectResponse
    {
        abort_unless((bool) $event->plan, 404);
        $read = fn () => ['camera_from' => $event->cameraOpensAt()?->format('Y-m-d H:i'), 'camera_until' => $event->cameraClosesAt()?->format('Y-m-d H:i'), 'camera_closed_at' => $event->camera_closed_at?->setTimezone(config('admin.timezone'))->format('Y-m-d H:i')];
        $before = $read();
        CameraHours::change($request, $event);

        if ($changes = Audit::diff($before, $read())) {
            Audit::activity('event_updated', $event->name, $changes);
        }

        Inertia::flash('done', 'saved');

        return back();
    }

    public function updateCard(Request $request, Event $event): RedirectResponse
    {
        $switch = ['sometimes', 'required', 'boolean:strict'];
        $data = $request->validate([
            // Hanya medan yang dihantar diubah, supaya perubahan pelanggan pada masa yang sama kekal.
            ...array_map(fn (array $rules) => ['sometimes', ...$rules], EventForm::card($event)),
            'card' => ['sometimes', 'nullable', 'string', Rule::in([...array_column(People::cards(), 'slug'), $event->card])],
            'song_id' => ['sometimes', 'nullable', 'integer', function (string $field, mixed $value, callable $fail) use ($event) {
                if ($value !== $event->song_id && ! Song::query()->available()->whereKey($value)->exists()) {
                    $fail(__('validation.exists', ['attribute' => 'song']));
                }
            }],
            ...array_fill_keys(['rsvp_on', 'wishes_on', 'gift_on', 'map_on', 'count_on'], $switch),
        ]);

        if (array_key_exists('programme', $data)) {
            $data['programme'] = EventForm::programme($data['programme']);
        }

        $this->change($event, $data, self::CARD);

        return back();
    }

    public function file(Event $event, string $file): HttpResponse
    {
        $path = $event->$file;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, max-age=604800', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * Gambar kad atau QR DuitNow. Tanpa fail, yang lama dibuang.
     */
    public function updateFile(Request $request, Event $event, string $file): RedirectResponse
    {
        $image = $request->isMethod('delete') ? null : $request->validate(['image' => ['required', ...EventForm::IMAGE]])['image'];
        $old = $event->$file;
        $event->update([$file => $image?->store("kad/$event->id", 'local')]);
        Storage::disk('local')->delete(array_filter([$old]));
        Audit::activity('event_updated', $event->name, [['field' => $file, 'old' => $old !== null, 'new' => $image !== null]]);
        Inertia::flash('done', 'saved');

        return back();
    }

    /**
     * Lanjutkan album, atau simpan gambarnya selama-lamanya. Tempoh yang dibayar tidak boleh dipendekkan di sini.
     */
    public function updateAlbum(Request $request, Event $event): RedirectResponse
    {
        abort_unless($event->album_days > 0, 404);
        $first = $this->paidAlbumEnd($event);
        $data = $request->validate([
            'until' => [$first ? 'required' : 'prohibited', 'date_format:Y-m-d', ...$first ? ["after_or_equal:{$first->toDateString()}", "before_or_equal:{$first->addYears(10)->toDateString()}"] : []],
            'keep' => ['required', 'boolean:strict'],
        ]);
        $read = fn () => ['album_until' => $event->albumUntil()?->toDateString(), 'album_keep' => $event->album_keep];
        $before = $read();
        $event->forceFill([
            'album_keep' => $data['keep'],
            ...$first ? ['album_extra' => (int) round($first->diffInDays(CarbonImmutable::createFromFormat('!Y-m-d', $data['until'], config('admin.timezone'))))] : [],
        ])->save();

        if ($changes = Audit::diff($before, $read())) {
            Audit::activity('event_album_updated', $event->name, $changes);
        }

        Inertia::flash('done', 'saved');

        return back();
    }

    public function storeRsvp(Request $request, Event $event): RedirectResponse
    {
        $rsvp = $event->rsvps()->create([...$data = $this->rsvpData($request), 'max' => max(4, $data['pax']), 'answered_at' => $data['reply'] === Rsvp::WAIT ? null : now(), 'by_staff' => true]);
        Audit::activity('event_rsvp_added', $event->name, [['field' => 'party', 'old' => null, 'new' => "$rsvp->name ($rsvp->pax)"]]);
        Inertia::flash('done', 'saved');

        return back();
    }

    public function updateRsvp(Request $request, Event $event, Rsvp $rsvp): RedirectResponse
    {
        $before = "$rsvp->name ($rsvp->pax, $rsvp->reply)";
        $data = $this->rsvpData($request);

        // Tanda hadir bagi setiap nama tidak lagi sah apabila staf mengubah jawapan atau ahlinya.
        if ([$data['name'], $data['reply'], $data['pax'], $data['members']] !== [$rsvp->name, $rsvp->reply, $rsvp->pax, $rsvp->members ?? []]) {
            $data['people'] = null;
            $data['answered_at'] = $data['reply'] === Rsvp::WAIT ? null : now();
            $data['max'] = max($rsvp->max, $data['pax']);
        }

        $rsvp->update($data);
        $after = "$rsvp->name ($rsvp->pax, $rsvp->reply)";

        if ($before !== $after) {
            Audit::activity('event_rsvp_updated', $event->name, [['field' => 'party', 'old' => $before, 'new' => $after]]);
        }

        Inertia::flash('done', 'saved');

        return back();
    }

    public function destroyRsvp(Event $event, Rsvp $rsvp): RedirectResponse
    {
        $rsvp->delete();
        Audit::activity('event_rsvp_deleted', $event->name, [['field' => 'party', 'old' => "$rsvp->name ($rsvp->pax)", 'new' => null]]);
        Inertia::flash('done', 'deleted');

        return back();
    }

    public function updateSeating(Request $request, Event $event): RedirectResponse
    {
        Seating::save($request, $event);
        Audit::activity('event_seating_updated', $event->name);
        Inertia::flash('done', 'saved');

        return back();
    }

    public function media(Request $request, Event $event, Media $media): HttpResponse
    {
        return Album::response($media, $request->boolean('thumb') ? 'thumb' : 'path');
    }

    public function hideMedia(Event $event, Media $media): RedirectResponse
    {
        $media->update(['hidden_at' => $media->hidden_at ? null : now()]);
        Audit::activity($media->hidden_at ? 'event_media_hidden' : 'event_media_shown', $event->name);
        Inertia::flash('done', 'saved');

        return back();
    }

    public function destroyMedia(Event $event, Media $media): RedirectResponse
    {
        $media->delete();
        Audit::activity('event_media_deleted', $event->name);
        Inertia::flash('done', 'deleted');

        return back();
    }

    public function destroy(Event $event): RedirectResponse
    {
        if ($event->orders()->exists() || $event->media()->exists()) {
            throw ValidationException::withMessages(['event' => __('admin.events.keep')]);
        }

        $event->delete();
        Audit::activity('event_deleted', $event->name);
        Inertia::flash('done', 'deleted');

        return to_route('admin.events');
    }

    /**
     * Pakej kamera, "card" untuk kad sahaja, atau null selagi majlis belum dibuka.
     */
    private static function package(Event $event): ?string
    {
        return $event->plan ?? ($event->active ? 'card' : null);
    }

    /**
     * @return array<string, mixed>
     */
    private function details(Event $event): array
    {
        $at = $event->starts_at?->setTimezone(config('admin.timezone'));
        $bought = $event->bought();

        return [
            'values' => ['name' => $event->name, 'type' => $event->type, 'type_name' => $event->type_name ?? '', 'date' => $at?->format('Y-m-d') ?? '', 'time' => $at?->format('H:i') ?? '', 'venue' => $event->venue ?? '', 'guest_limit' => $event->guest_limit, 'open_max' => $event->open_max],
            'types' => People::types(),
            'rights' => [
                'plan' => self::package($event),
                'hall' => $event->hall_display,
                'video' => $event->recap_on,
                'given' => $event->given_plan !== null || $event->given_hall || $event->given_recap,
                'bought' => ['plan' => $bought['plan'] ?? ($bought['active'] ? 'card' : null), 'hall' => $bought['hall'], 'video' => $bought['video']],
                // Pakej yang lebih pendek daripada yang sudah dibayar tidak menambah apa-apa.
                'plans' => collect(config('site.plans'))->only(self::plans($event))->map(fn (array $plan, string $key) => ['key' => $key, 'days' => $key === $event->given_plan ? $event->given_days : $plan['days']])
                    ->filter(fn (array $plan) => $plan['key'] === $bought['plan'] || $plan['days'] > $bought['days'])->values(),
                'order' => $event->covered_by ? $event->coveredBy->only(['id', 'number']) : null,
            ],
            'camera' => $event->plan ? [
                'values' => [...$event->only(self::CAMERA), 'album_at' => $event->album_at?->setTimezone(config('admin.timezone'))->format('Y-m-d\TH:i') ?? ''],
                'shots' => collect([...config('site.camera.shots'), $event->shots])->unique()->sort()->values(),
                'tones' => array_map(fn (string $tone) => ['key' => $tone, 'name' => __("tone.$tone")], Album::TONES),
                'styles' => HallScreen::STYLES,
                'frames' => ShareFrame::STYLES,
                'video' => Recap::available($event),
            ] : null,
            'hours' => $event->plan ? [...CameraHours::of($event), 'note' => $event->cameraNote(), 'steps' => CameraHours::HOURS] : null,
            'album' => $event->album_days ? [
                'first' => $this->paidAlbumEnd($event)?->toDateString(),
                'until' => $event->albumUntil()?->toDateString(),
                'keep' => $event->album_keep,
                'on' => (bool) config('site.album.delete'),
                'any' => $event->media()->exists(),
                'grace' => config('site.album.grace'),
                'keptUntil' => AlbumLife::keptUntil($event)?->toDateString(),
                'warnedAt' => $event->album_warned_at?->toIso8601String(),
                'lastWarnedAt' => $event->album_last_warned_at?->toIso8601String(),
                'deletedAt' => $event->album_deleted_at?->toIso8601String(),
                'obstacle' => AlbumLife::obstacle($event),
            ] : null,
            'deletable' => ! $event->orders()->exists() && ! $event->media()->exists(),
        ];
    }

    /**
     * Hari terakhir album mengikut tempahan sahaja, tanpa hari yang ditambah oleh staf.
     */
    private function paidAlbumEnd(Event $event): ?CarbonImmutable
    {
        return $event->localStart()?->startOfDay()->addDays($event->album_days);
    }

    /**
     * @return array<string, mixed>
     */
    private function card(Event $event): array
    {
        $card = app(Invitation::class)->design($event);

        return [
            'values' => [...$event->only(self::CARD), 'programme' => $event->programme ?? []],
            'locales' => array_map(fn (array $locale) => $locale['name'], [...site_locales(), ...array_intersect_key(config('site.locales'), [$event->locale => true])]),
            'files' => array_map(fn (?string $path) => $path ? substr(md5($path), 0, 8) : null, $event->only(['photo', 'gift_qr'])),
            'cards' => People::cards(),
            'current' => $card ? ['name' => $card['names'][app()->getLocale()] ?? $card['names']['en'], 'code' => $card['code'], 'art' => $card['art']] : null,
            'songs' => Song::query()->available()->orWhere('id', $event->song_id)->orderBy('title')->get(['id', 'title']),
            'views' => $event->views,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rsvp(Event $event): array
    {
        $rows = $event->rsvps()->orderBy('name')->get();
        $yes = $rows->where('reply', Rsvp::YES);

        return [
            'parties' => $rows->map(fn (Rsvp $rsvp) => Seating::party($rsvp, $event)),
            'limit' => $event->guest_limit,
            'totals' => [
                'yes' => $yes->sum('pax'), 'maybe' => $rows->where('reply', 'maybe')->sum('pax'), 'no' => $rows->where('reply', Rsvp::NO)->count(),
                'wait' => $rows->where('reply', Rsvp::WAIT)->count(),
                'unseated' => $yes->sum(fn (Rsvp $rsvp) => $rsvp->unseated()),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function album(Event $event, Request $request): array
    {
        $kind = in_array($request->query('kind'), Media::KINDS, true) ? $request->query('kind') : null;

        return [
            'kind' => $kind,
            'counts' => $event->media()->toBase()->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind'),
            'size' => (int) $event->media()->sum('size'),
            'media' => Paging::of($event->media()->when($kind, fn (Builder $query) => $query->where('kind', $kind))->orderByDesc('id')->paginate(60)->withQueryString(), fn (Media $media) => [
                'id' => $media->id, 'kind' => $media->kind, 'guest' => $media->guest, 'table' => $media->table_label,
                'hidden' => $media->hidden_at !== null, 'hasThumb' => $media->thumb !== null || $media->kind === 'photo', 'at' => $media->created_at->toIso8601String(),
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function seating(Event $event): array
    {
        return Seating::data($event);
    }

    /**
     * @return array<string, mixed>
     */
    private function payment(Event $event): array
    {
        return [
            'orders' => Order::query()->with(['customer', 'event', 'items'])
                ->where(fn (Builder $query) => $query->where('event_id', $event->id)->orWhere('id', $event->covered_by))
                ->orderByDesc('id')->get()->map(OrderController::row(...)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rsvpData(Request $request): array
    {
        $request->merge(['phone' => Customer::normalise($request->input('phone'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'digits_between:9,15'],
            'reply' => ['required', Rule::in(Rsvp::REPLIES)],
            'pax' => ['required', 'integer:strict', 'between:1,30'],
            'members' => ['present', 'array', 'max:29'],
            'members.*' => ['string', 'max:80'],
            'wish' => ['nullable', 'string', 'max:500'],
        ]);

        // Setiap ahli yang dinamakan mesti dikira.
        $data['pax'] = max($data['pax'], count($data['members']) + 1);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<int, string>  $fields
     */
    private function change(Event $event, array $values, array $fields): void
    {
        $read = fn () => array_map(fn (mixed $value) => match (true) {
            $value instanceof CarbonImmutable => $value->setTimezone(config('admin.timezone'))->format('Y-m-d H:i'),
            is_array($value) => implode(', ', array_map(fn (array $row) => "$row[time] $row[what]", $value)),
            default => $value,
        }, $event->only($fields));
        $before = $read();
        $event->update($values);
        $event->refresh();

        if ($changes = Audit::diff($before, $read())) {
            Audit::activity('event_updated', $event->name, $changes);
        }

        Inertia::flash('done', 'saved');
    }

    /**
     * Pakej yang boleh dibuka untuk acara ini. Kamera sahaja hanya untuk acara tanpa kad.
     *
     * @return list<string>
     */
    private static function plans(Event $event): array
    {
        return array_values(array_filter(array_keys(config('site.plans')), fn (string $plan) => $plan !== 'camera' || $event->camera_only));
    }
}
