<?php

namespace Tests;

use App\Models\Rsvp;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Ujian ditulis dengan Bahasa Melayu sebagai bahasa asal laman. LanguageTest menguji bahasa asal yang sebenar.
     */
    protected function setUp(): void
    {
        parent::setUp();
        config(['site.default_locale' => 'ms']);
        app()->setLocale('ms');
    }

    /**
     * Seluruh keluarga di satu meja, dari kerusi pertama: [id jemputan => id meja].
     *
     * @param  array<int, string|null>  $tables
     * @return array<int, list<array{name: string, table: ?string, seat: ?int}>>
     */
    protected function together(array $tables): array
    {
        $next = [];

        return collect($tables)->map(fn (?string $table, int $id) => array_map(function (array $person) use ($table, &$next) {
            return ['name' => $person['name'], 'table' => $table, 'seat' => $table ? $next[$table] = ($next[$table] ?? -1) + 1 : null];
        }, Rsvp::query()->findOrFail($id)->seating()))->all();
    }
}
