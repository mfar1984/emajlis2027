<?php

namespace App\Support;

use App\Models\Event;
use App\Models\FloorPlan;
use App\Models\Rsvp;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pelan meja satu majlis, sama ada disusun oleh pelanggan atau oleh staf bagi pihak mereka.
 */
class Seating
{
    /**
     * @return array<string, mixed>
     */
    public static function data(Event $event): array
    {
        return [
            'items' => $event->floor ?? [],
            'parties' => $event->rsvps()->whereIn('reply', Rsvp::SEATED)->orderByDesc('pax')->orderBy('name')->get()->map(fn (Rsvp $rsvp) => self::party($rsvp, $event)),
            'floor' => config('site.floor'),
            // Permulaan kiraan meja: jangkaan yang disimpan, kemudian had tetamu, kemudian semua yang dijemput.
            'expected' => $event->expected ?? $event->guest_limit ?? ((int) $event->rsvps()->where('reply', '!=', Rsvp::NO)->sum('max') ?: null),
            'tableSeats' => $event->table_seats,
            'layouts' => FloorPlan::query()->where('published', true)->orderBy('name')->get(['id', 'name', 'items']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function party(Rsvp $rsvp, Event $event): array
    {
        return [
            ...$rsvp->only(['id', 'name', 'phone', 'reply', 'pax', 'wish']),
            'members' => $rsvp->members ?? [],
            'table' => $rsvp->seat_table,
            'tableName' => self::label($event, $rsvp),
        ];
    }

    /**
     * Nombor meja bersama tag yang ditaip pelanggan, contohnya "M4, Rakan sekolah".
     */
    public static function label(Event $event, Rsvp $rsvp): ?string
    {
        $table = $rsvp->seat_table ? collect($event->floor)->firstWhere('id', $rsvp->seat_table) : null;

        return $table ? implode(', ', array_filter([$table['label'], $table['tag'] ?? null], filled(...))) : null;
    }

    /**
     * Kerusi yang sudah diisi mengikut tag, yang paling banyak kerusi dahulu.
     *
     * @param  Collection<int, Rsvp>  $rows
     * @return Collection<string, array{seats: int, taken: int}>
     */
    public static function tags(Event $event, Collection $rows): Collection
    {
        $taken = $rows->whereNotNull('seat_table')->groupBy('seat_table')->map->sum('pax');

        return collect($event->floor)->filter(fn (array $item) => filled($item['tag'] ?? null))->groupBy('tag')
            ->map(fn (Collection $tables) => ['seats' => $tables->sum('seats'), 'taken' => $tables->sum(fn (array $table) => $taken[$table['id']] ?? 0)])
            ->sortByDesc('seats')->take(8);
    }

    public static function save(Request $request, Event $event): void
    {
        $items = FloorItems::validate($request);
        $data = $request->validate([
            'seats' => ['present', 'array'], 'seats.*' => ['nullable', 'string'],
            'expected' => ['sometimes', 'nullable', 'integer', 'between:1,20000'], 'table_seats' => ['sometimes', 'nullable', 'integer', 'between:1,30'],
        ]);
        $seats = $data['seats'];
        $tables = collect($items)->where('kind', 'table')->keyBy('id');

        DB::transaction(function () use ($event, $items, $seats, $tables, $data) {
            Event::query()->lockForUpdate()->find($event->id);
            $parties = $event->rsvps()->get()->keyBy('id');
            $taken = [];

            foreach ($parties as $party) {
                $table = in_array($party->reply, Rsvp::SEATED, true) ? $tables->get($seats[$party->id] ?? '') : null;
                $party->seat_table = $table['id'] ?? null;

                if ($table) {
                    $taken[$table['id']] = ($taken[$table['id']] ?? 0) + $party->pax;
                }
            }

            foreach ($taken as $id => $count) {
                if ($count > $tables[$id]['seats']) {
                    throw ValidationException::withMessages(['seats' => __('admin.events.table_full', ['name' => $tables[$id]['label'], 'taken' => $count, 'seats' => $tables[$id]['seats']])]);
                }
            }

            $parties->each->save();
            $event->update(['floor' => $items, ...Arr::only($data, ['expected', 'table_seats'])]);
        });
    }
}
