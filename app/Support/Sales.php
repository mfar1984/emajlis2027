<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\Staff;
use App\Notifications\Receipt;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Semua perubahan status tempahan dan wang berlaku di sini, sama ada dimulakan oleh staf, pelanggan atau CHIP.
 */
class Sales
{
    private const PAID_STATES = ['paid', 'cleared', 'settled', 'refunded', 'pending_refund', 'chargeback'];

    private const ENDED_STATES = ['cancelled', 'expired', 'error', 'blocked'];

    /** Dua tempahan serentak dengan kod yang sama boleh berebut kunci pangkalan data. */
    private const ATTEMPTS = 3;

    /** Lebih lama daripada dua panggilan CHIP yang tamat masa (20 saat setiap satu). */
    private const LOCK_SECONDS = 60;

    public function __construct(private readonly Chip $chip, private readonly CardCatalog $catalog, private readonly Promotions $promotions) {}

    /**
     * Baris tempahan dengan harga semasa. Kad percuma apabila pakej kamera diambil.
     *
     * @param  array<int, string>  $addons
     * @return array<int, array<string, mixed>>
     */
    public function lines(?string $card, ?string $plan, array $addons): array
    {
        $lines = [];

        if ($plan) {
            $terms = config("site.plans.$plan");
            $lines[] = $this->line(OrderItem::PLAN, $plan, (new OrderItem(['kind' => OrderItem::PLAN, 'item' => $plan]))->label('en'), $terms['price'], $terms['price'], ['days' => $terms['days'], 'events' => $terms['events']]);
        }

        if ($card && $design = $this->catalog->find($card)) {
            $lines[] = $this->line(OrderItem::CARD, $card, $design['names']['en'], $design['price'], $plan ? 0 : $design['price']);
        }

        foreach ($addons as $addon) {
            $option = config("site.addons.$addon");
            $lines[] = $this->line(OrderItem::ADDON, $addon, (new OrderItem(['kind' => OrderItem::ADDON, 'item' => $addon]))->label('en'), $option['price'], $option['price'], isset($option['days']) ? ['days' => $option['days']] : null);
        }

        return $lines;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     *
     * @throws PromoError
     */
    public function order(Customer $customer, Event $event, array $lines, int $discount = 0, ?string $note = null, ?Staff $staff = null, ?string $code = null): Order
    {
        return DB::transaction(function () use ($customer, $event, $lines, $discount, $note, $staff, $code) {
            $total = array_sum(array_column($lines, 'price')) - $discount;
            $order = Order::query()->create([
                'customer_id' => $customer->id,
                'event_id' => $event->id,
                'staff_id' => $staff?->id,
                'discount' => $discount,
                'total' => $total,
                ...$code ? $this->promo($total, $this->promotions->quote($code, $customer, $event->type, $lines, $discount)) : [],
                'note' => $note,
            ]);
            $order->items()->createMany($lines);

            if ($order->total === 0) {
                $this->settle($order);
            }

            return $order;
        }, self::ATTEMPTS);
    }

    /**
     * Guna kod pada tempahan yang belum dibayar, dan gantikan kod sebelumnya jika ada. Halaman bayaran CHIP
     * dengan jumlah lama ditutup, tetapi hanya selepas kod itu didapati sah.
     *
     * @throws PromoError
     * @throws SalesError
     */
    public function applyCode(Order $order, string $code): void
    {
        Cache::lock("checkout-$order->id", self::LOCK_SECONDS)->block(20, function () use ($order, $code) {
            $this->quote($order, $code);
            $this->close($order);

            DB::transaction(function () use ($order, $code) {
                $order = $this->lock($order);
                throw_if($order->status !== Order::PENDING, new SalesError('not_pending'));
                $order->update($this->promo($order->beforePromo(), $this->quote($order, $code)));

                if ($order->total === 0) {
                    $this->settle($order);
                }
            }, self::ATTEMPTS);
        });

        $order->refresh();
    }

    /**
     * @return array{0: Promotion, 1: int}
     *
     * @throws PromoError
     */
    public function quote(Order $order, string $code): array
    {
        throw_if($order->staff_id && $order->discount, new PromoError('agreed'));

        return $this->promotions->quote($code, $order->customer, $order->event->type, $order->items, $order->discount, $order);
    }

    /**
     * @param  array{0: Promotion, 1: int}  $quote
     * @return array<string, mixed>
     */
    private function promo(int $total, array $quote): array
    {
        [$promotion, $off] = $quote;

        return [
            'promotion_id' => $promotion->id, 'promo_code' => $promotion->code, 'promo_discount' => $off,
            'reward' => $promotion->partner_kind ? $promotion->reward : 0, 'total' => $total - $off,
        ];
    }

    /**
     * Halaman bayaran CHIP untuk tempahan ini. Halaman yang sama digunakan semula selagi ia masih boleh dibayar,
     * supaya pelanggan tidak membayar dua kali.
     */
    public function checkout(Order $order): ?string
    {
        return Cache::lock("checkout-$order->id", self::LOCK_SECONDS)->block(20, function () use ($order) {
            $payment = $this->openPayment($order);

            if ($payment) {
                $this->check($payment);
            }

            $order->refresh();

            if ($order->status !== Order::PENDING) {
                return null;
            }

            if ($payment?->refresh()->status === Payment::PENDING) {
                return $payment->checkout_url;
            }

            $purchase = $this->chip->create($order);
            $order->payments()->create([
                'provider' => Payment::CHIP, 'reference' => $purchase['id'], 'status' => Payment::PENDING, 'amount' => $order->total,
                'checkout_url' => $purchase['checkout_url'], 'is_test' => (bool) ($purchase['is_test'] ?? false),
            ]);

            return $purchase['checkout_url'];
        });
    }

    /**
     * Halaman yang patut dibuka pelanggan untuk membayar. Jika CHIP tidak dapat dihubungi, halaman tempahan menerangkannya.
     */
    public function payUrl(Order $order): string
    {
        if (! $this->chip->ready()) {
            return $order->url();
        }

        try {
            return $this->checkout($order) ?? $order->url();
        } catch (Throwable $error) {
            report($error);

            return $order->url().'?error=1';
        }
    }

    /**
     * Bayaran yang diterima di luar CHIP.
     */
    public function recordPayment(Order $order, string $method, ?string $reference, Staff $staff): void
    {
        $this->close($order);

        DB::transaction(function () use ($order, $method, $reference, $staff) {
            $order = $this->lock($order);
            throw_if($order->status !== Order::PENDING, new SalesError('not_pending'));

            $order->payments()->create([
                'provider' => Payment::MANUAL, 'status' => Payment::DONE, 'amount' => $order->total, 'method' => $method,
                'detail' => $reference, 'staff_id' => $staff->id, 'completed_at' => now(),
            ]);
            $this->settle($order);
        });
    }

    public function cancel(Order $order): void
    {
        $this->close($order);

        DB::transaction(function () use ($order) {
            $order = $this->lock($order);
            throw_if($order->status !== Order::PENDING, new SalesError('not_pending'));
            $order->forceFill(['status' => Order::CANCELLED, 'cancelled_at' => now()])->save();
        });
    }

    /**
     * Wang ditempah dalam pangkalan data dahulu, kemudian CHIP dihubungi. Jika sambungan terputus, pulangan kekal
     * "sedang diproses" kerana CHIP mungkin telah menerimanya.
     */
    public function refund(Payment $payment, int $amount, string $reason, Staff $staff): Payment
    {
        $refund = DB::transaction(function () use ($payment, $amount, $reason, $staff) {
            $this->lock($payment->order);
            $payment = Payment::query()->findOrFail($payment->id);
            throw_if($amount < 1 || $amount > $payment->refundable(), new SalesError('too_much'));

            return $payment->refunds()->create([
                'order_id' => $payment->order_id, 'provider' => $payment->provider, 'status' => Payment::PENDING, 'amount' => $amount,
                'method' => $payment->method, 'reason' => $reason, 'staff_id' => $staff->id, 'is_test' => $payment->is_test,
            ]);
        });

        if ($payment->provider === Payment::MANUAL) {
            $this->finishRefund($refund, null);

            return $refund;
        }

        try {
            $reply = $this->chip->refund($payment->reference, $amount);

            if (($reply['type'] ?? null) === 'payment') {
                $this->finishRefund($refund, $reply['id']);
            }
        } catch (RequestException $error) {
            // 5xx tidak memberitahu sama ada wang telah dipulangkan, jadi hanya penolakan yang jelas ditanda gagal.
            $refund->update($error->response->clientError()
                ? ['status' => Payment::FAILED, 'detail' => $this->reason($error)]
                : ['detail' => 'HTTP '.$error->response->status()]);
        } catch (Throwable $error) {
            report($error);
            $refund->update(['detail' => 'CHIP: no reply']);
        }

        return $refund;
    }

    /**
     * Tanya CHIP keadaan sebenar satu bayaran.
     */
    public function check(Payment $payment): void
    {
        $payment = $payment->refund_of ? $payment->original : $payment;

        if ($payment->provider === Payment::CHIP) {
            $this->apply($this->chip->purchase($payment->reference));
        }
    }

    /**
     * Selaraskan bayaran dengan satu Purchase daripada CHIP. Selamat dijalankan berulang kali dan dalam sebarang turutan.
     *
     * @param  array<string, mixed>  $purchase
     * @return Order|null Null jika purchase itu bukan milik sistem ini
     */
    public function apply(array $purchase): ?Order
    {
        $payment = Payment::query()->incoming()->where('provider', Payment::CHIP)->where('reference', $purchase['id'] ?? null)->first();

        if (! $payment) {
            return null;
        }

        return DB::transaction(function () use ($payment, $purchase) {
            $order = $this->lock($payment->order);
            $payment->refresh();
            $state = $purchase['status'] ?? '';
            $attempt = $purchase['transaction_data']['attempts'][0] ?? null;

            if (in_array($state, self::PAID_STATES, true) && $payment->status !== Payment::DONE) {
                $total = $purchase['purchase']['total'] ?? null;
                $currency = $purchase['purchase']['currency'] ?? null;

                if ($total !== $payment->amount || $currency !== 'MYR') {
                    throw new RuntimeException("Amount does not match: $currency $total, expected MYR $payment->amount.");
                }

                $payment->update([
                    'status' => Payment::DONE,
                    'method' => $purchase['transaction_data']['payment_method'] ?? $attempt['payment_method'] ?? $payment->method,
                    'detail' => null,
                    'is_test' => (bool) ($purchase['is_test'] ?? $payment->is_test),
                    'completed_at' => isset($purchase['payment']['paid_on']) ? now()->setTimestamp((int) $purchase['payment']['paid_on']) : now(),
                ]);
                $this->settle($order);
            } elseif ($payment->status === Payment::PENDING && in_array($state, self::ENDED_STATES, true)) {
                $payment->update(['status' => $state === 'error' ? Payment::FAILED : Payment::CANCELLED, 'detail' => $this->attemptError($attempt)]);
            } elseif ($payment->status === Payment::PENDING && $attempt && ! ($attempt['successful'] ?? true)) {
                // Purchase masih boleh dibayar selepas cubaan yang gagal.
                $payment->update(['detail' => $this->attemptError($attempt)]);
            }

            $this->matchRefunds($payment, $purchase);

            return $order;
        });
    }

    /**
     * Satu pulangan wang yang disahkan oleh CHIP, termasuk yang dibuat terus dalam portal CHIP.
     *
     * @param  array<string, mixed>  $reply  Payment berjenis refund
     */
    public function applyRefund(array $reply): ?Order
    {
        $payment = Payment::query()->incoming()->where('provider', Payment::CHIP)->where('reference', $reply['related_to']['id'] ?? null)->first();
        $amount = $reply['payment']['amount'] ?? null;

        if (! $payment || ! is_int($amount)) {
            return null;
        }

        return DB::transaction(function () use ($payment, $reply, $amount) {
            $order = $this->lock($payment->order);

            if (Payment::query()->where('provider', Payment::CHIP)->where('reference', $reply['id'])->exists()) {
                return $order;
            }

            $refund = $payment->refunds()->whereNull('reference')->where('amount', $amount)->whereIn('status', [Payment::PENDING, Payment::DONE])->oldest('id')->first()
                ?? $payment->refunds()->create(['order_id' => $order->id, 'provider' => Payment::CHIP, 'status' => Payment::PENDING, 'amount' => $amount, 'method' => $payment->method, 'reason' => 'CHIP', 'is_test' => $payment->is_test]);

            $this->finishRefund($refund, $reply['id']);

            return $order;
        });
    }

    /**
     * Batalkan tempahan yang terlalu lama tidak dibayar.
     */
    public function cancelStale(): int
    {
        $count = 0;

        foreach (Order::query()->where('status', Order::PENDING)->where('created_at', '<', now()->subDays(config('site.order_days')))->lazyById() as $order) {
            try {
                $this->cancel($order);
                Audit::activity('order_expired', $order->number);
                $count++;
            } catch (SalesError) {
                // Baru sahaja dibayar.
            } catch (Throwable $error) {
                // CHIP tidak dapat dihubungi. Cuba lagi pada giliran seterusnya.
                report($error);
            }
        }

        return $count;
    }

    /**
     * Pastikan tiada halaman bayaran CHIP yang masih terbuka sebelum tempahan ditutup dengan cara lain.
     */
    private function close(Order $order): void
    {
        if (! $payment = $this->openPayment($order)) {
            return;
        }

        try {
            $this->apply($this->chip->cancel($payment->reference));
        } catch (RequestException) {
            // CHIP menolak pembatalan apabila purchase itu sudah berakhir atau sudah dibayar.
            $this->check($payment);
            throw_if($payment->refresh()->status === Payment::PENDING, new SalesError('chip_open'));
        }
    }

    private function openPayment(Order $order): ?Payment
    {
        $open = $order->payments()->incoming()->where('provider', Payment::CHIP)->where('status', Payment::PENDING);

        // CHIP sebenar tidak mengenali halaman bayaran ujian yang ditinggalkan sebelum akaunnya disambungkan.
        if (! $this->chip->simulated()) {
            (clone $open)->where('reference', 'like', ChipSimulator::PREFIX.'%')->update(['status' => Payment::CANCELLED]);
        }

        return $open->latest('id')->first();
    }

    /**
     * Tempahan menjadi "paid" walaupun ia sudah dibatalkan, kerana wang pelanggan telah diterima.
     */
    private function settle(Order $order): void
    {
        if ($order->paid_at) {
            return;
        }

        $order->forceFill(['status' => Order::PAID, 'paid_at' => now(), 'cancelled_at' => null])->save();
        $order->event->refreshRights();

        DB::afterCommit(fn () => defer(fn () => $this->sendReceipt($order)));
    }

    public function sendReceipt(Order $order): bool
    {
        return Post::send($order->customer, new Receipt($order));
    }

    private function finishRefund(Payment $refund, ?string $reference): void
    {
        DB::transaction(function () use ($refund, $reference) {
            $order = $this->lock($refund->order);
            $refund->update(['status' => Payment::DONE, 'reference' => $reference ?? $refund->reference, 'detail' => null, 'completed_at' => now()]);

            $returned = $order->payments()->refund()->where('status', Payment::DONE)->sum('amount');
            $received = $order->payments()->incoming()->where('status', Payment::DONE)->sum('amount');

            if ($order->status === Order::PAID && $returned >= $received) {
                $order->forceFill(['status' => Order::REFUNDED])->save();
                Event::query()->where('id', $order->event_id)->orWhere('covered_by', $order->id)->each(fn (Event $event) => $event->refreshRights());
            }
        });
    }

    /**
     * Padankan pulangan yang belum disahkan dengan baki yang dilaporkan oleh CHIP.
     *
     * @param  array<string, mixed>  $purchase
     */
    private function matchRefunds(Payment $payment, array $purchase): void
    {
        $left = $purchase['refundable_amount'] ?? null;

        if (! is_int($left) || $payment->status !== Payment::DONE) {
            return;
        }

        $returned = $payment->amount - $left - (int) $payment->refunds()->where('status', Payment::DONE)->sum('amount');

        foreach ($payment->refunds()->where('status', Payment::PENDING)->oldest('id')->get() as $refund) {
            if ($returned >= $refund->amount) {
                $returned -= $refund->amount;
                $this->finishRefund($refund, null);
            } elseif ($purchase['status'] !== 'pending_refund' && $refund->created_at->lt(now()->subMinutes(10))) {
                $refund->update(['status' => Payment::FAILED, 'detail' => 'CHIP has no record of this refund.']);
            }
        }
    }

    private function lock(Order $order): Order
    {
        return Order::query()->lockForUpdate()->findOrFail($order->id);
    }

    /**
     * @param  array<string, mixed>|null  $terms
     * @return array<string, mixed>
     */
    private function line(string $kind, string $item, string $name, int $list, int $price, ?array $terms = null): array
    {
        return ['kind' => $kind, 'item' => $item, 'name' => $name, 'list_price' => $list * 100, 'price' => $price * 100, 'terms' => $terms];
    }

    /**
     * @param  array<string, mixed>|null  $attempt
     */
    private function attemptError(?array $attempt): ?string
    {
        $message = $attempt['error']['message'] ?? $attempt['error']['code'] ?? null;

        return is_string($message) ? Str::limit($message, 240) : null;
    }

    private function reason(RequestException $error): string
    {
        $body = $error->response->json('__all__');
        $message = $body['message'] ?? $body[0]['message'] ?? $error->response->reason();

        return Str::limit('CHIP: '.(is_string($message) ? $message : 'HTTP '.$error->response->status()), 240);
    }
}
