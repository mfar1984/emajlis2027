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
        $data = $request->validate(['text' => ['required', 'string', 'max:3000'], 'venue' => ['nullable', 'string', 'max:200']], ['text' => __('lokasi.error.none')]);
        $text = $data['text'];

        if ($pin = MapPlace::point($text)) {
            return response()->json(['place' => ['name' => null, 'pin' => $pin]]);
        }

        if (! $link = MapPlace::link($text)) {
            return $this->found($maps->search(mb_substr($text, 0, 200)));
        }

        if (! $place = $maps->open($link)) {
            return $this->sorry('link');
        }

        if ($place['pin']) {
            return response()->json(['place' => ['name' => $place['name'], 'pin' => $place['pin']]]);
        }

        // Pautan yang hanya membawa nama: tuan rumah memilih hasil yang betul, atau mengetik tempatnya pada peta di kawasan itu.
        // Pautan paparan peta tidak membawa nama pun, jadi nama yang sudah ditulis dalam borang dicari di situ.
        $name = $place['name'] ?? MapPlace::words($data['venue'] ?? null);
        $places = $name ? $this->byName($maps, $name, $place['near']) : [];

        return $places || $place['near']
            ? response()->json(['places' => $places ?? [], 'near' => $place['near'], 'view' => ! $place['name']])
            : $this->found($places);
    }

    /**
     * Google menyertakan alamat penuh selepas nama, yang jarang sepadan. Jadi nama sahaja dicari, di kawasan yang sama jika diketahui.
     *
     * @return list<array{name: string, about: string, pin: string}>|null
     */
    private function byName(MapPlace $maps, string $name, ?string $near): ?array
    {
        $first = trim(explode(',', $name)[0]);

        return $near ? $maps->search($first, $near) : ($maps->search($name) ?: ($first !== $name && mb_strlen($first) > 3 ? $maps->search($first) : []));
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
