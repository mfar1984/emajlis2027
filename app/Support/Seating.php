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
            'people' => $rsvp->seating(),
            'tableName' => self::label($event, $rsvp),
        ];
    }

    /**
     * Nombor meja bersama tag yang ditaip pelanggan, contohnya "M4, Rakan sekolah".
     */
    public static function name(Event $event, ?string $id): ?string
    {
        $table = $id ? collect($event->floor)->firstWhere('id', $id) : null;

        return $table ? implode(', ', array_filter([$table['label'], $table['tag'] ?? null], filled(...))) : null;
    }

    /**
     * Setiap meja keluarga ini dan siapa yang duduk di situ.
     *
     * @return array<string, list<string>>
     */
    public static function tables(Event $event, Rsvp $rsvp): array
    {
        $tables = [];

        foreach ($rsvp->seating() as $person) {
            if ($name = self::name($event, $person['table'])) {
                $tables[$name][] = $person['name'];
            }
        }

        return $tables;
    }

    public static function label(Event $event, Rsvp $rsvp): ?string
    {
        return implode('; ', array_keys(self::tables($event, $rsvp))) ?: null;
    }

    /**
     * Kerusi yang sudah diisi mengikut tag, yang paling banyak kerusi dahulu.
     *
     * @param  Collection<int, Rsvp>  $rows
     * @return Collection<string, array{seats: int, taken: int}>
     */
    public static function tags(Event $event, Collection $rows): Collection
    {
        $taken = $rows->flatMap(fn (Rsvp $rsvp) => $rsvp->seating())->countBy('table');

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
            'before' => ['sometimes', 'array'], 'before.stamp' => ['required_with:before', 'string'], 'before.moved' => ['required_with:before', 'boolean'], 'before.places' => ['sometimes', 'array'], 'before.expected' => ['nullable', 'integer'], 'before.table_seats' => ['nullable', 'integer'],
            'expected' => ['sometimes', 'nullable', 'integer', 'between:1,20000'], 'table_seats' => ['sometimes', 'nullable', 'integer', 'between:1,30'],
        ]);
        $before = $data['before'] ?? null;
        // Halaman yang dibuka sebelum setiap orang mempunyai kerusinya sendiri tidak menghantar 'places'.
        $places = $request->input('places');
        throw_unless(is_array($places), ValidationException::withMessages(['seats' => __('admin.events.floor_changed')]));
        $needs = array_filter(Arr::only($data, ['expected', 'table_seats']), fn (?int $value, string $field) => ! $before || ! array_key_exists($field, $before) || $value !== $before[$field], ARRAY_FILTER_USE_BOTH);

        DB::transaction(function () use ($event, $items, $places, $before, $needs) {
            $now = Event::query()->lockForUpdate()->findOrFail($event->id);

            if ($before && ! $before['moved']) {
                $items = $now->floor ?? [];
            } elseif ($before && $before['stamp'] !== self::stamp($now)) {
                throw ValidationException::withMessages(['seats' => __('admin.events.floor_changed')]);
            }

            $tables = collect($items)->where('kind', 'table')->keyBy('id');
            $parties = $event->rsvps()->orderByDesc('pax')->orderBy('name')->get();
            $people = [];

            foreach ($parties as $party) {
                $wanted = self::places($places[$party->id] ?? null);
                $opened = self::places($before['places'][$party->id] ?? null);

                foreach ($party->seating() as $person) {
                    $new = self::take($wanted, $person['name']);
                    $old = self::take($opened, $person['name']);
                    // Orang yang tidak disentuh di halaman ini kekal di tempat yang disimpan oleh orang lain.
                    $same = $before && (! $new || $new === $old);
                    $place = $same ? $person : $new;

                    // Meja yang baru dipilih sudah dibuang oleh orang lain.
                    if ($before && ! $same && $place['table'] !== null && ! $tables->has($place['table'])) {
                        throw ValidationException::withMessages(['seats' => __('admin.events.floor_changed')]);
                    }

                    $people[$party->id][] = ['table' => $tables->has($place['table'] ?? '') ? $place['table'] : null, 'seat' => $place['seat'] ?? null, 'same' => $same];
                }
            }

            $people = self::settle($people, $tables);
            $parties->each(fn (Rsvp $party) => $party->seat($people[$party->id] ?? []));
            $parties->each->save();
            $event->update(['floor' => $items, ...$needs]);
        });
    }

    /**
     * @return list<array{name: string, table: ?string, seat: ?int}>
     */
    private static function places(mixed $rows): array
    {
        return collect(is_array($rows) ? $rows : [])
            ->filter(fn ($row) => is_array($row) && is_string($row['name'] ?? null))
            ->map(fn (array $row) => ['name' => $row['name'], 'table' => is_string($row['table'] ?? null) ? $row['table'] : null, 'seat' => is_int($row['seat'] ?? null) ? $row['seat'] : null])
            ->values()->all();
    }

    /**
     * Ambil orang pertama dengan nama ini, supaya dua orang yang senama mendapat tempat masing-masing.
     *
     * @param  array<int, array{name: string, table: ?string, seat: ?int}>  $rows
     * @return array{name: string, table: ?string, seat: ?int}|null
     */
    private static function take(array &$rows, string $name): ?array
    {
        foreach ($rows as $i => $row) {
            if ($row['name'] === $name) {
                unset($rows[$i]);

                return $row;
            }
        }

        return null;
    }

    /**
     * Satu kerusi untuk seorang. Yang sudah duduk diutamakan, dan yang kerusinya sudah diambil mendapat kerusi kosong pertama di meja itu.
     *
     * @param  array<int, list<array{table: ?string, seat: ?int, same: bool}>>  $people
     * @param  Collection<string, array<string, mixed>>  $tables
     * @return array<int, list<array{0: ?string, 1: ?int}>>
     */
    private static function settle(array $people, Collection $tables): array
    {
        $used = [];
        $settled = array_map(fn (array $rows) => array_fill(0, count($rows), [null, null]), $people);

        foreach ([fn (array $row) => $row['same'], fn () => true] as $turn) {
            foreach ($people as $party => $rows) {
                foreach ($rows as $i => $row) {
                    if ($row['table'] !== null && $settled[$party][$i][0] === null && $turn($row) && $row['seat'] !== null && $row['seat'] >= 0 && $row['seat'] < $tables[$row['table']]['seats'] && ! isset($used[$row['table']][$row['seat']])) {
                        $used[$row['table']][$row['seat']] = true;
                        $settled[$party][$i] = [$row['table'], $row['seat']];
                    }
                }
            }
        }

        $wanted = array_count_values(array_filter(array_column(array_merge(...array_values($people)), 'table')));

        foreach ($people as $party => $rows) {
            foreach ($rows as $i => $row) {
                if ($row['table'] === null || $settled[$party][$i][0] !== null) {
                    continue;
                }

                $table = $tables[$row['table']];
                $seat = collect(range(0, $table['seats'] - 1))->first(fn (int $seat) => ! isset($used[$table['id']][$seat]));

                if ($seat === null) {
                    throw ValidationException::withMessages(['seats' => __('admin.events.table_full', ['name' => $table['label'], 'taken' => $wanted[$table['id']], 'seats' => $table['seats']])]);
                }

                $used[$table['id']][$seat] = true;
                $settled[$party][$i] = [$table['id'], $seat];
            }
        }

        return $settled;
    }
}
