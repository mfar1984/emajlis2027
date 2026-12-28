<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\Seating;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pelan dewan percuma untuk setiap majlis, dengan atau tanpa kamera.
 */
class SeatingController extends Controller
{
    public function show(Event $event): Response
    {
        return Inertia::render('Seating', ['url' => lroute('urus.meja', ['event' => $event]), 'print' => lroute('urus.meja.cetak', ['event' => $event]), 'locked' => ! $event->may('tables', true), 'data' => Seating::data($event)])->withViewData(['event' => $event]);
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        Seating::save($request, $event);
        Inertia::flash('done', 'saved');

        return back();
    }

    public function print(Event $event): Response
    {
        return Inertia::render('Print', ['name' => $event->name, 'back' => lroute('urus.meja', ['event' => $event]), 'data' => Seating::data($event)])->withViewData(['event' => $event, 'print' => true]);
    }
}
