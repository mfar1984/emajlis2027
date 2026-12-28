<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Satu jemputan untuk satu keluarga atau kumpulan, bersama jawapannya. 'pax' ialah jumlah orang yang hadir.
 */
#[Fillable(['name', 'phone', 'reply', 'pax', 'members', 'people', 'max', 'wish', 'seat_table', 'seat_order', 'by_staff', 'sent_at', 'answered_at'])]
class Rsvp extends Model
{
    public const YES = 'yes';

    public const NO = 'no';

    /** Sudah dijemput tetapi belum menjawab. */
    public const WAIT = 'wait';

    public const REPLIES = [self::YES, 'maybe', self::NO, self::WAIT];

    /** Jawapan yang memerlukan tempat duduk. */
    public const SEATED = [self::YES, 'maybe'];

    /** Orang paling ramai dalam satu jemputan. */
    public const MOST = 30;

    /** Jemputan paling banyak bagi satu majlis. */
    public const FAMILIES = 2000;

    protected $attributes = ['reply' => self::WAIT, 'pax' => 1, 'max' => 4];

    protected static function booted(): void
    {
        static::creating(fn (self $rsvp) => $rsvp->token ??= Str::random(24));
        // Ucapan yang diubah selepas diluluskan untuk skrin dewan mesti diluluskan semula.
        // Kelulusan dibaca daripada pangkalan data, kerana ia boleh diberi semasa tetamu sedang mengubah ucapannya.
        static::updated(function (self $rsvp) {
            if ($rsvp->wasChanged('wish') && self::query()->whereKey($rsvp->id)->where('on_screen', true)->update(['on_screen' => null])) {
                $rsvp->setRawAttributes([...$rsvp->getAttributes(), 'on_screen' => null]);
            }
        });
    }

    protected function casts(): array
    {
        return ['members' => 'array', 'people' => 'array', 'pax' => 'integer', 'max' => 'integer', 'seat_order' => 'integer', 'by_staff' => 'boolean', 'sent_at' => 'datetime', 'answered_at' => 'datetime', 'on_screen' => 'boolean'];
    }

    protected function phone(): Attribute
    {
        return Attribute::set(Customer::normalise(...));
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Setiap orang dalam jemputan ini. Jawapan yang direkod oleh staf hanya ada nama ahli dan jumlah.
     *
     * @return array<int, array{name: string, coming: bool}>
     */
    public function everyone(): array
    {
        return $this->people ?? array_map(fn (string $name) => ['name' => $name, 'coming' => in_array($this->reply, self::SEATED, true)], [$this->name, ...$this->members ?? []]);
    }

    /**
     * Rekod jawapan mengikut nama. Meja dilepaskan jika keluarga ini tidak lagi muat atau tidak lagi hadir.
     *
     * @param  array<int, array{name: string, coming: bool}>  $people
     */
    public function answer(string $reply, array $people, ?CarbonInterface $at): self
    {
        $seated = in_array($reply, self::SEATED, true);
        $people = array_map(fn (array $person) => ['name' => $person['name'], 'coming' => $seated && $person['coming']], $people);
        $coming = array_filter($people, fn (array $person) => $person['coming']);
        $pax = max(1, count($coming));

        if (! $seated || $pax > $this->pax) {
            $this->seat_table = null;
        }

        return $this->fill([
            'reply' => $reply, 'people' => $people, 'pax' => $pax, 'answered_at' => $at,
            // Orang pertama ialah wakil keluarga, dan namanya sudah ada dalam "name".
            'members' => array_values(array_column(array_diff_key($coming, [0 => true]), 'name')),
        ]);
    }

    /**
     * Pautan kad milik keluarga ini.
     */
    public function url(): string
    {
        return route('kad.keluarga', [$this->event->slug, $this->token]);
    }

    public function scopeComing(Builder $query): void
    {
        $query->where('reply', self::YES);
    }
}
