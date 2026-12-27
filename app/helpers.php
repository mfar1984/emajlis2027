<?php

if (! function_exists('site_locales')) {
    /**
     * Bahasa laman hadapan yang dihidupkan dalam panel admin. BM sentiasa ada.
     */
    function site_locales(): array
    {
        return array_diff_key(config('site.locales'), array_flip(array_diff(config('site.hidden_locales'), ['ms'])));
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

if (! function_exists('lroute')) {
    /**
     * URL laluan pemasaran dalam bahasa semasa, atau dalam bahasa yang diberi.
     */
    function lroute(string $name, array $parameters = [], ?string $locale = null): string
    {
        return route(($locale ?? app()->getLocale()).'.'.$name, $parameters);
    }
}

if (! function_exists('lcurrent')) {
    /**
     * Halaman semasa dalam bahasa lain. Halaman ralat tiada laluan, jadi ia kembali ke laman utama.
     */
    function lcurrent(string $locale): string
    {
        $route = request()->route();
        $prefix = app()->getLocale().'.';

        if (! $route || ! str_starts_with((string) $route->getName(), $prefix)) {
            return lroute('home', [], $locale);
        }

        // Borang (POST, PUT, DELETE) tidak boleh dibuka sebagai halaman, jadi halaman pada alamat yang sama digunakan.
        $name = in_array('GET', $route->methods(), true) ? $route->getName() : (app('router')->getRoutes()->get('GET')[$route->uri()] ?? null)?->getName();

        if (! $name) {
            return lroute('home', [], $locale);
        }

        return lroute(substr($name, strlen($prefix)), array_intersect_key($route->parameters(), array_flip($route->parameterNames())), $locale);
    }
}
