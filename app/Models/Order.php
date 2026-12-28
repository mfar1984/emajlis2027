<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property-read string $number
 */
#[Fillable(['customer_id', 'event_id', 'staff_id', 'discount', 'total', 'note'])]
class Order extends Model
{
    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const CANCELLED = 'cancelled';

    public const REFUNDED = 'refunded';

    private const FIRST_NUMBER = 1000;

    protected $attributes = ['status' => self::PENDING, 'discount' => 0];

    protected static function booted(): void
    {
        static::creating(fn (self $order) => $order->token ??= Str::random(40));
    }

    protected function casts(): array
    {
        return ['discount' => 'integer', 'total' => 'integer', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    protected function number(): Attribute
    {
        return Attribute::get(fn () => 'EM-'.(self::FIRST_NUMBER + $this->id));
    }

    /**
     * Id daripada nombor tempahan yang ditaip, contohnya "EM-1024" atau "1024". Null jika bentuknya salah.
     */
    public static function idFrom(string $number): ?int
    {
        return preg_match('/^(?:em[-\s]?)?(\d{1,12})$/i', trim($number), $match) ? (int) $match[1] - self::FIRST_NUMBER : null;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function covers(): HasMany
    {
        return $this->hasMany(Event::class, 'covered_by');
    }

    /**
     * Majlis tambahan yang masih boleh dibuka dengan pakej dalam tempahan ini.
     */
    public function eventsLeft(): int
    {
        $events = $this->items->max(fn (OrderItem $item) => $item->terms['events'] ?? 1);

        return $this->status === self::PAID ? max(0, $events - 1 - $this->covers()->count()) : 0;
    }

    /**
     * Pautan yang dibuka pelanggan untuk membayar dan menyemak tempahan. Alamatnya diambil daripada APP_URL, kerana hos
     * permintaan boleh dipalsukan dan pautan dalam e-mel ini membuka tempahan.
     */
    public function url(): string
    {
        return rtrim(config('app.url'), '/').lroute('tempahan', ['token' => $this->token], $this->customer->preferredLocale(), false);
    }

    /**
     * Carian mengikut nombor tempahan, pelanggan atau majlis.
     */
    public function scopeSearch(Builder $query, string $text): void
    {
        $id = self::idFrom($text) ?? 0;

        $query->where(fn (Builder $query) => $query
            ->whereKey($id)
            ->orWhereHas('customer', fn (Builder $customer) => $customer->whereAny(['name', 'email', 'phone'], 'like', "%$text%"))
            ->orWhereHas('event', fn (Builder $event) => $event->where('name', 'like', "%$text%")));
    }
}
