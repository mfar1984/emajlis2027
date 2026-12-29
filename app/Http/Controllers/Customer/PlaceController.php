<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\MapPlace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Kotak carian pada pemilih lokasi. Ia hanya mencari; titik yang dipilih disimpan bersama medan kad yang lain.
 */
class PlaceController extends Controller
{
    public function __invoke(Request $request, Event $event, MapPlace $maps): JsonResponse
    {
        $text = $request->validate(['text' => ['required', 'string', 'max:3000']], ['text' => __('lokasi.error.none')])['text'];

        if ($pin = MapPlace::point($text)) {
            return response()->json(['place' => ['name' => null, 'pin' => $pin, 'sure' => true]]);
        }

        if (! $link = MapPlace::link($text)) {
            return $this->found($maps->search(mb_substr($text, 0, 200)));
        }

        $place = $maps->open($link);

        if (! $place) {
            return $this->sorry('link');
        }

        // Pautan yang hanya membawa nama: cari nama itu, dan biar tuan rumah memilih hasil yang betul.
        return $place['pin'] ? response()->json(['place' => $place]) : $this->found($this->byName($maps, $place['name']));
    }

    /**
     * Google menyertakan alamat penuh selepas nama, yang jarang sepadan. Nama sahaja dicuba selepas itu.
     *
     * @return list<array{name: string, about: string, pin: string}>|null
     */
    private function byName(MapPlace $maps, string $name): ?array
    {
        $first = trim(explode(',', $name)[0]);

        return $maps->search($name) ?: ($first !== $name && mb_strlen($first) > 3 ? $maps->search($first) : []);
    }

    private function found(?array $places): JsonResponse
    {
        return $places ? response()->json(['places' => $places]) : $this->sorry($places === null ? 'busy' : 'none');
    }

    private function sorry(string $why): JsonResponse
    {
        return response()->json(['errors' => ['text' => [__("lokasi.error.$why")]]], 422);
    }
}
