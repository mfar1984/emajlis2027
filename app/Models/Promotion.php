<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu kod diskaun. Kod yang ada partner memberi ganjaran kepada pemiliknya bagi setiap tempahan berbayar.
 */
#[Fillable(['code', 'kind', 'value', 'applies_to', 'occasion', 'starts_on', 'ends_on', 'max_uses', 'once', 'active', 'partner_kind', 'partner', 'reward'])]
class Promotion extends Model
{
    public const PERCENT = 'percent';

    public const AMOUNT = 'amount';

    public const KINDS = [self::PERCENT, self::AMOUNT];

    public const ALL = 'all';

    /** Kad, pakej kamera, atau semuanya termasuk tambahan. Selain "all", nilainya sama dengan OrderItem::kind. */
    public const APPLIES = [self::ALL, OrderItem::CARD, OrderItem::PLAN];

    public const PARTNERS = ['customer', 'business'];

    protected function casts(): array
    {
        return [
            'value' => 'integer', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'max_uses' => 'integer',
            'once' => 'boolean', 'active' => 'boolean', 'reward' => 'integer',
        ];
    }

    public static function normalise(?string $code): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', '', (string) $code));
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(PromotionPayout::class);
    }

    /**
     * Tempahan yang memegang satu penggunaan. Tempahan belum bayar turut dikira supaya had tidak dilebihi,
     * dan penggunaannya dilepaskan apabila tempahan itu dibatalkan atau dipulangkan.
     */
    public function uses(): HasMany
    {
        return $this->orders()->whereIn('status', [Order::PENDING, Order::PAID]);
    }

    /**
     * Tempahan yang memberi ganjaran: sudah dibayar dengan wang sebenar.
     */
    public function earning(): HasMany
    {
        return $this->orders()->where('status', Order::PAID)->where('total', '>', 0)
            ->whereDoesntHave('payments', fn (Builder $payments) => $payments->where('is_test', true)->where('status', Payment::DONE));
    }

    /**
     * Keadaan kod hari ini di Malaysia. Tarikh tamat ialah hari terakhir kod boleh digunakan.
     */
    public function state(int $uses): string
    {
        $today = now(config('admin.timezone'))->toDateString();

        return match (true) {
            ! $this->active => 'paused',
            $this->ends_on && $this->ends_on->toDateString() < $today => 'ended',
            $this->max_uses !== null && $uses >= $this->max_uses => 'full',
            $this->starts_on && $this->starts_on->toDateString() > $today => 'scheduled',
            default => 'live',
        };
    }

    /**
     * Occasion ialah satu jenis majlis atau satu kumpulan dalam site.occasions.
     */
    public function suits(string $type): bool
    {
        return $this->occasion === null || $this->occasion === $type || isset(config("site.occasions.$this->occasion.items")[$type]);
    }
}
