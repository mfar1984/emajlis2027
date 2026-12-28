<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AlbumLife;
use App\Support\Audit;
use App\Support\Post;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    private const TABS = ['general', 'company', 'languages', 'albums', 'email'];

    public function index(Request $request, Settings $settings): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'general';

        return Inertia::render('Settings', [
            'tab' => $tab,
            'values' => $settings->values($tab),
            'album' => $tab === 'albums' ? ['mail' => Post::ready(), 'waiting' => AlbumLife::waiting(), 'notice' => AlbumLife::NOTICE, 'last' => AlbumLife::LAST] : null,
            'siteLocales' => collect(config('site.locales'))->map(fn (array $locale) => $locale['name']),
        ]);
    }

    public function update(Request $request, Settings $settings, string $tab): RedirectResponse
    {
        abort_unless(in_array($tab, self::TABS, true), 404);

        if ($tab === 'general') {
            $request->merge(['whatsapp' => $this->phone($request->input('whatsapp'))]);
        }

        $data = $request->validate($this->rules($tab));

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
    private function rules(string $tab): array
    {
        return match ($tab) {
            'general' => [
                'name' => ['required', 'string', 'max:40'],
                'whatsapp' => ['present', 'nullable', 'string', 'regex:/^\d{9,15}$/'],
                'tiktok' => ['present', 'nullable', 'string', 'url:https', 'max:200'],
                'instagram' => ['present', 'nullable', 'string', 'url:https', 'max:200'],
                'maintenance' => ['required', 'boolean:strict'],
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
