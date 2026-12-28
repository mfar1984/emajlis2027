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

        $test->update([
            'status' => match (true) {
                $paid => Payment::DONE,
                $state === 'error' => Payment::FAILED,
                in_array($state, Sales::ENDED_STATES, true) => Payment::CANCELLED,
                default => Payment::PENDING,
            },
            'method' => $paid ? ($purchase['transaction_data']['payment_method'] ?? $attempt['payment_method'] ?? null) : null,
            'detail' => ! $paid && is_string($problem) ? Str::limit($problem, 240) : null,
            'paid_at' => $paid ? now() : null,
        ]);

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
