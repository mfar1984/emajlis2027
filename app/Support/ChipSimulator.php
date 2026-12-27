<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * CHIP tiruan untuk mencuba tempahan sebelum akaun CHIP ada. Jawapannya berbentuk sama seperti API sebenar,
 * jadi Sales tidak tahu bezanya. Setiap bayaran ditanda is_test dan tidak dikira sebagai jualan.
 */
class ChipSimulator extends Chip
{
    public const PAID = 'paid';

    public const FAILED = 'error';

    public const PREFIX = 'ujian-';

    public static function wanted(): bool
    {
        return config('services.chip.simulate') && ! app()->isProduction()
            && blank(config('services.chip.secret')) && blank(config('services.chip.brand_id'));
    }

    public function ready(): bool
    {
        return true;
    }

    public function simulated(): bool
    {
        return true;
    }

    public function create(Order $order): array
    {
        $id = self::PREFIX.Str::lower(Str::random(24));

        return $this->store([
            'id' => $id,
            'status' => 'created',
            'is_test' => true,
            'reference' => $order->number,
            'purchase' => ['total' => $order->total, 'currency' => 'MYR'],
            'checkout_url' => lroute('bayaran-ujian', ['id' => $id], $order->customer->preferredLocale()),
            'success_redirect' => $order->url().'?kembali=1',
            'failure_redirect' => $order->url().'?kembali=1',
            'cancel_redirect' => $order->url(),
        ]);
    }

    public function purchase(string $id): array
    {
        return Cache::get("chip-$id") ?? ['id' => $id, 'status' => 'expired'];
    }

    public function cancel(string $id): array
    {
        $purchase = $this->purchase($id);

        return $purchase['status'] === 'created' ? $this->store([...$purchase, 'status' => 'cancelled']) : $purchase;
    }

    public function refund(string $id, int $amount): array
    {
        return ['type' => 'payment', 'id' => self::PREFIX.Str::lower(Str::random(24))];
    }

    public function createWebhook(string $url): array
    {
        throw new RuntimeException('CHIP is simulated.');
    }

    /**
     * Pilihan pelawat pada halaman bayaran ujian. Purchase yang sudah berakhir tidak berubah lagi.
     *
     * @return array<string, mixed>
     */
    public function finish(string $id, string $status): array
    {
        $purchase = $this->purchase($id);

        if ($purchase['status'] !== 'created') {
            return $purchase;
        }

        return $this->store([...$purchase, 'status' => $status, 'transaction_data' => ['payment_method' => 'fpx', 'attempts' => [
            ['successful' => $status === self::PAID, 'payment_method' => 'fpx', 'error' => $status === self::PAID ? null : ['message' => 'Simulated failure']],
        ]]]);
    }

    /**
     * @param  array<string, mixed>  $purchase
     * @return array<string, mixed>
     */
    private function store(array $purchase): array
    {
        Cache::put("chip-{$purchase['id']}", $purchase, now()->addDays(60));

        return $purchase;
    }
}
