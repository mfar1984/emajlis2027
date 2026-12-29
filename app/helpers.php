<?php

if (! function_exists('site_locales')) {
    /**
     * Bahasa laman hadapan yang dihidupkan dalam panel admin. Bahasa asal sentiasa ada, dan berada di atas senarai.
     */
    function site_locales(): array
    {
        $locales = config('site.locales');
        $default = config('site.default_locale');

        return [$default => $locales[$default], ...array_diff_key($locales, array_flip(config('site.hidden_locales')))];
    }
}

if (! function_exists('plan_terms')) {
    /**
     * Nombor sebuah pakej untuk teks laman hadapan, supaya teks sentiasa sama dengan tetapan.
     *
     * @return array<string, int>
     */
    function plan_terms(string $plan): array
    {
        return [
            'days' => config("site.plans.$plan.days"),
            'events' => config("site.plans.$plan.events"),
            'more' => config("site.plans.$plan.price") - config('site.plans.basic.price'),
        ];
    }
}

if (! function_exists('plan_name')) {
    /**
     * Nama pakej kamera. Nama yang ditulis dalam panel admin mengatasi nama asal.
     */
    function plan_name(string $plan, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return config("site.plans.$plan.names.$locale") ?: __("pricing.$plan.name", locale: $locale);
    }
}

if (! function_exists('lroute')) {
    /**
     * URL laluan awam dalam bahasa semasa, atau dalam bahasa yang diberi. Bahasa asal tiada awalan pada alamatnya.
     */
    function lroute(string $name, array $parameters = [], ?string $locale = null, bool $absolute = true): string
    {
        $locale ??= app()->getLocale();

        return route(($locale === config('site.default_locale') ? 'main' : $locale).'.'.$name, $parameters, $absolute);
    }
}

if (! function_exists('lcurrent')) {
    /**
     * Halaman semasa dalam bahasa lain. Halaman ralat tiada laluan, jadi ia kembali ke laman utama.
     */
    function lcurrent(string $locale, bool $query = false): string
    {
        $route = request()->route();
        [$group] = explode('.', (string) $route?->getName());

        if ($group !== 'main' && ! array_key_exists($group, config('site.locales'))) {
            return lroute('home', [], $locale);
        }

        // Borang (POST, PUT, DELETE) tidak boleh dibuka sebagai halaman, jadi halaman pada alamat yang sama digunakan.
        $name = in_array('GET', $route->methods(), true) ? $route->getName() : (app('router')->getRoutes()->get('GET')[$route->uri()] ?? null)?->getName();

        if (! $name) {
            return lroute('home', [], $locale);
        }

        $parameters = array_intersect_key($route->parameters(), array_flip($route->parameterNames()));

        return lroute(substr($name, strlen($group) + 1), $query && request()->isMethodSafe() ? [...request()->query(), ...$parameters] : $parameters, $locale);
    }
}

if (! function_exists('site_image')) {
    /**
     * Logo, ikon atau gambar perkongsian yang dimuat naik dalam panel admin, atau gambar asal. Logo asal dilukis dalam Blade, jadi ia null.
     */
    function site_image(string $kind): ?string
    {
        $file = config("site.images.$kind") ?: ['logo' => null, 'icon' => 'favicon.svg', 'share' => 'images/og-cover.jpg'][$kind];

        return $file ? asset($file) : null;
    }
}

if (! function_exists('site_description')) {
    /**
     * Penerangan laman untuk Google. Ayat yang ditulis dalam panel admin hanya untuk bahasa asal; bahasa lain memakai terjemahannya sendiri.
     */
    function site_description(): string
    {
        $own = app()->getLocale() === config('site.default_locale') ? config('site.description') : null;

        return $own ?: __('meta.description', ['price' => config('site.plans.basic.price')]);
    }
}
