<?php

namespace App\Models;

use App\Support\AlbumLife;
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

    /** Pautan pengesahan boleh ditekan dalam masa ini. */
    public const VERIFY_DAYS = 3;

    protected static function booted(): void
    {
        // E-mel yang baru ditukar, oleh pelanggan atau staf, belum terbukti miliknya.
        static::updating(function (self $customer) {
            if ($customer->isDirty('email')) {
                $customer->forceFill(['email_verified_at' => null, 'verification_sent_at' => null]);

                // Amaran pemadaman album pergi ke alamat lama, jadi alamat baharu mesti menerimanya dari awal.
                $customer->events()->whereNotNull('album_kept_until')->update(AlbumLife::PROMISE);

                // Pautan kata laluan dalam peti e-mel lama tidak lagi boleh membuka akaun ini.
                if ($customer->link_emailed) {
                    $customer->forceFill(['link_token' => null, 'link_expires_at' => null, 'link_emailed' => false]);
                }
            }
        });
    }

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'verification_sent_at' => 'datetime', 'link_emailed' => 'boolean', 'password' => 'hashed', 'link_expires_at' => 'datetime', 'blocked_at' => 'datetime', 'last_seen_at' => 'datetime'];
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
     *
     * @param  bool  $emailed  Pautan ini hanya pergi ke peti e-mel pelanggan, dan tidak ditunjukkan kepada staf
     */
    public function issueLink(int $hours, bool $emailed = false): string
    {
        $token = Str::random(64);
        $this->forceFill(['link_token' => hash('sha256', $token), 'link_expires_at' => now()->addHours($hours), 'link_emailed' => $emailed])->save();

        // Alamat diambil daripada APP_URL. Hos permintaan boleh dipalsukan, dan pautan ini membuka akaun.
        return rtrim(config('app.url'), '/').lroute('kata-laluan', ['token' => $token], $this->preferredLocale(), false);
    }

    /**
     * Pautan untuk mengesahkan e-mel. Ia ditandatangani dan tidak disimpan, jadi e-mel yang lebih awal masih boleh digunakan
     * selepas pautan baharu diminta. Pautan ini terikat pada alamat e-mel semasa dan tidak membuka akaun.
     */
    public function verificationLink(): string
    {
        $expires = now()->addDays(self::VERIFY_DAYS)->getTimestamp();
        $token = "$this->id-$expires-".self::sign($this->id, $expires, (string) $this->email);

        return rtrim(config('app.url'), '/').lroute('sah-emel', ['token' => $token], $this->preferredLocale(), false);
    }

    /**
     * Pelanggan bagi satu pautan pengesahan. Pautan lama masih dikenali jika e-mel itu sudah disahkan.
     */
    public static function findByVerification(string $token): ?self
    {
        if (! preg_match('/^(\d{1,18})-(\d{1,12})-([0-9a-f]{64})$/D', $token, $part) || ! $customer = self::query()->find((int) $part[1])) {
            return null;
        }

        $valid = $customer->email && hash_equals(self::sign($customer->id, (int) $part[2], $customer->email), $part[3]);

        return $valid && ($customer->email_verified_at || (int) $part[2] > now()->getTimestamp()) ? $customer : null;
    }

    public function markEmailVerified(): void
    {
        // Syarat e-mel: ia mungkin ditukar dalam tab lain selepas pautan ini disemak.
        self::query()->whereKey($this->id)->where('email', $this->email)->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
        $this->refresh();
    }

    private static function sign(int $id, int $expires, string $email): string
    {
        return hash_hmac('sha256', "verify-email|$id|$expires|$email", (string) config('app.key'));
    }

    /**
     * Gunakan pautan dan tukar kata laluan dalam satu kemas kini, supaya dua permintaan serentak tidak kedua-duanya berjaya.
     */
    public function redeemLink(string $token, string $password): bool
    {
        $redeemed = self::query()->whereKey($this->id)->where('link_token', hash('sha256', $token))->where('link_expires_at', '>', now())
            ->update(['password' => Hash::make($password), 'link_token' => null, 'link_expires_at' => null, 'link_emailed' => false, 'remember_token' => Str::random(60),
                'email_verified_at' => $this->email_verified_at ?? ($this->link_emailed ? now() : null)]);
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
