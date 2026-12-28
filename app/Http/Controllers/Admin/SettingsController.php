<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BlockedAddress;
use App\Models\Staff;
use App\Support\AlbumLife;
use App\Support\Audit;
use App\Support\BrandImages;
use App\Support\ConfirmPassword;
use App\Support\Firewall;
use App\Support\Post;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    private const TABS = ['general', 'languages', 'email', 'albums', 'security', 'keys', 'attacks'];

    private const KEY_EVENTS = ['integration_saved', 'integration_tested', 'integration_removed', 'webhook_connected'];

    public function index(Request $request, Settings $settings): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'general';
        $me = $request->user('staff');

        return Inertia::render('Settings', [
            'tab' => $tab,
            'values' => [...$settings->values($tab), ...($tab === 'general' ? $settings->values('company') : [])],
            'brand' => $tab === 'general' ? $this->brand() : null,
            'keys' => $tab === 'keys' ? [
                'services' => $me->allows('integrations.view') ? $this->services($settings) : null,
                'recent' => $me->allows('logs.view') ? AuditLog::query()->whereIn('event', self::KEY_EVENTS)->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get()->map(LogController::row(...)) : null,
                'remindChoices' => config('admin.remind_choices'),
            ] : null,
            'attacks' => $tab === 'attacks' ? $this->attacks($request) : null,
            'album' => $tab === 'albums' ? ['mail' => Post::ready(), 'waiting' => AlbumLife::waiting(), 'notice' => AlbumLife::NOTICE, 'last' => AlbumLife::LAST] : null,
            'security' => $tab === 'security' ? $this->security($request) : null,
            'siteLocales' => collect(config('site.locales'))->map(fn (array $locale) => $locale['name']),
        ]);
    }

    public function update(Request $request, Settings $settings, string $tab): RedirectResponse
    {
        abort_unless(in_array($tab, self::TABS, true), 404);

        if ($tab === 'general') {
            $request->merge(['whatsapp' => $this->phone($request->input('whatsapp'))]);
        }

        $data = $request->validate($this->rules($tab, $request));

        // Dibuang sebelum tetapan disimpan. Jika salah satu gagal, tarikh lama tidak boleh hidup semula kemudian.
        if ($tab === 'albums' && $data['delete_albums'] !== config('site.album.delete')) {
            AlbumLife::forget();
        }

        if ($tab === 'keys' && ! $data['confirm_password'] && config('admin.keys.confirm_password')) {
            ConfirmPassword::check($request);
        }

        $company = array_intersect_key($data, $tab === 'general' ? Settings::FIELDS['company'] : []);
        $changes = [...$settings->save($tab, array_diff_key($data, $company)), ...($company ? $settings->save('company', $company) : [])];

        if ($changes) {
            // Mematikan perlindungan perlu kelihatan bersama perkara keselamatan yang lain.
            in_array($tab, ['security', 'keys', 'attacks'], true) ? Audit::security('settings_updated', $tab, $changes) : Audit::activity('settings_updated', $tab, $changes);
        }

        Inertia::flash('done', 'saved');

        return back();
    }

    public function image(Request $request, BrandImages $images, string $kind): RedirectResponse
    {
        abort_unless(in_array($kind, BrandImages::KINDS, true), 404);

        // SVG tidak diterima kerana ia boleh membawa skrip.
        $file = $request->validate(['image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120', 'dimensions:'.($kind === 'icon' ? 'min_width=128,min_height=128,' : 'min_width=60,min_height=20,').'max_width=6000,max_height=6000']])['image'];
        $images->save($kind, $file);

        return $this->imageDone($kind);
    }

    public function resetImage(BrandImages $images, string $kind): RedirectResponse
    {
        abort_unless(in_array($kind, BrandImages::KINDS, true), 404);
        $images->reset($kind);

        return $this->imageDone($kind);
    }

    public function block(Request $request, Firewall $firewall): RedirectResponse
    {
        $ip = $request->validate(['ip' => ['required', 'string', 'ip']])['ip'];
        $address = Firewall::address($ip);

        if ($address === Firewall::address($request->ip())) {
            throw ValidationException::withMessages(['ip' => __('admin.settings.block_self')]);
        }

        if (Firewall::shared($address)) {
            throw ValidationException::withMessages(['ip' => __('admin.settings.block_shared')]);
        }

        $firewall->block($address, Firewall::MANUAL, $request->user('staff')->name);
        Audit::security('address_blocked', $address);
        Inertia::flash('done', 'address_blocked');

        return back();
    }

    public function open(BlockedAddress $blocked, Firewall $firewall): RedirectResponse
    {
        $firewall->open($blocked);
        Audit::security('address_opened', $blocked->address);
        Inertia::flash('done', 'address_opened');

        return back();
    }

    private function imageDone(string $kind): RedirectResponse
    {
        Audit::activity('settings_updated', 'general', [['field' => $kind, 'old' => null, 'new' => __('admin.settings.'.(config("site.images.$kind") ? 'image_changed' : 'image_original'))]]);
        Inertia::flash('done', 'saved');

        return back();
    }

    /**
     * Gambar semasa, dan teks laman utama yang digunakan selagi staf tidak menulis sendiri.
     *
     * @return array<string, mixed>
     */
    private function brand(): array
    {
        $locale = config('site.default_locale');

        return [
            'images' => collect(BrandImages::KINDS)->mapWithKeys(fn (string $kind) => [$kind => ['url' => site_image($kind), 'own' => (bool) config("site.images.$kind")]]),
            'title' => __('meta.title', locale: $locale),
            'description' => __('meta.description', ['price' => config('site.plans.basic.price')], $locale),
            'language' => config("site.locales.$locale.name"),
            'notice' => __('error.503.body', locale: $locale),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function services(Settings $settings): array
    {
        $changed = $settings->changedAt();
        $due = $settings->dueAt();

        return array_map(fn (string $service) => [
            'key' => $service,
            'saved' => $settings->hasSecret($service),
            'ending' => $settings->ending($service),
            'changed' => ($changed[$service] ?? null)?->toIso8601String(),
            'due' => ($due[$service] ?? null)?->toIso8601String(),
        ], array_keys(Settings::SECRETS));
    }

    /**
     * @return array<string, mixed>
     */
    private function attacks(Request $request): array
    {
        $today = CarbonImmutable::now(config('admin.timezone'))->startOfDay();
        $rows = DB::table('attack_counts')->where('day', '>=', $today->subDays(6)->toDateString())->get()->map(fn (object $row) => ['day' => substr($row->day, 0, 10), 'kind' => $row->kind, 'count' => (int) $row->count]);

        return [
            'days' => collect(range(6, 0))->map(fn (int $ago) => ['date' => $day = $today->subDays($ago)->toDateString(), 'count' => $rows->where('day', $day)->sum('count')]),
            'kinds' => collect(Firewall::KINDS)->map(fn (string $kind) => ['key' => $kind, 'count' => $rows->where('kind', $kind)->sum('count')])->sortByDesc('count')->values(),
            'blocked' => BlockedAddress::query()->current()->latest('id')->limit(200)->get()->map(fn (BlockedAddress $row) => [
                'id' => $row->id, 'address' => $row->address, 'reason' => $row->reason, 'actor' => $row->actor, 'until' => $row->expires_at?->toIso8601String(),
            ]),
            'mine' => $request->ip(),
            'afterChoices' => config('admin.block_after_choices'),
            'hourChoices' => config('admin.block_hours_choices'),
            'alarmAt' => Firewall::ALARM_AT,
            'alarmHours' => Firewall::ALARM_HOURS,
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(string $tab, Request $request): array
    {
        return match ($tab) {
            'general' => [
                'name' => ['required', 'string', 'max:40'],
                'whatsapp' => ['present', 'nullable', 'string', 'regex:/^\d{9,15}$/'],
                'tiktok' => ['present', 'nullable', 'string', 'url:https', 'max:200'],
                'instagram' => ['present', 'nullable', 'string', 'url:https', 'max:200'],
                'facebook' => ['present', 'nullable', 'string', 'url:https', 'max:200'],
                'description' => ['present', 'nullable', 'string', 'max:300'],
                'maintenance' => ['required', 'boolean:strict'],
                'notice' => ['present', 'nullable', 'string', 'max:500'],
                'company' => ['present', 'nullable', 'string', 'max:120'],
                'ssm' => ['present', 'nullable', 'string', 'max:60'],
                'address' => ['present', 'nullable', 'string', 'max:300'],
                'email' => ['present', 'nullable', 'email', 'max:255'],
                'hours' => ['present', 'nullable', 'string', 'max:120'],
            ],
            'security' => [
                'require_two_factor' => ['required', 'boolean:strict', function (string $attribute, mixed $value, Closure $fail) use ($request) {
                    // Orang yang mewajibkannya mesti sudah mencubanya sendiri, supaya tiada siapa terkunci di luar.
                    if ($value === true && ! config('admin.security.require_two_factor') && ! $request->user('staff')->hasTwoFactor()) {
                        $fail(__('admin.settings.require_two_factor_self'));
                    }
                }],
                'login_attempts' => ['required', 'integer:strict', 'between:3,20'],
                'lock_minutes' => ['required', 'integer:strict', Rule::in(config('admin.lock_choices'))],
                'idle_minutes' => ['required', 'integer:strict', Rule::in($this->idleChoices())],
                'password_min' => ['required', 'integer:strict', 'between:8,64'],
                'password_mixed' => ['required', 'boolean:strict'],
                'password_numbers' => ['required', 'boolean:strict'],
                'password_symbols' => ['required', 'boolean:strict'],
            ],
            'languages' => [
                'default_locale' => ['required', Rule::in(array_keys(config('admin.locales')))],
                'site_locale' => ['required', Rule::in(array_keys(config('site.locales')))],
                'hidden_locales' => ['present', 'array'],
                'hidden_locales.*' => ['string', 'distinct', Rule::in(array_keys(config('site.locales'))), 'different:site_locale'],
            ],
            'albums' => [
                'delete_albums' => ['required', 'boolean:strict'],
                'album_grace' => ['required', 'integer:strict', 'between:14,365'],
            ],
            'keys' => [
                'confirm_password' => ['required', 'boolean:strict'],
                'mail_changes' => ['required', 'boolean:strict'],
                'daily_check' => ['required', 'boolean:strict'],
                'remind_months' => ['required', 'integer:strict', Rule::in(config('admin.remind_choices'))],
            ],
            'attacks' => [
                'auto_block' => ['required', 'boolean:strict'],
                'block_after' => ['required', 'integer:strict', Rule::in(config('admin.block_after_choices'))],
                'block_hours' => ['required', 'integer:strict', Rule::in(config('admin.block_hours_choices'))],
                'trap' => ['required', 'boolean:strict'],
                'alarm' => ['required', 'boolean:strict'],
            ],
            'email' => [
                'from_name' => ['required', 'string', 'max:80'],
                'from_address' => ['required', 'email', 'max:255'],
                'reply_to' => ['present', 'nullable', 'email', 'max:255'],
            ],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function security(Request $request): array
    {
        return [
            'mine' => $request->user('staff')->hasTwoFactor(),
            'protected' => Staff::query()->where('status', Staff::ACTIVE)->whereNotNull('two_factor_secret')->count(),
            'staff' => Staff::query()->where('status', Staff::ACTIVE)->count(),
            'lockChoices' => config('admin.lock_choices'),
            'idleChoices' => $this->idleChoices(),
        ];
    }

    /**
     * @return array<int, int>
     */
    private function idleChoices(): array
    {
        return array_values(array_filter(config('admin.idle_choices'), fn (int $minutes) => $minutes <= config('session.lifetime')));
    }

    /**
     * Format antarabangsa tanpa tanda, seperti yang diperlukan wa.me: 012-345 6789 menjadi 60123456789.
     */
    private function phone(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $digits = preg_replace('/[\s()+.\-]/', '', $value);

        return $digits === '' ? null : preg_replace('/^0/', '60', $digits);
    }
}
