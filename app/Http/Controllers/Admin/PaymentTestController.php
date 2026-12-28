<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Chip;
use App\Support\PaymentTester;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class PaymentTestController extends Controller
{
    public function __invoke(Request $request, Chip $chip, PaymentTester $tester): RedirectResponse
    {
        abort_unless($chip->ready() && ! $chip->simulated(), 404);

        // FPX tidak menerima bayaran di bawah RM1. Had atas menjaga staf yang tersilap taip dengan kunci sebenar.
        $data = $request->validate(['amount' => ['required', 'numeric', 'decimal:0,2', 'between:1,50']]);

        try {
            $test = $tester->start((int) round($data['amount'] * 100), $request->user('staff')->email, $request->root());
        } catch (Throwable $error) {
            Audit::security('payment_tested', 'RM'.$data['amount'], status: 'bad');

            throw ValidationException::withMessages(['payment' => $tester->reason($error)]);
        }

        Audit::security('payment_tested', 'RM'.$data['amount']);

        return redirect()->to($request->root()."/integrations?tab=chip&payment=$test->token");
    }
}
