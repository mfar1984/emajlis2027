<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pasangan atau keluarga yang dijemput oleh pemilik untuk mengurus satu majlis bersama.
 */
#[Fillable(['name', 'email', 'role'])]
#[Hidden(['token'])]
class EventHelper extends Model
{
    use Notifiable;

    /** Paling ramai bagi satu majlis, termasuk jemputan yang belum diterima. */
    public const MOST = 10;

    public const DAYS = 7;

    /**
     * Halaman yang boleh dibuka dan diubah oleh setiap peranan, mengikut bahagian pertama selepas /events/{event}/.
     * Yang tidak disenaraikan hanya untuk pemilik, jadi halaman baharu tertutup sehingga ia ditambah di sini.
     */
    private const ROLES = [
        'all' => [
            'see' => ['', 'more', 'card', 'preview', 'guests', 'tables', 'album', 'qr-cards', 'try-camera', 'screen', 'video'],
            'change' => ['card', 'details', 'guests', 'tables', 'album', 'screen', 'video', 'leave'],
        ],
        'guests' => [
            'see' => ['', 'more', 'preview', 'guests', 'tables'],
            'change' => ['guests', 'tables', 'leave'],
        ],
        'view' => [
            'see' => ['', 'more', 'preview', 'guests', 'tables', 'album', 'qr-cards', 'try-camera'],
            'change' => ['leave'],
        ],
    ];

    /** Membeli dan menukar alamat skrin ialah urusan pemilik, walaupun halamannya boleh diurus oleh pembantu. */
    private const OWNER = ['screen/buy', 'screen/link', 'video/buy'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'joined_at' => 'datetime'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return list<string>
     */
    public static function roles(Event $event): array
    {
        // Acara kamera sahaja tiada tetamu atau meja untuk diurus.
        return array_values(array_diff(array_keys(self::ROLES), $event->camera_only ? ['guests'] : []));
    }

    public function may(string $page, bool $change = false): bool
    {
        return ! in_array($page, self::OWNER, true)
            && in_array(Str::before($page, '/'), self::ROLES[$this->role][$change ? 'change' : 'see'] ?? [], true);
    }

    /**
     * Pautan baharu. Pautan lama terus berhenti berfungsi.
     */
    public function renew(): void
    {
        $this->forceFill(['token' => Str::random(40), 'expires_at' => now()->addDays(self::DAYS)])->save();
    }

    public function expired(): bool
    {
        return ! $this->joined_at && ! $this->expires_at?->isFuture();
    }

    public function url(): string
    {
        // Alamat diambil daripada APP_URL, kerana hos permintaan boleh dipalsukan.
        return rtrim(config('app.url'), '/').lroute('jemputan', ['token' => $this->token], absolute: false);
    }

    public static function findByToken(string $token): ?self
    {
        return self::query()->with('event.customer')->where('token', $token)->where('expires_at', '>', now())->first();
    }

    /**
     * Terima jemputan. Pautan digunakan dan dibuang dalam satu kemas kini, jadi hanya orang pertama yang berjaya.
     */
    public function accept(Customer $customer): bool
    {
        return DB::transaction(function () use ($customer) {
            // Kunci pelanggan supaya dua jemputan yang diterima serentak tidak menambah orang yang sama dua kali.
            Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if (self::query()->where('event_id', $this->event_id)->where('customer_id', $customer->id)->exists()) {
                return false;
            }

            return self::query()->whereKey($this->id)->whereNull('customer_id')->where('token', $this->token)->where('expires_at', '>', now())
                ->update(['customer_id' => $customer->id, 'joined_at' => now(), 'token' => null, 'expires_at' => null]) === 1;
        });
    }
}
