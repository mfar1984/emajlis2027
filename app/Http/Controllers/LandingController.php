<?php

namespace App\Http\Controllers;

use App\Support\QrSvg;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function home(): View
    {
        return view('marketing.home', ['qr' => QrSvg::make(lroute('demo'))]);
    }

    /**
     * Demo penuh belum dibina, jadi pautan QR membuka kamera cubaan di laman utama.
     */
    public function demo(): RedirectResponse
    {
        return redirect()->to(lroute('home').'#demo');
    }

    public function upcoming(string $page): Response
    {
        return response()->view('marketing.upcoming', ['title' => __(config("site.upcoming.$page.1"))]);
    }
}
