<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\CardPageController;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\Audit;
use App\Support\CardCatalog;
use App\Support\CardLook;
use App\Support\CardStudio;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CardController extends Controller
{
    private const TABS = ['published', 'drafts', 'themes', 'occasions'];

    public function __construct(private readonly CardCatalog $catalog, private readonly CardStudio $studio) {}

    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'published';
        $cards = $this->catalog->everything();
        $published = $cards->where('active', true);

        return Inertia::render('Cards', [
            'tab' => $tab,
            'counts' => ['published' => $published->count(), 'drafts' => $cards->count() - $published->count(), 'themes' => count($this->catalog->themes())],
            'cards' => in_array($tab, ['published', 'drafts'], true) ? $cards->where('active', $tab === 'published')->map($this->tile(...))->values() : [],
            'themes' => $tab === 'themes' ? collect($this->catalog->themeNames())->map(fn (array $names, string $key) => [
                'key' => $key,
                'names' => $names,
                'name' => $this->catalog->themes()[$key],
                'cards' => $cards->where('theme', $key)->count(),
                'min' => $cards->where('theme', $key)->min('price'),
                'max' => $cards->where('theme', $key)->max('price'),
                'removable' => $this->studio->ownsTheme($key) && ! $cards->contains('theme', $key),
            ])->values() : [],
            'occasions' => $tab === 'occasions' ? collect($this->catalog->occasions())->map(fn (string $event, string $occasion) => [
                'key' => $occasion,
                'name' => __("occasions.$occasion"),
                'group' => __("events.$event"),
                'image' => asset('images/kecil-'.config("site.events.$event.main").'.webp'),
                'cards' => $published->filter(fn (array $card) => in_array($event, $card['events'], true))->count(),
                'url' => lroute('kad-digital', ['event' => $occasion]),
            ])->values() : [],
            'locales' => $this->locales(),
        ]);
    }

    public function create(Request $request): Response
    {
        $from = $this->catalog->everything()->has((string) $request->query('from')) ? $request->query('from') : $this->catalog->everything()->keys()->first();
        $values = $this->studio->values($from);

        return $this->form(null, $from, [
            // Kad baharu tidak membawa adegan 3D kad asal.
            ...CardLook::plain($values),
            'code' => '',
            'names' => array_fill_keys(array_keys(config('site.locales')), ''),
            'stories' => array_fill_keys(array_keys(config('site.locales')), ''),
            'active' => false,
        ]);
    }

    public function edit(string $card): Response
    {
        abort_unless($this->catalog->everything()->has($card), 404);

        return $this->form($card, null, $this->studio->values($card));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['from' => ['required', Rule::in($this->catalog->everything()->keys())]]);
        $slug = $this->studio->create($this->validated($request, null), $request->input('from'), $request->file('cover'));

        Audit::activity('card_created', $this->label($slug));
        Inertia::flash('done', 'saved');

        return to_route('admin.cards.edit', $slug);
    }

    public function update(Request $request, string $card): RedirectResponse
    {
        abort_unless($this->catalog->everything()->has($card), 404);

        $before = $this->studio->values($card);
        $this->studio->update($card, $this->validated($request, $card), $request->file('cover'));
        $changes = Audit::diff($this->flat($before), $this->flat($this->studio->values($card)));

        if ($request->hasFile('cover')) {
            $changes[] = ['field' => 'cover', 'old' => null, 'new' => $request->file('cover')->getClientOriginalName()];
        }

        if ($changes) {
            Audit::activity('card_updated', $this->label($card), $changes);
        }

        Inertia::flash('done', 'saved');

        return back();
    }

    public function destroy(string $card): RedirectResponse
    {
        abort_unless($this->catalog->everything()->has($card), 404);

        $label = $this->label($card);
        $this->studio->delete($card);

        Audit::activity('card_deleted', $label);
        Inertia::flash('done', 'deleted');

        return to_route('admin.cards', ['tab' => 'drafts']);
    }

    public function storeTheme(Request $request): RedirectResponse
    {
        $key = $this->studio->saveTheme(null, $this->themeNames($request));

        Audit::activity('card_theme_created', $this->catalog->themeNames()[$key]['ms']);
        Inertia::flash('done', 'saved');

        return back();
    }

    public function updateTheme(Request $request, string $theme): RedirectResponse
    {
        $before = $this->catalog->themeNames()[$theme] ?? abort(404);
        $names = $this->themeNames($request);
        $this->studio->saveTheme($theme, $names);

        if ($changes = Audit::diff(['name' => implode(', ', $before)], ['name' => implode(', ', $names)])) {
            Audit::activity('card_theme_updated', $names['ms'], $changes);
        }

        Inertia::flash('done', 'saved');

        return back();
    }

    public function destroyTheme(string $theme): RedirectResponse
    {
        abort_unless($this->studio->ownsTheme($theme) && ! $this->catalog->everything()->contains('theme', $theme), 403);

        $name = $this->catalog->themeNames()[$theme]['ms'];
        $this->studio->deleteTheme($theme);

        Audit::activity('card_theme_deleted', $name);
        Inertia::flash('done', 'deleted');

        return back();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function form(?string $slug, ?string $from, array $values): Response
    {
        $card = $this->catalog->everything()->get($slug ?? $from);

        return Inertia::render('CardForm', [
            'card' => $slug ? [
                'slug' => $slug,
                'name' => $this->catalog->name($card),
                'animated' => $card['motion'] !== null || $card['scene'] !== null,
                'removable' => $this->catalog->shipped($slug) === null && ! $card['active'],
                // Pautan bertanda tangan, supaya draf boleh dilihat tanpa membukanya kepada umum.
                'preview' => URL::temporarySignedRoute('main.kad-digital.kad', now()->addHours(2), ['card' => $slug]),
            ] : null,
            'from' => $from,
            'values' => $values,
            'starts' => $slug ? [] : $this->catalog->everything()->map(fn (array $other) => ['slug' => $other['slug'], 'name' => $this->catalog->name($other)])->values(),
            'themes' => $this->catalog->themes(),
            'events' => collect(config('site.events'))->map(fn (array $event, string $key) => __("events.$key")),
            'fonts' => array_map(fn (array $font) => str_replace(' Variable', '', $font[0]), CardLook::FONTS),
            'openings' => $this->named('studio.open', [...$slug && $card['scene'] ? [CardLook::SCENE] : [], ...CardLook::OPENINGS]),
            'seals' => $this->named('studio.seal', [...$slug && $card['scene'] ? [CardLook::SCENE] : [], ...CardCatalog::seals()]),
            'marks' => $this->named('studio.mark', array_keys(CardLook::MARKS)),
            'motifs' => $this->catalog->everything()->where('motif', '!=', 'none')->map(fn (array $other) => $this->catalog->name($other)),
            'locales' => $this->locales(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?string $slug): array
    {
        $codes = $this->catalog->everything()->except($slug ?? [])->pluck('code')->map(fn (string $code) => mb_strtolower($code))->all();
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z]{1,6}\d{1,6}$/', function (string $attribute, string $value, Closure $fail) use ($codes) {
                if (in_array(mb_strtolower($value), $codes, true)) {
                    $fail('validation.unique')->translate();
                }
            }],
            'price' => ['required', 'integer', 'between:0,9999'],
            'theme' => ['required', Rule::in(array_keys($this->catalog->themes()))],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['distinct', Rule::in(array_keys(config('site.events')))],
            ...$this->looks($slug),
            'active' => ['required', 'boolean'],
            'cover' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240', Rule::dimensions()->minWidth(600)->minHeight(1000)->maxWidth(4000)->maxHeight(6000)],
            ...collect(array_keys(config('site.locales')))->flatMap(fn (string $locale) => [
                "names.$locale" => ['required', 'string', 'max:60'],
                "stories.$locale" => ['required', 'string', 'max:300'],
            ]),
        ]);

        // Laman utama dibina di sekeliling empat reka bentuk ini.
        if ($slug && ! $data['active'] && in_array($slug, config('site.card_designs'), true)) {
            throw ValidationException::withMessages(['active' => __('admin.cards.on_home')]);
        }

        // Borang yang membawa gambar menghantar semua nilai sebagai teks.
        return [
            ...$data,
            'code' => $data['code'] ?? $this->studio->nextCode($data['theme']),
            'price' => (int) $data['price'],
            'active' => (bool) $data['active'],
            ...$this->tidy($data),
            // Majlis pertama dipaparkan dalam katalog, jadi susunan pilihan staf dikekalkan.
            'events' => array_values($data['events']),
            'names' => $this->ordered($data['names']),
            'stories' => $this->ordered($data['stories']),
        ];
    }

    /**
     * Peraturan bagi rupa asal, dikongsi oleh borang dan pratonton.
     *
     * @return array<string, array<int, mixed>>
     */
    private function looks(?string $slug): array
    {
        $scene = $this->catalog->everything()->get($slug ?? '')['scene'] ?? null ? [CardLook::SCENE] : [];
        $colours = implode(',', array_keys(CardCatalog::COLOURS));

        return [
            'font' => ['required', Rule::in(array_keys(CardLook::FONTS))],
            'opening' => ['required', Rule::in([...$scene, ...CardLook::OPENINGS])],
            'motif' => ['present', 'nullable', Rule::in([...$this->catalog->everything()->keys()->all(), 'none'])],
            'seal' => ['required', Rule::in([...$scene, ...CardCatalog::seals()])],
            'mark' => ['present', 'nullable', Rule::in(array_keys(CardLook::MARKS))],
            'seal_colour' => ['present', 'nullable', 'string', 'regex:/^#[0-9a-f]{6}$/iD'],
            'top' => ['required', 'integer', 'between:0,80'],
            'bottom' => ['required', 'integer', 'between:0,80'],
            'colours' => ['required', "array:$colours", "required_array_keys:$colours"],
            'colours.*' => ['required', 'string', 'regex:/^#[0-9a-f]{6}$/iD'],
        ];
    }

    /**
     * Borang yang membawa gambar menghantar semua nilai sebagai teks.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function tidy(array $data): array
    {
        return [
            ...Arr::only($data, ['font', 'opening', 'seal', 'mark', 'motif']),
            'seal_colour' => $data['seal_colour'] ? strtolower($data['seal_colour']) : null,
            'top' => (int) $data['top'],
            'bottom' => (int) $data['bottom'],
            'colours' => array_map('strtolower', array_replace(array_fill_keys(array_keys(CardCatalog::COLOURS), ''), $data['colours'])),
        ];
    }

    /**
     * Kad tetamu yang sebenar dengan nilai borang yang belum disimpan.
     */
    public function preview(Request $request, CardPageController $page): HttpResponse
    {
        $data = $request->validate([
            ...$this->looks($request->boolean('new') ? null : $request->string('card')->toString()),
            'card' => ['required', Rule::in($this->catalog->everything()->keys())],
            'new' => ['required', 'boolean'],
            'event' => ['required', Rule::in(array_keys(config('site.events')))],
            // Gambar yang baru dipilih, dalam pelayar staf sendiri.
            'cover' => ['nullable', 'string', 'regex:~^blob:https?://[\w.:-]+/[\w-]+$~D'],
        ]);
        $locale = isset(site_locales()[app()->getLocale()]) ? app()->getLocale() : config('site.default_locale');
        $sample = $this->catalog->sample($data['event']);
        $event = new Event(['name' => $sample['name'], 'type' => array_search($data['event'], $this->catalog->occasions(), true), 'hosts' => $sample['by'], 'locale' => $locale, 'venue' => $sample['venue'], 'address' => $sample['place'], 'starts_at' => now()->addMonths(2)->setTime(3, 0),
            'programme' => array_map(fn (string $time, array $row) => ['time' => str_replace('.', ':', $time), 'what' => $row['what']], config("site.cards.{$data['event']}.times"), $sample['programme']), 'rsvp_on' => true, 'wishes_on' => true, 'map_on' => true, 'count_on' => true, 'gift_on' => false]);
        $event->slug = 'contoh';
        $event->draft = $this->studio->draft($this->tidy($data), $data['card'], (bool) $data['new'], $data['cover'] ?? null);

        return $page->preview($event);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private function named(string $group, array $keys): array
    {
        return collect($keys)->mapWithKeys(fn (string $key) => [$key => __("$group.$key")])->all();
    }

    /**
     * @return array<string, string>
     */
    private function themeNames(Request $request): array
    {
        return $this->ordered($request->validate(collect(array_keys(config('site.locales')))->mapWithKeys(fn (string $locale) => ["names.$locale" => ['required', 'string', 'max:40']])->all())['names']);
    }

    /**
     * @param  array<string, string>  $text
     * @return array<string, string>
     */
    private function ordered(array $text): array
    {
        return array_replace(array_fill_keys(array_keys(config('site.locales')), ''), $text);
    }

    /**
     * @return array<string, string>
     */
    private function locales(): array
    {
        return array_map(fn (array $locale) => $locale['name'], config('site.locales'));
    }

    private function label(string $slug): string
    {
        $card = $this->catalog->everything()->get($slug);

        return "{$card['names']['ms']} ({$card['code']})";
    }

    /**
     * Nilai yang boleh dibaca dalam log.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function flat(array $values): array
    {
        return [
            ...$values,
            'names' => implode(', ', $values['names']),
            'stories' => implode(' / ', $values['stories']),
            'events' => implode(', ', $values['events']),
            'colours' => implode(' ', $values['colours']),
        ];
    }

    /**
     * @param  array<string, mixed>  $card
     * @return array<string, mixed>
     */
    private function tile(array $card): array
    {
        return [
            'slug' => $card['slug'],
            'code' => $card['code'],
            'name' => $this->catalog->name($card),
            'price' => $card['price'],
            'theme' => $this->catalog->themes()[$card['theme']],
            'thumb' => $card['thumb'],
            'colours' => ['wall' => $card['colours']['wall'], 'paper' => $card['colours']['paper'], 'ink' => $card['colours']['ink'], 'line' => $card['colours']['line']],
            'animated' => $card['motion'] !== null || $card['scene'] !== null,
        ];
    }
}
