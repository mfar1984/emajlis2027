<?php

namespace App\Models;

use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property-read string $number
 */
#[Fillable(['customer_id', 'staff_id', 'kind', 'name', 'email', 'phone', 'locale', 'subject'])]
class Ticket extends Model implements HasLocalePreference
{
    use Notifiable;

    public const NEW = 'new';

    public const REPLIED = 'replied';

    public const RESOLVED = 'resolved';

    public const SUPPORT = 'support';

    public const CORPORATE = 'corporate';

    public const KINDS = [self::SUPPORT, self::CORPORATE];

    private const FIRST_NUMBER = 100;

    protected $attributes = ['status' => self::NEW, 'kind' => self::SUPPORT];

    protected static function booted(): void
    {
        static::creating(function (self $ticket) {
            $ticket->token ??= Str::random(40);
            $ticket->last_at ??= now();
        });
    }

    protected function casts(): array
    {
        return ['last_at' => 'datetime'];
    }

    protected function number(): Attribute
    {
        return Attribute::get(fn () => '#'.(self::FIRST_NUMBER + $this->id));
    }

    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $email) => mb_strtolower(trim((string) $email)) ?: null);
    }

    protected function phone(): Attribute
    {
        return Attribute::set(Customer::normalise(...));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class);
    }

    public function firstMessage(): HasOne
    {
        return $this->messages()->one()->oldestOfMany();
    }

    /**
     * Mesej pelanggan membuka semula tiket yang sudah dibalas atau selesai.
     *
     * @param  array<string, mixed>  $details
     */
    public static function open(array $details, string $body): self
    {
        return DB::transaction(function () use ($details, $body) {
            $ticket = self::query()->create($details);
            $ticket->receive($body);

            return $ticket;
        });
    }

    public function receive(string $body): TicketMessage
    {
        return $this->add(['body' => $body], self::NEW);
    }

    public function answer(string $body, Staff $staff): TicketMessage
    {
        return $this->add(['body' => $body, 'from_staff' => true, 'staff_id' => $staff->id], self::REPLIED);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function add(array $message, string $status): TicketMessage
    {
        return DB::transaction(function () use ($message, $status) {
            $message = $this->messages()->create($message);
            $this->forceFill(['status' => $status, 'last_at' => now()])->save();

            return $message;
        });
    }

    /**
     * Pautan peribadi pelanggan. Ia hanya dihantar ke e-mel atau telefon pada tiket, dan tidak pernah dipaparkan
     * selepas borang dihantar, kerana sesiapa pun boleh menaip e-mel orang lain dalam borang itu.
     */
    public function url(): string
    {
        return lroute('tiket.papar', ['token' => $this->token], $this->preferredLocale());
    }

    public function preferredLocale(): string
    {
        return isset(site_locales()[$this->locale]) ? $this->locale : config('site.default_locale');
    }

    public function scopeSearch(Builder $query, string $text): void
    {
        $id = preg_match('/^#?(\d+)$/', trim($text), $match) ? (int) $match[1] - self::FIRST_NUMBER : 0;

        $query->where(fn (Builder $query) => $query
            ->whereKey($id)
            ->orWhereAny(['subject', 'name', 'email', 'phone'], 'like', "%$text%")
            ->orWhereHas('messages', fn (Builder $message) => $message->where('body', 'like', "%$text%")));
    }
}
