<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Meja dan penanda pada satu pelan dewan. Pelan membesar mengikut isinya, jadi tiada had meja untuk pelanggan.
 * MOST dan EDGE hanya menghalang permintaan yang tidak munasabah, dan mesti sama dengan resources/js/admin/floor-plan.ts.
 */
class FloorItems
{
    public const MOST = 2000;

    public const EDGE = 20000;

    public const SHAPES = ['round', 'half', 'square', 'long'];

    public const ROLES = ['guest', 'vip', 'main'];

    public const MARKERS = ['pelamin', 'stage', 'buffet', 'cake', 'entrance', 'dj', 'surau'];

    /** Penanda kosong untuk teks sendiri. Ia sentiasa ditawarkan, jadi tidak disenaraikan dalam tetapan penanda. */
    public const OTHER = 'other';

    /** Sama dengan TONES dalam resources/js/admin/floor-plan.ts, yang menyimpan warnanya. */
    public const COLOURS = ['rust', 'teal', 'purple', 'green', 'gold', 'pink', 'blue', 'olive'];

    /** Huruf paling banyak dalam nama meja, tag atau penanda. */
    public const NAME = 40;

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function validate(Request $request): array
    {
        $items = $request->validate([
            'items' => ['present', 'array', 'list', 'max:'.self::MOST],
            'items.*.id' => ['required', 'string', 'distinct', 'regex:/^[a-z0-9]{1,12}$/'],
            'items.*.kind' => ['required', 'in:table,marker'],
            'items.*.x' => ['required', 'integer:strict', 'between:0,'.self::EDGE],
            'items.*.y' => ['required', 'integer:strict', 'between:0,'.self::EDGE],
            'items.*.turn' => ['required', Rule::in([0, 90, 180, 270])],
            'items.*.what' => ['required_if:items.*.kind,marker', Rule::in([...self::MARKERS, self::OTHER])],
            'items.*.name' => ['sometimes', 'nullable', 'string', 'max:'.self::NAME],
            'items.*.shape' => ['required_if:items.*.kind,table', Rule::in(self::SHAPES)],
            'items.*.label' => ['required_if:items.*.kind,table', 'string', 'max:'.self::NAME, 'distinct:ignore_case'],
            'items.*.tag' => ['sometimes', 'nullable', 'string', 'max:'.self::NAME],
            'items.*.colour' => ['sometimes', 'nullable', Rule::in(self::COLOURS)],
            'items.*.seats' => ['required_if:items.*.kind,table', 'integer:strict', 'between:1,30'],
            'items.*.role' => ['required_if:items.*.kind,table', Rule::in(self::ROLES)],
            'items.*.reserved' => ['sometimes', 'boolean:strict'],
        ], ['items.*.label.distinct' => __('admin.halls.label_taken'), 'items.*.label.required_if' => __('admin.halls.label_empty'), 'items.max' => __('admin.halls.full')])['items'];

        return array_map(fn (array $item) => $item['kind'] === 'table'
            ? ['id' => $item['id'], 'kind' => 'table', 'shape' => $item['shape'], 'label' => $item['label'], 'seats' => $item['seats'], 'role' => $item['role'], 'x' => $item['x'], 'y' => $item['y'], 'turn' => $item['turn'], ...filled($item['tag'] ?? null) ? ['tag' => $item['tag']] : [], ...filled($item['colour'] ?? null) ? ['colour' => $item['colour']] : [], ...($item['reserved'] ?? false) ? ['reserved' => true] : []]
            : ['id' => $item['id'], 'kind' => 'marker', 'what' => $item['what'], 'x' => $item['x'], 'y' => $item['y'], 'turn' => $item['turn'], ...filled($item['name'] ?? null) ? ['name' => $item['name']] : []], $items);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{tables: int, seats: int}
     */
    public static function totals(array $items): array
    {
        $tables = array_filter($items, fn (array $item) => $item['kind'] === 'table');

        return ['tables' => count($tables), 'seats' => array_sum(array_column($tables, 'seats'))];
    }
}
