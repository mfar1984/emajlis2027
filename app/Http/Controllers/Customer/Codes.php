<?php

namespace App\Http\Controllers\Customer;

use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Promotion;
use App\Support\PromoError;
use App\Support\Promotions;
use App\Support\Sales;
use App\Support\SalesError;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Kod promo dalam borang pembelian pelanggan. Dengan kod, pelanggan melihat jumlah baharu pada halaman
 * tempahan dahulu. Tanpa kod, mereka terus ke halaman bayaran.
 */
class Codes
{
    public static function read(Request $request): ?string
    {
        $code = $request->input('code');

        return is_string($code) && Promotion::normalise($code) !== '' ? Promotion::normalise(mb_substr($code, 0, 40)) : null;
    }

    /**
     * Semak kod sebelum tempahan lama dibatalkan, supaya kod yang salah tidak menghilangkan tempahan itu.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public static function check(Order $replaced, array $lines, ?string $code, int $discount = 0): void
    {
        if (! $code) {
            return;
        }

        try {
            app(Promotions::class)->quote($code, $replaced->customer, $replaced->event->type, $lines, $discount, $replaced);
        } catch (PromoError $error) {
            throw ValidationException::withMessages(['code' => $error->text()]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    public static function order(Sales $sales, Event $event, array $lines, ?string $code, int $discount = 0): string
    {
        try {
            $order = $sales->order($event->customer, $event, $lines, $discount, code: $code);
        } catch (PromoError $error) {
            throw ValidationException::withMessages(['code' => $error->text()]);
        }

        return $code ? $order->url() : $sales->payUrl($order);
    }

    /**
     * Tempahan belum bayar yang dibuka semula, mungkin dengan kod baharu.
     */
    public static function pay(Sales $sales, Order $order, ?string $code): string
    {
        if (! $code) {
            return $sales->payUrl($order);
        }

        if ($order->promo_code !== $code) {
            try {
                $sales->applyCode($order, $code);
            } catch (PromoError $error) {
                throw ValidationException::withMessages(['code' => $error->text()]);
            } catch (SalesError) {
                // Baru sahaja dibayar atau dibatalkan. Halaman tempahan menunjukkan keadaannya.
            } catch (Throwable $error) {
                report($error);

                return $order->url().'?error=1';
            }
        }

        return $order->url();
    }

    /**
     * Beli satu tambahan, contohnya skrin dewan, untuk majlis yang sudah ada kamera.
     * Kunci bagi setiap majlis, kerana dua peranti mempunyai dua sesi dan boleh membuat dua tempahan serentak.
     */
    public static function addon(Sales $sales, Event $event, string $addon, ?string $code): RedirectResponse
    {
        return Cache::lock("beli-$addon-$event->id", 60)->block(30, fn () => redirect()->away(self::checkout($sales, $event, $addon, $code)));
    }

    private static function checkout(Sales $sales, Event $event, string $addon, ?string $code): string
    {
        $lines = $sales->lines(null, null, [$addon]);
        $total = array_sum(array_column($lines, 'price'));

        // Tempahan tambahan ini yang belum dibayar digunakan semula, atau diganti jika harganya sudah berubah.
        foreach ($event->orders()->with('items')->where('status', Order::PENDING)->get() as $order) {
            if ($order->items->where('kind', OrderItem::ADDON)->where('item', $addon)->isEmpty()) {
                continue;
            }

            // Tempahan yang disusun oleh staf bersama item lain kekal dengan harga yang sudah dipersetujui.
            if ($order->beforePromo() === $total || $order->items->count() > 1) {
                return self::pay($sales, $order, $code);
            }

            self::check($order, $lines, $code);

            try {
                $sales->cancel($order);
            } catch (SalesError) {
                return $order->url();
            }
        }

        return self::order($sales, $event, $lines, $code);
    }
}
