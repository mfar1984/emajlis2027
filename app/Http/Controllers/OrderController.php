<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Support\Chip;
use App\Support\Sales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/**
 * Halaman tempahan pelanggan. Token dalam pautan ialah kuncinya, jadi halaman ini tidak memerlukan log masuk.
 */
class OrderController extends Controller
{
    public function __construct(private readonly Sales $sales, private readonly Chip $chip) {}

    public function show(Request $request, string $token): Response
    {
        $order = $this->find($token);

        // Pelanggan kadang-kadang kembali sebelum webhook CHIP tiba.
        if ($request->boolean('kembali') && $order->status === Order::PENDING && $payment = $this->open($order)) {
            try {
                $this->sales->check($payment);
                $order->refresh();
            } catch (Throwable $error) {
                report($error);
            }
        }

        return response()->view('marketing.order', [
            'order' => $order,
            'payment' => $this->open($order),
            'canPay' => $order->status === Order::PENDING && $this->chip->ready() && $order->customer->email,
        ])->withHeaders(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function pay(string $token): RedirectResponse
    {
        $order = $this->find($token);
        abort_unless($this->chip->ready(), 503);

        return redirect()->away($this->sales->payUrl($order));
    }

    private function find(string $token): Order
    {
        return Order::query()->with(['customer', 'event', 'items'])->where('token', $token)->firstOrFail();
    }

    private function open(Order $order): ?Payment
    {
        return $order->payments()->incoming()->where('provider', Payment::CHIP)->where('status', Payment::PENDING)->latest('id')->first();
    }
}
