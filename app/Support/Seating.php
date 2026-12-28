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
 * Pelan dewan satu majlis. Pelanggan dan orang yang dijemputnya menyusunnya, dan staf yang boleh mengubah majlis boleh membantu.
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
            'stamp' => self::stamp($event),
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
            'order' => $rsvp->seat_order,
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

    private static function stamp(Event $event): string
    {
        return md5((string) json_encode($event->floor ?? []));
    }

    public static function save(Request $request, Event $event): void
    {
        $items = FloorItems::validate($request);
        $data = $request->validate([
            // Keadaan semasa halaman dibuka, supaya perubahan orang lain yang mengurus majlis ini tidak hilang.
            'before' => ['sometimes', 'array'], 'before.stamp' => ['required_with:before', 'string'], 'before.moved' => ['required_with:before', 'boolean'], 'before.seats' => ['sometimes', 'array'], 'before.order' => ['sometimes', 'array'], 'before.expected' => ['nullable', 'integer'], 'before.table_seats' => ['nullable', 'integer'],
            'seats' => ['present', 'array'], 'seats.*' => ['nullable', 'string'],
            // Giliran keluarga di sekeliling meja, mengikut arah jam.
            'order' => ['sometimes', 'array'], 'order.*' => ['nullable', 'integer', 'between:0,'.Rsvp::FAMILIES],
            'expected' => ['sometimes', 'nullable', 'integer', 'between:1,20000'], 'table_seats' => ['sometimes', 'nullable', 'integer', 'between:1,30'],
        ]);
        $seats = $data['seats'];
        $order = $data['order'] ?? [];
        $before = $data['before'] ?? null;
        $needs = array_filter(Arr::only($data, ['expected', 'table_seats']), fn (?int $value, string $field) => ! $before || ! array_key_exists($field, $before) || $value !== $before[$field], ARRAY_FILTER_USE_BOTH);

        DB::transaction(function () use ($event, $items, $seats, $order, $before, $needs) {
            $now = Event::query()->lockForUpdate()->findOrFail($event->id);

            if ($before && ! $before['moved']) {
                $items = $now->floor ?? [];
            } elseif ($before && $before['stamp'] !== self::stamp($now)) {
                throw ValidationException::withMessages(['seats' => __('admin.events.floor_changed')]);
            }

            $tables = collect($items)->where('kind', 'table')->keyBy('id');
            $parties = $event->rsvps()->get()->keyBy('id');
            $taken = [];

            foreach ($parties as $party) {
                $wanted = $seats[$party->id] ?? null;
                $same = $before && $wanted === ($before['seats'][$party->id] ?? null);
                $table = in_array($party->reply, Rsvp::SEATED, true) ? $tables->get(($same ? $party->seat_table : $wanted) ?? '') : null;

                // Meja yang baru dipilih sudah dibuang oleh orang lain.
                if ($before && ! $same && $wanted && ! $tables->has($wanted)) {
                    throw ValidationException::withMessages(['seats' => __('admin.events.floor_changed')]);
                }

                $party->seat_table = $table['id'] ?? null;

                if (! $table) {
                    $party->seat_order = null;
                } elseif (array_key_exists($party->id, $order) && (! $before || $order[$party->id] !== ($before['order'][$party->id] ?? null))) {
                    $party->seat_order = $order[$party->id];
                }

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
            $event->update(['floor' => $items, ...$needs]);
        });
    }
}
