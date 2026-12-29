<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Promotion;
use App\Support\Chip;
use App\Support\PromoError;
use App\Support\QrSvg;
use App\Support\Sales;
use App\Support\SalesError;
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
        if ($request->boolean('back') && $order->status === Order::PENDING && $payment = $this->open($order)) {
            try {
                $this->sales->check($payment);
                $order->refresh();
            } catch (Throwable $error) {
                report($error);
            }
        }

        return response()->view('marketing.order', [
            'qr' => $order->status === Order::PAID && $order->event->camera_only && $order->event->active ? QrSvg::make($order->event->cameraUrl()) : null,
            'order' => $order,
            'payment' => $this->open($order),
            'canPay' => $order->status === Order::PENDING && $this->chip->ready() && $order->customer->email,
            'code' => $code = $order->takesCode() ? Promotion::normalise($request->string('code')->limit(40, '')) : '',
            'codeError' => $code ? $this->codeError($order, $code) : null,
        ])->withHeaders(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function pay(string $token): RedirectResponse
    {
        $order = $this->find($token);
        abort_unless($this->chip->ready(), 503);

        return redirect()->away($this->sales->payUrl($order));
    }

    /**
     * Halaman ini tiada sesi, jadi kod yang ditolak dibawa dalam alamat dan sebabnya dikira semula oleh show().
     */
    public function code(Request $request, string $token): RedirectResponse
    {
        $order = $this->find($token);
        $code = Promotion::normalise($request->string('code')->limit(40, ''));

        if (! $order->takesCode() || ! $code) {
            return redirect()->to($order->url());
        }

        try {
            $this->sales->applyCode($order, $code);
        } catch (PromoError) {
            return redirect()->to($order->url().'?'.http_build_query(['code' => $code]));
        } catch (SalesError) {
            // Baru sahaja dibayar atau dibatalkan. Halaman tempahan menunjukkan keadaannya.
        } catch (Throwable $error) {
            report($error);

            return redirect()->to($order->url().'?error=1');
        }

        return redirect()->to($order->url());
    }

    private function codeError(Order $order, string $code): ?string
    {
        try {
            $this->sales->quote($order, $code);
        } catch (PromoError $error) {
            return $error->text();
        }

        return null;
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
