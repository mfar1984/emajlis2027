<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Mencari kad daripada alamatnya, untuk halaman tetamu yang tiada log masuk.
 */
trait FindsCards
{
    private function find(string $slug): Event
    {
        $event = $this->known(Event::query()->where('slug', $slug)->where('active', true)->first());
        app()->setLocale($event->locale);

        return $event;
    }

    /**
     * Hanya alamat yang salah dikira, supaya kad tidak boleh dicari dengan meneka tetapi tetamu yang berkongsi satu WiFi tidak disekat.
     * Satu IP boleh tersalah 60 kali dalam 10 minit.
     */
    private function known(?Event $event): Event
    {
        $key = 'kad-salah:'.request()->ip();
        abort_if(RateLimiter::tooManyAttempts($key, 60), 429);

        if (! $event) {
            RateLimiter::hit($key, 10 * 60);
            abort(404);
        }

        return $event;
    }
}
