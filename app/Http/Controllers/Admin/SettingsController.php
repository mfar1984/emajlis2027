<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Staff;
use App\Support\AlbumLife;
use App\Support\Audit;
use App\Support\Post;
use App\Support\Settings;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    private const TABS = ['general', 'security', 'company', 'languages', 'albums', 'email'];

    public function index(Request $request, Settings $settings): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'general';

        return Inertia::render('Settings', [
            'tab' => $tab,
            'values' => $settings->values($tab),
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

        $changes = $settings->save($tab, $data);

        if ($changes) {
            Audit::activity('settings_updated', $tab, $changes);
        }

        Inertia::flash('done', 'saved');

        return back();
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
                'maintenance' => ['required', 'boolean:strict'],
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
            'company' => [
                'company' => ['present', 'nullable', 'string', 'max:120'],
                'ssm' => ['present', 'nullable', 'string', 'max:60'],
                'address' => ['present', 'nullable', 'string', 'max:300'],
                'email' => ['present', 'nullable', 'email', 'max:255'],
                'hours' => ['present', 'nullable', 'string', 'max:120'],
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
