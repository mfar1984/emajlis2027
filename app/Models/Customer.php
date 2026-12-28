<?php

namespace App\Models;

use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'phone', 'locale', 'note'])]
#[Hidden(['password', 'remember_token', 'link_token'])]
class Customer extends Authenticatable implements HasLocalePreference
{
    use Notifiable;

    protected function casts(): array
    {
        return ['password' => 'hashed', 'link_expires_at' => 'datetime', 'blocked_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $email) => mb_strtolower(trim((string) $email)) ?: null);
    }

    protected function phone(): Attribute
    {
        return Attribute::set(self::normalise(...));
    }

    /**
     * Nombor telefon dalam bentuk antarabangsa tanpa +, contohnya 60123456789.
     */
    public static function normalise(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return match (true) {
            $digits === '' => null,
            str_starts_with($digits, '0') => "6$digits",
            default => $digits,
        };
    }

    /**
     * Pautan sekali guna untuk menetapkan kata laluan. Hanya cincangannya disimpan.
     */
    public function issueLink(int $hours): string
    {
        $token = Str::random(64);
        $this->forceFill(['link_token' => hash('sha256', $token), 'link_expires_at' => now()->addHours($hours)])->save();

        // Alamat diambil daripada APP_URL. Hos permintaan boleh dipalsukan, dan pautan ini membuka akaun.
        return rtrim(config('app.url'), '/').lroute('kata-laluan', ['token' => $token], $this->preferredLocale(), false);
    }

    /**
     * Gunakan pautan dan tukar kata laluan dalam satu kemas kini, supaya dua permintaan serentak tidak kedua-duanya berjaya.
     */
    public function redeemLink(string $token, string $password): bool
    {
        $redeemed = self::query()->whereKey($this->id)->where('link_token', hash('sha256', $token))->where('link_expires_at', '>', now())
            ->update(['password' => Hash::make($password), 'link_token' => null, 'link_expires_at' => null, 'remember_token' => Str::random(60)]);
        $this->refresh();

        return $redeemed === 1;
    }

    public static function findByLink(string $token): ?self
    {
        return self::query()->where('link_token', hash('sha256', $token))->where('link_expires_at', '>', now())->first();
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /**
     * Majlis orang lain yang dibantu oleh pelanggan ini.
     */
    public function helping(): HasMany
    {
        return $this->hasMany(EventHelper::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function payments(): HasManyThrough
    {
        return $this->hasManyThrough(Payment::class, Order::class);
    }

    public function preferredLocale(): string
    {
        return isset(site_locales()[$this->locale]) ? $this->locale : config('site.default_locale');
    }
}
