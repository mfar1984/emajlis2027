<?php

namespace App\Support;

use App\Models\ChipTest;
use App\Models\Payment;
use App\Models\WebhookCall;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;
use Throwable;

/**
 * Bayaran ujian sebenar melalui CHIP, dengan kunci yang disimpan.
 */
class PaymentTester
{
    /** Webhook biasanya tiba dalam beberapa saat. Selepas ini ia dianggap tidak sampai. */
    private const WEBHOOK_WAIT = 120;

    public function __construct(private readonly Chip $chip) {}

    /**
     * CHIP menentukan ujian atau sebenar daripada kunci itu sendiri, dan memberitahunya sebelum sesiapa membayar.
     */
    public function start(int $amount, string $email, string $panel): ChipTest
    {
        $token = Str::lower(Str::random(24));
        $purchase = $this->chip->createTest($amount, $email, "$panel/integrations?tab=chip&payment=$token");

        return ChipTest::query()->create([
            'token' => $token, 'reference' => $purchase['id'], 'amount' => $amount, 'is_test' => (bool) ($purchase['is_test'] ?? false),
            'status' => Payment::PENDING, 'checkout_url' => $purchase['checkout_url'],
        ]);
    }

    /**
     * Tanya CHIP keadaan bayaran ini jika ia belum berakhir.
     *
     * @return string|null Sebab CHIP tidak dapat ditanya
     */
    public function check(ChipTest $test): ?string
    {
        if ($test->status !== Payment::PENDING) {
            return null;
        }

        try {
            $purchase = $this->chip->purchase($test->reference);
        } catch (Throwable $error) {
            return $this->reason($error);
        }

        $state = $purchase['status'] ?? '';
        $attempt = $purchase['transaction_data']['attempts'][0] ?? null;
        $problem = $attempt['error']['message'] ?? $attempt['error']['code'] ?? null;
        $paid = in_array($state, Sales::PAID_STATES, true);

        // Semakan bertindih boleh selesai tidak ikut turutan. Jawapan lama tidak boleh menindih bayaran yang sudah diterima.
        ChipTest::query()->whereKey($test->id)->where('status', Payment::PENDING)->update([
            'status' => match (true) {
                $paid => Payment::DONE,
                $state === 'error' => Payment::FAILED,
                in_array($state, Sales::ENDED_STATES, true) => Payment::CANCELLED,
                default => Payment::PENDING,
            },
            'method' => $paid ? ($purchase['transaction_data']['payment_method'] ?? $attempt['payment_method'] ?? null) : null,
            'detail' => ! $paid && is_string($problem) ? Str::limit($problem, 240) : null,
            'paid_at' => $paid ? (isset($purchase['payment']['paid_on']) ? now()->setTimestamp((int) $purchase['payment']['paid_on']) : now()) : null,
        ]);
        $test->refresh();

        return null;
    }

    /**
     * @return 'off'|'received'|'waiting'|'missing'
     */
    public function webhook(ChipTest $test): string
    {
        return match (true) {
            WebhookCall::query()->where('reference', $test->reference)->where('event', 'purchase.paid')->exists() => 'received',
            blank(config('services.chip.webhook_key')) => 'off',
            $test->paid_at?->gt(now()->subSeconds(self::WEBHOOK_WAIT)) => 'waiting',
            default => 'missing',
        };
    }

    /**
     * Buang keputusan ujian apabila kunci ditukar. Halaman bayaran yang masih terbuka dibatalkan dengan kunci lamanya dahulu.
     */
    public function forget(?string $secret): void
    {
        $current = config('services.chip.secret');
        config(['services.chip.secret' => $secret]);

        foreach (ChipTest::query()->where('status', Payment::PENDING)->where('created_at', '>', now()->subHour())->pluck('reference') as $reference) {
            rescue(fn () => $this->chip->cancel($reference));
        }

        config(['services.chip.secret' => $current]);
        ChipTest::query()->delete();
    }

    public function reason(Throwable $error): string
    {
        $message = $error->getMessage();

        if ($error instanceof RequestException) {
            $body = $error->response->json('__all__');
            $said = $body['message'] ?? $body[0]['message'] ?? $error->response->reason();
            $message = 'HTTP '.$error->response->status().': '.(is_string($said) ? $said : '');
        }

        return Str::limit(str_replace((string) config('services.chip.secret'), '••••', $message), 240);
    }
}
