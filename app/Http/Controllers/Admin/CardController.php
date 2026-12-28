<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\CardCatalog;
use App\Support\CardStudio;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            ...$values,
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
                'animated' => $card['motion'] !== null,
                'removable' => $this->catalog->shipped($slug) === null && ! $card['active'],
                // Pautan bertanda tangan, supaya draf boleh dilihat tanpa membukanya kepada umum.
                'preview' => URL::temporarySignedRoute('main.kad-digital.kad', now()->addHours(2), ['card' => $slug]),
            ] : null,
            'from' => $from,
            'values' => $values,
            'cover' => $slug ? $card['art'] : null,
            'fallback' => asset('images/'.config("site.cards.{$values['events'][0]}.image").'.webp'),
            'sample' => ['name' => 'Aiman & Farah', 'kind' => __('kad.wedding.kind')],
            'starts' => $slug ? [] : $this->catalog->everything()->map(fn (array $other) => ['slug' => $other['slug'], 'name' => $this->catalog->name($other)])->values(),
            'themes' => $this->catalog->themes(),
            'events' => collect(config('site.events'))->map(fn (array $event, string $key) => __("events.$key")),
            'fonts' => CardCatalog::FONTS,
            'openings' => CardCatalog::OPENINGS,
            'locales' => $this->locales(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?string $slug): array
    {
        $codes = $this->catalog->everything()->except($slug ?? [])->pluck('code')->map(fn (string $code) => mb_strtolower($code))->all();
        $colours = array_keys(CardCatalog::COLOURS);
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
            'font' => ['required', Rule::in(CardCatalog::FONTS)],
            'opening' => ['required', Rule::in(CardCatalog::OPENINGS)],
            'top' => ['required', 'integer', 'between:0,80'],
            'bottom' => ['required', 'integer', 'between:0,80'],
            'colours' => ['required', 'array:'.implode(',', $colours), 'required_array_keys:'.implode(',', $colours)],
            'colours.*' => ['required', 'regex:/^#[0-9a-f]{6}$/i'],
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
            'top' => (int) $data['top'],
            'bottom' => (int) $data['bottom'],
            'active' => (bool) $data['active'],
            // Majlis pertama dipaparkan dalam katalog, jadi susunan pilihan staf dikekalkan.
            'events' => array_values($data['events']),
            'names' => $this->ordered($data['names']),
            'stories' => $this->ordered($data['stories']),
            'colours' => array_map('strtolower', array_replace(array_fill_keys($colours, ''), $data['colours'])),
        ];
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
            'animated' => $card['motion'] !== null,
        ];
    }
}
