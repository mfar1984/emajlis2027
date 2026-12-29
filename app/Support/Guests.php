<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Rsvp;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Jawapan RSVP mengikut nama, daripada tetamu sendiri atau yang direkod oleh tuan rumah.
 */
class Guests
{
    /**
     * Baris nama daripada borang: ruang kosong dibuang, dan input yang pelik diabaikan.
     *
     * @return array<int, array{name: string, coming: bool}>
     */
    public static function people(mixed $rows): array
    {
        return collect(is_array($rows) ? $rows : [])->filter(fn ($row) => is_array($row) && is_string($row['name'] ?? null) && trim($row['name']) !== '')
            ->map(fn (array $row) => ['name' => trim($row['name']), 'coming' => (bool) ($row['coming'] ?? false)])->values()->all();
    }

    /**
     * Status untuk tuan rumah. Jemputan yang belum dihantar dibezakan daripada yang belum dijawab.
     */
    public static function state(Rsvp $rsvp): string
    {
        return $rsvp->reply === Rsvp::WAIT && ! $rsvp->sent_at ? 'unsent' : $rsvp->reply;
    }

    /**
     * @param  Collection<int, Rsvp>  $rows
     * @return array<string, int|null>
     */
    public static function totals(Collection $rows, Event $event): array
    {
        $states = $rows->countBy(self::state(...));
        $yes = $rows->where('reply', Rsvp::YES);

        return [
            'families' => $rows->count(),
            'yes' => (int) $yes->sum('pax'),
            'no' => $rows->sum(fn (Rsvp $rsvp) => $rsvp->reply === Rsvp::WAIT || $rsvp->reply === 'maybe' ? 0 : count(array_filter($rsvp->everyone(), fn (array $person) => ! $person['coming']))),
            // Belum menjawab dikira mengikut had jemputan, iaitu paling ramai yang mungkin datang.
            'open' => (int) $rows->whereIn('reply', [Rsvp::WAIT, 'maybe'])->sum('max'),
            'waiting' => $states['wait'] ?? 0,
            'unsent' => $states['unsent'] ?? 0,
            'unseated' => (int) $yes->sum(fn (Rsvp $rsvp) => $rsvp->unseated()),
            'limit' => $event->guest_limit,
        ];
    }

    /**
     * Simpan jawapan tetamu jika masih ada tempat. Majlis dikunci supaya dua keluarga tidak mengambil tempat terakhir yang sama.
     *
     * @param  array<int, array{name: string, coming: bool}>  $people
     */
    public static function answer(Event $event, Rsvp $rsvp, string $reply, array $people): bool
    {
        return DB::transaction(function () use ($event, $rsvp, $reply, $people) {
            $limit = Event::query()->lockForUpdate()->findOrFail($event->id)->guest_limit;
            $before = $rsvp->exists && $rsvp->reply === Rsvp::YES ? $rsvp->pax : 0;
            $rsvp->answer($reply, $people, now());

            // Keluarga yang sudah mengesahkan sentiasa boleh mengurangkan bilangannya, walaupun had sudah dilepasi.
            if ($reply === Rsvp::YES && $limit && $rsvp->pax > $before && $event->coming() - $before + $rsvp->pax > $limit) {
                return false;
            }

            return $event->rsvps()->save($rsvp) !== false;
        });
    }
}
