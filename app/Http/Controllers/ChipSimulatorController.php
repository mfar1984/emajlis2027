<?php

namespace App\Http\Controllers;

use App\Support\Chip;
use App\Support\ChipSimulator;
use App\Support\Sales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Menggantikan halaman bayaran CHIP semasa ujian. Tiada wang bergerak, dan halaman ini tidak wujud dalam production.
 */
class ChipSimulatorController extends Controller
{
    public function show(string $id): Response
    {
        return response()->view('marketing.pay-test', ['purchase' => $this->find($this->chip(), $id)])->withHeaders(['Cache-Control' => 'no-store']);
    }

    public function store(Request $request, Sales $sales, string $id): RedirectResponse
    {
        $chip = $this->chip();
        $purchase = $this->find($chip, $id);

        if ($request->input('jawapan') === 'batal') {
            return redirect()->to($purchase['cancel_redirect']);
        }

        $paid = $request->input('jawapan') === 'bayar';
        $purchase = $chip->finish($id, $paid ? ChipSimulator::PAID : ChipSimulator::FAILED);

        // CHIP sebenar memberitahu melalui webhook, walaupun pelanggan tidak kembali ke laman.
        $sales->apply($purchase);

        return redirect()->to($purchase[$paid ? 'success_redirect' : 'failure_redirect']);
    }

    private function chip(): ChipSimulator
    {
        $chip = app(Chip::class);

        return $chip instanceof ChipSimulator ? $chip : abort(404);
    }

    /**
     * @return array<string, mixed>
     */
    private function find(ChipSimulator $chip, string $id): array
    {
        $purchase = $chip->purchase($id);
        abort_unless(isset($purchase['purchase']), 404);

        return $purchase;
    }
}
