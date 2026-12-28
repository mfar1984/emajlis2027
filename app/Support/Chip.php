<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * CHIP Collect API. Semua jumlah dalam sen. Ralat HTTP dibaling sebagai RequestException,
 * dan sambungan yang terputus sebagai ConnectionException.
 *
 * @see https://docs.chip-in.asia/chip-collect/overview/quickstart
 */
class Chip
{
    public const EVENTS = [
        'purchase.paid', 'purchase.payment_failure', 'purchase.cancelled', 'purchase.pending_refund',
        'purchase.refund_failure', 'payment.refunded', 'payment.charged_back', 'payment.chargeback_reversed',
    ];

    public function ready(): bool
    {
        return filled(config('services.chip.secret')) && filled(config('services.chip.brand_id'));
    }

    /**
     * Benar bagi halaman bayaran ujian, yang tidak menghubungi CHIP langsung.
     */
    public function simulated(): bool
    {
        return false;
    }

    /**
     * @return array<string, mixed> Purchase, dengan checkout_url untuk pelanggan
     */
    public function create(Order $order): array
    {
        return $this->http()->post('/purchases/', [
            'brand_id' => config('services.chip.brand_id'),
            'reference' => $order->number,
            'client' => array_filter([
                'email' => $order->customer->email,
                'full_name' => $order->customer->name,
                'phone' => $order->customer->phone ? '+'.$order->customer->phone : null,
            ]),
            'purchase' => [
                'currency' => 'MYR',
                'products' => [['name' => config('site.name').' '.$order->number, 'price' => $order->total, 'quantity' => 1]],
            ],
            'success_redirect' => $order->url().'?back=1',
            'failure_redirect' => $order->url().'?back=1',
            'cancel_redirect' => $order->url(),
        ])->throw()->json();
    }

    /**
     * Bayaran ujian dari panel admin. Halaman bayarannya tamat selepas sejam.
     *
     * @return array<string, mixed>
     */
    public function createTest(int $amount, string $email, string $back): array
    {
        return $this->http()->post('/purchases/', [
            'brand_id' => config('services.chip.brand_id'),
            'reference' => 'TEST',
            'client' => ['email' => $email],
            'purchase' => ['currency' => 'MYR', 'products' => [['name' => config('site.name').' test', 'price' => $amount, 'quantity' => 1]]],
            'due' => now()->addHour()->timestamp,
            'due_strict' => true,
            'success_redirect' => $back,
            'failure_redirect' => $back,
            'cancel_redirect' => $back,
        ])->throw()->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function purchase(string $id): array
    {
        return $this->http()->get("/purchases/$id/")->throw()->json();
    }

    /**
     * Selepas ini purchase itu tidak lagi boleh dibayar.
     *
     * @return array<string, mixed>
     */
    public function cancel(string $id): array
    {
        return $this->http()->post("/purchases/$id/cancel/")->throw()->json();
    }

    /**
     * @return array<string, mixed> Payment jika selesai, atau Purchase berstatus pending_refund jika bank masih memproses
     */
    public function refund(string $id, int $amount): array
    {
        return $this->http()->post("/purchases/$id/refund/", ['amount' => $amount])->throw()->json();
    }

    /**
     * @return array<string, mixed> Webhook, dengan public_key untuk mengesahkan setiap panggilan
     */
    public function createWebhook(string $url): array
    {
        return $this->http()->post('/webhooks/', ['title' => config('site.name'), 'callback' => $url, 'events' => self::EVENTS])->throw()->json();
    }

    public function removeWebhook(string $id): void
    {
        $this->http()->delete("/webhooks/$id/")->throwUnlessStatus(fn (int $status) => $status < 300 || $status === 404);
    }

    /**
     * Tandatangan RSA PKCS#1 v1.5 SHA-256 ke atas badan mentah permintaan.
     */
    public function signed(string $body, ?string $signature): bool
    {
        $key = config('services.chip.webhook_key') ? openssl_pkey_get_public(config('services.chip.webhook_key')) : false;
        $raw = base64_decode((string) $signature, true);

        return $key && $raw && openssl_verify($body, $raw, $key, OPENSSL_ALGO_SHA256) === 1;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('services.chip.url'))->withToken(config('services.chip.secret'))->acceptJson()->timeout(20)->connectTimeout(8);
    }
}
