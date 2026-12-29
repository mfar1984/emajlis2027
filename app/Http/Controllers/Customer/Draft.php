<?php

namespace App\Http\Controllers\Customer;

use App\Support\CardCatalog;
use Illuminate\Http\Request;

/**
 * Kad atau acara kamera sahaja (card null) yang sedang ditempah, disimpan dalam sesi sehingga pelanggan mendaftar dan memilih pakej.
 */
class Draft
{
    private const KEY = 'draft';

    /**
     * @param  array{card: ?string, type: string, name: string, date: ?string, time: ?string, venue: ?string}  $draft
     */
    public static function save(Request $request, array $draft): void
    {
        $request->session()->put(self::KEY, $draft);
    }

    /**
     * Null jika tiada, atau jika kad atau pakej Kamera sahaja sudah tidak dijual.
     *
     * @return array{card: ?string, type: string, name: string, date: ?string, time: ?string, venue: ?string}|null
     */
    public static function read(Request $request): ?array
    {
        $draft = $request->session()->get(self::KEY);

        return $draft && ($draft['card'] === null ? config('site.plans.camera.on') : app(CardCatalog::class)->find($draft['card'])) ? $draft : null;
    }

    /**
     * Cap draf yang dipaparkan pada halaman pakej. Tab lain mungkin sudah menggantikan draf itu dengan kad lain.
     *
     * @param  array<string, ?string>  $draft
     */
    public static function stamp(array $draft): string
    {
        return md5(json_encode($draft));
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}
