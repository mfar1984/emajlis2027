<?php

namespace App\Models;

use App\Support\AlbumLife;
use App\Support\CardLook;
use App\Support\EventForm;
use App\Support\MapPlace;
use App\Support\ScreenDecor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Satu majlis pelanggan.
 */
#[Fillable(['customer_id', 'voice_on', 'recap_show', 'name', 'type', 'type_name', 'camera_only', 'starts_at', 'venue', 'card', 'look', 'look_files', 'song_id', 'guest_limit', 'rsvp_on', 'gift_on', 'map_on', 'floor',
    'locale', 'hosts', 'address', 'pin', 'ends', 'programme', 'photo', 'wishes_on', 'count_on', 'gift_bank', 'gift_name', 'gift_account', 'gift_qr', 'open_max', 'expected', 'table_seats',
    'shots', 'film_tone', 'photo_stamp', 'photo_share', 'photo_frame', 'album_view', 'album_at', 'album_review', 'screen_review', 'screen_wishes', 'screen_style'])]
class Event extends Model
{
    protected $attributes = ['voice_on' => true, 'recap_show' => true, 'active' => false, 'camera_only' => false, 'album_days' => 0, 'album_extra' => 0, 'album_keep' => false, 'hall_display' => false, 'given_hall' => false, 'recap_on' => false, 'given_recap' => false, 'rsvp_on' => true, 'gift_on' => false, 'map_on' => true, 'views' => 0,
        'locale' => 'ms', 'wishes_on' => true, 'count_on' => true, 'open_max' => 4,
        'shots' => 15, 'film_tone' => 'choose', 'photo_stamp' => true, 'photo_share' => true, 'album_view' => 'private', 'album_review' => false, 'screen_review' => false, 'screen_wishes' => true, 'screen_style' => 'lampu'];

    /** Pembantu yang sedang membuka majlis ini, atau null jika pemiliknya. Ditetapkan oleh OwnEvent. */
    public ?EventHelper $viewer = null;

    /** @var array<string, mixed>|null Rekaan yang belum disimpan, untuk pratonton dalam panel admin */
    public ?array $draft = null;

    protected static function booted(): void
    {
        // Tarikh pemadaman yang diberitahu kepada tuan rumah hanya benar bagi tempoh album yang lama, jadi amaran bermula semula.
        static::updating(function (self $event) {
            // Rekaan yang baru dipilih bermula dengan rupanya yang semasa.
            if ($event->isDirty('card')) {
                $event->card_version = null;
            }

            if ($event->isDirty('starts_at')) {
                $event->moveHours();
            }

            if ($event->isDirty(['starts_at', 'album_days', 'album_extra', 'album_keep'])) {
                $event->forceFill(AlbumLife::PROMISE);
            }
        });
        // Pautan kekal walaupun nama majlis diubah, kerana ia mungkin sudah dihantar kepada tetamu.
        static::creating(fn (self $event) => $event->slug ??= ltrim(Str::limit(Str::slug($event->name), 30, '').'-'.Str::lower(Str::random(6)), '-'));
        static::deleted(fn (self $event) => Storage::disk('local')->delete([...array_filter([$event->photo, $event->gift_qr]), ...CardLook::files($event), ...ScreenDecor::files($event)]));
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime', 'camera_from' => 'immutable_datetime', 'camera_until' => 'immutable_datetime', 'camera_closed_at' => 'immutable_datetime', 'voice_on' => 'boolean', 'recap_show' => 'boolean', 'active' => 'boolean', 'camera_only' => 'boolean', 'hall_display' => 'boolean', 'given_days' => 'integer', 'given_hall' => 'boolean', 'recap_on' => 'boolean', 'given_recap' => 'boolean', 'recap' => 'array',
            'rsvp_on' => 'boolean', 'gift_on' => 'boolean', 'map_on' => 'boolean', 'floor' => 'array',
            'programme' => 'array', 'look' => 'array', 'look_files' => 'array', 'screen_decor' => 'array', 'wishes_on' => 'boolean', 'count_on' => 'boolean', 'open_max' => 'integer', 'expected' => 'integer', 'table_seats' => 'integer',
            'shots' => 'integer', 'photo_stamp' => 'boolean', 'photo_share' => 'boolean', 'album_at' => 'immutable_datetime', 'album_review' => 'boolean', 'album_extra' => 'integer', 'album_keep' => 'boolean', 'album_warned_at' => 'immutable_datetime', 'album_last_warned_at' => 'immutable_datetime', 'album_deleted_at' => 'immutable_datetime', 'screen_review' => 'boolean', 'screen_wishes' => 'boolean',
        ];
    }

    /**
     * Titik tepat pada peta sebagai "latitud,longitud", dalam satu bentuk walau bagaimana pun ia ditaip.
     */
    protected function pin(): Attribute
    {
        return Attribute::set(fn (?string $value) => MapPlace::point($value));
    }

    /** Sebelum tuan rumah memilih: roll filem bagi acara kamera sahaja seperti countdown, dan lengkung emas bagi majlis berkad. */
    protected function photoFrame(): Attribute
    {
        return Attribute::get(fn (?string $style) => $style ?? ($this->camera_only ? 'filem' : 'emas'));
    }

    protected function venue(): Attribute
    {
        return Attribute::get(MapPlace::words(...));
    }

    protected function address(): Attribute
    {
        return Attribute::get(MapPlace::words(...));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function song(): BelongsTo
    {
        return $this->belongsTo(Song::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function rsvps(): HasMany
    {
        return $this->hasMany(Rsvp::class);
    }

    public function helpers(): HasMany
    {
        return $this->hasMany(EventHelper::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(EventActivity::class);
    }

    /**
     * Sama ada orang yang membuka dashboard ini boleh melihat atau mengubah satu halaman, contohnya "album".
     */
    public function may(string $page, bool $change = false): bool
    {
        return ! $this->viewer || $this->viewer->may($page, $change);
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class);
    }

    public function draws(): HasMany
    {
        return $this->hasMany(LuckyDraw::class);
    }

    public function coveredBy(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'covered_by');
    }

    /**
     * Masa mula di Malaysia.
     */
    public function localStart(): ?CarbonImmutable
    {
        return $this->starts_at?->setTimezone(config('admin.timezone'));
    }

    /**
     * Hari sebelum majlis: 0 pada hari itu, negatif selepasnya, null jika belum bertarikh.
     */
    public function daysLeft(): ?int
    {
        return $this->starts_at ? (int) round(CarbonImmutable::today(config('admin.timezone'))->diffInDays($this->localStart()->startOfDay())) : null;
    }

    /**
     * RSVP ditutup selepas hari majlis.
     */
    public function isOver(): bool
    {
        return ($this->daysLeft() ?? 0) < 0;
    }

    /**
     * Pautan umum kad ini, untuk kumpulan WhatsApp dan media sosial.
     */
    public function url(): string
    {
        return route('kad.papar', $this->slug);
    }

    /**
     * Harga kad (dalam sen) yang telah dibayar untuk majlis ini, selepas diskaun dan pulangan wang.
     * Potongan pada tempahan dibahagikan mengikut harga setiap item.
     */
    public function cardPaid(): int
    {
        return (int) $this->orders()->with('items')->where('status', Order::PAID)
            ->withSum(['payments as returned' => fn (Builder $payments) => $payments->refund()->whereIn('status', [Payment::PENDING, Payment::DONE])], 'amount')
            ->get()->sum(function (Order $order) {
                $card = $order->items->where('kind', OrderItem::CARD)->sum('price');

                return $card ? intdiv(max(0, $order->total - (int) $order->returned) * $card, $order->items->sum('price')) : 0;
            });
    }

    /**
     * Harga kad (dalam sen) paling mahal yang boleh dipilih tanpa bayaran tambahan. Null bermaksud semua kad.
     */
    public function cardCeiling(): ?int
    {
        return $this->plan || $this->given_plan ? null : (int) OrderItem::query()->where('kind', OrderItem::CARD)
            ->whereHas('order', fn (Builder $order) => $order->where('event_id', $this->id)->whereIn('status', [Order::PENDING, Order::PAID]))->max('list_price');
    }

    /**
     * Tanpa pakej kamera, pelanggan tidak boleh menukar rekaan selepas majlis dibayar atau dibuka oleh staf. Staf masih boleh.
     * Pakej kamera termasuk semua rekaan, jadi pelanggannya bebas bertukar.
     */
    public function cardFixed(): bool
    {
        return $this->active && $this->card && ! $this->plan;
    }

    /**
     * Acara tanpa kad: ucapan ditulis pada kamera dan muncul di skrin dewan bersama gambarnya.
     */
    public function takesWishes(): bool
    {
        return $this->camera_only && $this->hall_display && $this->screen_wishes;
    }

    /**
     * Jumlah orang yang sudah mengesahkan kehadiran.
     */
    public function coming(): int
    {
        return (int) $this->rsvps()->coming()->sum('pax');
    }

    /**
     * Hari terakhir album dibuka, termasuk hari yang ditambah oleh staf, atau null jika majlis ini tiada kamera atau belum bertarikh.
     */
    public function albumUntil(): ?CarbonImmutable
    {
        return $this->album_days ? $this->localStart()?->addDays($this->album_days + $this->album_extra) : null;
    }

    /**
     * Masa asal kamera: sepanjang hari majlis sehingga tengah hari esoknya, kerana ada majlis yang tamat lewat malam.
     *
     * @return array{CarbonImmutable, CarbonImmutable}|null
     */
    public function usualHours(): ?array
    {
        $day = $this->localStart()?->startOfDay();

        return $day ? [$day, $day->addDay()->addHours(12)] : null;
    }

    public function cameraOpensAt(): ?CarbonImmutable
    {
        return $this->starts_at ? $this->camera_from?->setTimezone(config('admin.timezone')) ?? $this->usualHours()[0] : null;
    }

    /**
     * Masa tutup yang dijadualkan, walaupun kamera sudah ditutup dengan tangan sebelum itu.
     */
    public function cameraClosesAt(): ?CarbonImmutable
    {
        return $this->starts_at ? $this->camera_until?->setTimezone(config('admin.timezone')) ?? $this->usualHours()[1] : null;
    }

    /**
     * Keadaan kamera sekarang: none (tiada pakej kamera), undated, before, open atau closed.
     */
    public function cameraState(): string
    {
        return match (true) {
            ! $this->plan => 'none',
            ! $this->starts_at => 'undated',
            $this->camera_closed_at !== null => 'closed',
            now()->lt($this->cameraOpensAt()) => 'before',
            now()->lte($this->cameraClosesAt()) => 'open',
            default => 'closed',
        };
    }

    public function cameraOpen(): bool
    {
        return $this->cameraState() === 'open';
    }

    /**
     * Masa buka atau tutup dalam ayat. "12 tengah malam" mengelirukan, jadi buka pada tengah malam ditulis sebagai tarikh sahaja,
     * dan tutup pada tengah malam sebagai 11:59 malam sebelumnya.
     */
    public function cameraTime(string $which): string
    {
        $at = $which === 'opens' ? $this->cameraOpensAt() : ($this->camera_closed_at?->setTimezone(config('admin.timezone')) ?? $this->cameraClosesAt());
        $midnight = $at->format('H:i') === '00:00';
        $chinese = app()->getLocale() === 'zh';

        return ($which === 'closes' && $midnight ? $at->subMinute() : $at)->locale(app()->getLocale())->isoFormat(match (true) {
            $which === 'opens' && $midnight => $chinese ? 'M月D日' : 'D MMMM',
            $chinese => 'M月D日Ah:mm',
            default => 'D MMMM, h:mm A',
        });
    }

    /**
     * Keadaan kamera dalam satu ayat, untuk tuan rumah.
     */
    public function cameraNote(): string
    {
        return match ($this->cameraState()) {
            'open' => __('waktu.open', ['date' => $this->cameraTime('closes')]),
            'before' => __('waktu.before', ['from' => $this->cameraTime('opens'), 'until' => $this->cameraTime('closes')]),
            'closed' => __($this->camera_closed_at ? 'waktu.closed.hand' : 'waktu.closed', ['date' => $this->cameraTime('closes')]),
            default => __('kamera.undated'),
        };
    }

    /**
     * Masa yang ditetapkan sendiri bergerak bersama tarikh acara. Kamera yang ditutup dengan tangan pada tarikh lama tidak lagi ditutup.
     */
    private function moveHours(): void
    {
        $old = $this->getOriginal('starts_at')?->setTimezone(config('admin.timezone'))->startOfDay();
        $new = $this->localStart()?->startOfDay();

        if ($old && $new && $old->eq($new)) {
            return;
        }

        $days = $old && $new ? (int) round($old->diffInDays($new)) : null;
        $move = fn (?CarbonImmutable $at) => $days === null ? null : $at?->addDays($days);
        $this->forceFill(['camera_from' => $move($this->camera_from), 'camera_until' => $move($this->camera_until), 'camera_closed_at' => null]);
    }

    /**
     * Skrin dewan berhenti pada tengah hari esoknya, supaya alamat yang tertinggal pada komputer dewan tidak terus membuka gambar.
     * Ia kekal selagi kamera dijadualkan terbuka, tetapi tidak berhenti awal bersama kamera kerana majlis mungkin belum tamat.
     * Sebelum hari majlis ia sudah boleh dibuka untuk menguji projektor.
     */
    public function screenOver(): bool
    {
        return $this->starts_at && now()->gt($this->usualHours()[1]->max($this->cameraClosesAt()));
    }

    /**
     * Gambar yang diambil tanpa talian masih diterima beberapa hari selepas kamera ditutup.
     */
    public function takesUploads(): bool
    {
        $days = config('site.camera.late_days');

        return $this->plan && $this->starts_at && now()->between(
            $this->cameraOpensAt(),
            $this->localStart()->startOfDay()->addDays(1 + $days)->max($this->cameraClosesAt()->addDays($days)),
        );
    }

    /**
     * Sama ada gambar yang diambil sekian saat lalu diambil selepas kamera ditutup. Umurnya dipakai dan bukan masanya, kerana jam telefon
     * mungkin salah. Telefon mengetahui kamera ditutup dengan tangan dalam seminit, jadi beberapa minit diberi ruang.
     */
    public function tookLate(int $age): bool
    {
        return $this->cameraState() === 'closed' && now()->subSeconds(max(0, $age))->gt(($this->camera_closed_at ?? $this->cameraClosesAt())->addMinutes(5));
    }

    /**
     * Tetamu hanya melihat album jika tuan rumah membenarkannya, dan selagi tempoh album belum tamat.
     */
    public function guestsMayView(): bool
    {
        return $this->plan && now()->lte($this->albumUntil()?->endOfDay() ?? '1970-01-01') && match ($this->album_view) {
            'live' => true,
            'later' => $this->album_at?->isPast() ?? false,
            default => false,
        };
    }

    /**
     * Pautan kamera, dari kad QR sebuah meja atau dari kad digital.
     */
    public function cameraUrl(?string $table = null): string
    {
        return route('kad.kamera', [$this->slug, ...$table ? ['m' => $table] : []]);
    }

    /**
     * Jenis majlis dalam bahasa semasa, atau seperti yang ditaip oleh tuan rumah bagi jenis 'lain'.
     */
    public function typeName(): string
    {
        return EventForm::typeName($this->type, $this->type_name);
    }

    /**
     * Saat yang dikira oleh skrin dewan bagi acara countdown: tengah malam pada penghujung hari acara.
     */
    public function countsTo(): ?CarbonImmutable
    {
        return $this->type === 'countdown' ? $this->localStart()?->startOfDay()->addDay() : null;
    }

    /**
     * Kiraan detik untuk skrin dewan: saatnya dalam milisaat, dan tahun yang disambut jika ia tengah malam tahun baru.
     *
     * @return array{until: int|null, year: int|null}
     */
    public function clock(): array
    {
        $at = $this->countsTo();

        return ['until' => $at?->getTimestampMs(), 'year' => $at?->isStartOfYear() ? $at->year : null];
    }

    /**
     * Apa yang majlis ini dapat daripada tempahan yang masih dibayar, tanpa apa yang dibuka oleh staf.
     *
     * @return array{active: bool, plan: string|null, days: int, extra: int, hall: bool, video: bool}
     */
    public function bought(): array
    {
        $orders = Order::query()->with('items')->where('status', Order::PAID)
            ->where(fn (Builder $query) => $query->where('event_id', $this->id)->orWhere('id', $this->covered_by))
            ->orderBy('paid_at')->orderBy('id')->get();

        $plan = null;
        $days = $extra = 0;
        $hall = $video = false;

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                if ($item->kind === OrderItem::PLAN && ($item->terms['days'] ?? 0) >= $days) {
                    $plan = $item->item;
                    $days = $item->terms['days'] ?? 0;
                }

                // Tambahan hanya untuk majlis dalam tempahan itu sendiri, bukan majlis lain yang diliputi.
                if ($item->kind === OrderItem::ADDON && $order->event_id === $this->id) {
                    $extra += $item->terms['days'] ?? 0;
                    $hall = $hall || $item->item === 'hall';
                    $video = $video || $item->item === 'video';
                }
            }
        }

        return ['active' => $orders->isNotEmpty(), 'plan' => $plan, 'days' => $days, 'extra' => $extra, 'hall' => $hall, 'video' => $video];
    }

    /**
     * Kira semula apa yang majlis ini berhak dapat, daripada tempahan yang masih dibayar dan apa yang dibuka oleh staf.
     */
    public function refreshRights(): void
    {
        ['active' => $active, 'plan' => $plan, 'days' => $days, 'extra' => $extra, 'hall' => $hall, 'video' => $video] = $this->bought();
        // Dibaca semula, kerana staf boleh mengubahnya semasa bayaran sedang diproses.
        $given = self::query()->whereKey($this->id)->firstOrFail(['given_plan', 'given_days', 'given_hall', 'given_recap']);

        if ($given->given_days > $days) {
            [$plan, $days] = [$given->given_plan, $given->given_days];
        }

        $this->forceFill([
            'active' => $active || $given->given_plan !== null,
            'plan' => $plan,
            'album_days' => $days ? $days + $extra : 0,
            'hall_display' => $hall || $given->given_hall,
            'recap_on' => $video || $given->given_recap,
        ])->save();
    }

    /**
     * Majlis hari ini, akan datang (termasuk yang belum bertarikh) atau sudah berlalu, mengikut hari di Malaysia.
     */
    public function scopeDuring(Builder $query, string $tab): void
    {
        $today = CarbonImmutable::today(config('admin.timezone'));
        // Acara semalam atau acara beberapa hari kekal dalam senarai hari ini selagi kameranya terbuka.
        $running = fn (Builder $query) => $query->whereNotNull('plan')->whereNull('camera_closed_at')->where(fn (Builder $query) => $query
            ->where('camera_until', '>=', now())
            ->when(now()->lte($today->addHours(12)), fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query->whereNull('camera_until')->where('starts_at', '>=', $today->subDay()->utc()))));

        match ($tab) {
            'today' => $query->where('starts_at', '<', $today->addDay()->utc())->where(fn (Builder $query) => $query->where('starts_at', '>=', $today->utc())->orWhere($running)),
            'past' => $query->where('starts_at', '<', $today->utc())->whereNot($running),
            default => $query->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '>=', $today->addDay()->utc())),
        };
    }
}
