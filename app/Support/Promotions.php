<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Promotion;

/**
 * Menyemak satu kod dan mengira diskaunnya.
 */
class Promotions
{
    /**
     * Dalam transaksi, baris kod dikunci supaya had penggunaan tidak dilebihi oleh dua tempahan serentak.
     *
     * @param  iterable<int, array<string, mixed>|OrderItem>  $lines  Baris tempahan. Kad yang percuma dengan kamera berharga 0
     * @param  int  $off  Potongan lain yang sudah dibuat, dalam sen
     * @param  Order|null  $except  Tempahan yang sedang diubah, supaya ia tidak dikira sebagai penggunaan lain
     * @return array{0: Promotion, 1: int} Kod dan diskaunnya dalam sen
     *
     * @throws PromoError
     */
    public function quote(string $code, Customer $customer, string $type, iterable $lines, int $off = 0, ?Order $except = null): array
    {
        $promotion = Promotion::query()->where('code', Promotion::normalise($code))->lockForUpdate()->first() ?? throw new PromoError('unknown');
        $users = $promotion->uses()->when($except, fn ($query) => $query->whereKeyNot($except->id))->lockForUpdate()->pluck('customer_id');

        match ($promotion->state($users->count())) {
            'paused' => throw new PromoError('unknown'),
            'ended' => throw new PromoError('ended'),
            'full' => throw new PromoError('full'),
            'scheduled' => throw new PromoError('scheduled', ['date' => $promotion->starts_on->locale(app()->getLocale())->isoFormat('LL')]),
            default => null,
        };

        if ($promotion->once && $users->contains($customer->id)) {
            throw new PromoError('used');
        }

        if (! $promotion->suits($type)) {
            throw new PromoError('occasion', ['event' => __("occasions.$promotion->occasion")]);
        }

        $all = $fits = 0;

        foreach ($lines as $line) {
            $all += $line['price'];
            $fits += in_array($promotion->applies_to, [Promotion::ALL, $line['kind']], true) ? $line['price'] : 0;
        }

        if ($all <= $off) {
            throw new PromoError('free');
        }

        if ($fits === 0) {
            throw new PromoError($promotion->applies_to);
        }

        $base = min($fits, $all - $off);

        return [$promotion, $promotion->kind === Promotion::PERCENT ? (int) round($base * $promotion->value / 100) : min($promotion->value, $base)];
    }
}
