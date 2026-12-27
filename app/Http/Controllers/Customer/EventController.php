<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Support\CardCatalog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(Request $request, CardCatalog $catalog): View
    {
        $customer = $request->user('customer');

        return view('customer.events', [
            'customer' => $customer,
            'draft' => Draft::read($request),
            'cards' => $catalog->everything(),
            'events' => $customer->events()->with(['orders' => fn ($orders) => $orders->with('customer')->latest('id')])->latest('id')->get(),
        ]);
    }
}
