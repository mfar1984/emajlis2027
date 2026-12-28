<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Siapa mengubah apa dalam majlis yang diurus bersama. Hanya pemilik melihatnya.
 */
#[Fillable(['event_id', 'customer_id', 'actor', 'what', 'subject'])]
class EventActivity extends Model
{
    use MassPrunable;

    /** Simpanan automatik dan perubahan berturut-turut oleh orang yang sama menjadi satu baris. */
    private const TOGETHER = 30;

    /**
     * Perubahan itu sudah disimpan, jadi kegagalan merekodkannya dilaporkan tanpa menggagalkan permintaan.
     */
    public static function record(Event $event, Customer $by, string $what, ?string $subject = null): void
    {
        rescue(fn () => self::write($event, $by, $what, $subject));
    }

    private static function write(Event $event, Customer $by, string $what, ?string $subject): void
    {
        $row = ['event_id' => $event->id, 'customer_id' => $by->id, 'what' => $what, 'subject' => $subject === null ? null : Str::limit($subject, 77)];
        $last = self::query()->where($row)->where('updated_at', '>', now()->subMinutes(self::TOGETHER))->latest('id')->first();
        $last ? $last->touch() : self::query()->create([...$row, 'actor' => $by->name]);
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('updated_at', '<', now()->subMonths(6));
    }
}
