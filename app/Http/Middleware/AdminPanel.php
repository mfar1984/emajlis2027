<?php

namespace App\Http\Middleware;

use App\Models\Staff;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

/**
 * Data yang dikongsi dengan setiap halaman panel admin.
 */
class AdminPanel extends Middleware
{
    protected $rootView = 'admin';

    public function share(Request $request): array
    {
        $staff = $request->user('staff');
        $locale = app()->getLocale();

        return [
            ...parent::share($request),
            'site' => ['name' => config('site.name'), 'url' => config('app.url'), 'locale' => config('site.default_locale')],
            'locale' => $locale,
            'locales' => config('admin.locales'),
            'timezone' => config('admin.timezone'),
            // Teks panel dihantar sekali sahaja bagi setiap bahasa.
            'text' => Inertia::once(fn () => trans('admin'))->as("admin-text-$locale"),
            'me' => $staff ? [
                'id' => $staff->id,
                'name' => $staff->name,
                'email' => $staff->email,
                'role' => $staff->role->name,
                'can' => $staff->role->granted(),
            ] : null,
            // Halaman yang dibiarkan terbuka mengeluarkan staf sendiri. 0 bermaksud tidak dihidupkan.
            'idle' => $staff ? config('admin.security.idle_minutes') : 0,
            'nav' => $staff ? $this->nav($staff) : [],
        ];
    }

    /**
     * Menu yang staf ini tidak boleh lihat tidak dihantar langsung.
     *
     * @return array<int, array{group: string, items: array<int, array<string, mixed>>}>
     */
    private function nav(Staff $staff): array
    {
        return collect(config('admin.groups'))
            ->map(fn (array $modules, string $group) => [
                'group' => $group,
                'items' => collect($modules)
                    ->filter(fn (array $module, string $key) => $staff->allows("$key.view"))
                    ->map(fn (array $module, string $key) => ['key' => $key, 'icon' => $module['icon']])
                    ->values()
                    ->all(),
            ])
            ->filter(fn (array $group) => $group['items'] !== [])
            ->values()
            ->all();
    }
}
