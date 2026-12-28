<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\Seating;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Susun meja datang bersama kamera. Tanpanya, tetamu bebas memilih tempat duduk.
 */
class SeatingController extends Controller
{
    public function show(Event $event): Response|View
    {
        return $event->plan
            ? Inertia::render('Seating', ['url' => lroute('urus.meja', ['event' => $event]), 'print' => lroute('urus.meja.cetak', ['event' => $event]), 'locked' => ! $event->may('tables', true), 'data' => Seating::data($event)])->withViewData(['event' => $event])
            : view('customer.seating-locked', ['event' => $event]);
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        abort_unless((bool) $event->plan, 403);
        Seating::save($request, $event);
        Inertia::flash('done', 'saved');

        return back();
    }

    public function print(Event $event): Response
    {
        abort_unless((bool) $event->plan, 404);

        return Inertia::render('Print', ['name' => $event->name, 'back' => lroute('urus.meja', ['event' => $event]), 'data' => Seating::data($event)])->withViewData(['event' => $event, 'print' => true]);
    }
}
