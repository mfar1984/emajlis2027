<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

/**
 * Halaman susun meja pelanggan memakai pelan React yang sama seperti panel admin, jadi ia menerima teks yang sama.
 */
class SeatingPanel extends Middleware
{
    protected $rootView = 'customer.seating';

    private const TEXT = ['common', 'events', 'halls', 'toast', 'errors'];

    public function share(Request $request): array
    {
        $locale = app()->getLocale();

        return [
            ...parent::share($request),
            'locale' => $locale,
            'timezone' => config('admin.timezone'),
            // Teks yang belum diterjemah dalam satu bahasa dipaparkan dalam bahasa Inggeris.
            'text' => Inertia::once(fn () => array_intersect_key(array_replace_recursive(trans('admin', locale: 'en'), (array) trans('admin', locale: $locale)), array_flip(self::TEXT)))->as("seating-text-$locale"),
        ];
    }
}
