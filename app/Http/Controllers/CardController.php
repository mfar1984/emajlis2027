<?php

namespace App\Http\Controllers;

use App\Support\CardCatalog;
use App\Support\QrSvg;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CardController extends Controller
{
    public function __construct(private readonly CardCatalog $catalog) {}

    public function index(): View
    {
        return view('marketing.cards', ['cards' => $this->catalog->mixed()]);
    }

    /**
     * Draf hanya boleh dibuka melalui pautan pratonton daripada panel admin.
     */
    public function show(Request $request, string $card): View
    {
        return view('marketing.card', [
            'card' => $request->hasValidSignature() ? $this->catalog->everything()->get($card) ?? abort(404) : $this->card($card),
            'qr' => QrSvg::make(lroute('demo')),
        ]);
    }

    private function card(string $slug): array
    {
        return $this->catalog->find($slug) ?? abort(404);
    }
}
