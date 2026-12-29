<?php

namespace App\Support;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Cari titik tepat sesuatu tempat: daripada pautan Google Maps, koordinat, atau nama tempat.
 *
 * Pautan datang daripada pengguna, jadi pelayan hanya membuka pautan pendek Google Maps untuk melihat ke mana ia
 * membawa. Setiap lencongan disemak semula, dan alamat penuhnya dibaca tanpa dibuka.
 */
class MapPlace
{
    /** Pautan pendek daripada butang Kongsi. Hanya hos ini yang dibuka oleh pelayan. */
    private const SHORT = ['maps.app.goo.gl', 'goo.gl'];

    /** Alamat penuh hanya dibaca dan tidak pernah dibuka, jadi domain Google setiap negara diterima. */
    private const GOOGLE = '~^((www|maps)\.)?google\.(com|[a-z]{2}|com?\.[a-z]{2})$~';

    /** Pautan peta di tengah-tengah teks. Corak yang sama ada dalam resources/js/tempat.js. */
    private const LINK = '~(?<![\w.@/-])(?:https?://)?(?:maps\.app\.goo\.gl|goo\.gl/maps|maps\.google\.[a-z.]{2,6}|(?:www\.)?google\.[a-z.]{2,6}/maps)(?![\w.-])\S*~i';

    private const HOPS = 5;

    private const NUMBER = '[+-]?\d{1,3}(?:\.\d+)?';

    /**
     * "3.139003, 101.686855" menjadi "3.139003,101.686855", atau null jika ia bukan titik di bumi.
     */
    public static function point(?string $text): ?string
    {
        if (! preg_match('/^\s*('.self::NUMBER.')\s*,\s*('.self::NUMBER.')\s*$/', (string) $text, $found)) {
            return null;
        }

        [$lat, $lng] = [(float) $found[1], (float) $found[2]];

        // 0,0 berada di tengah laut, dan hanya muncul apabila lokasi sebenarnya tidak diketahui.
        return abs($lat) > 90 || abs($lng) > 180 || ! $lat && ! $lng ? null : sprintf('%.6F,%.6F', $lat, $lng);
    }

    /**
     * Pautan pertama dalam teks. Aplikasi Google Maps menyalin nama tempat bersama pautannya.
     */
    public static function link(string $text): ?string
    {
        if (! preg_match(self::LINK, $text, $found) && ! preg_match('~https?://\S+~i', $text, $found)) {
            return null;
        }

        return preg_match('~^https?://~i', $found[0]) ? $found[0] : "https://$found[0]";
    }

    /**
     * Nama atau alamat tanpa pautan peta, supaya tetamu tidak melihat pautan panjang pada kad.
     */
    public static function words(?string $text): ?string
    {
        return $text === null ? null : (trim((string) preg_replace(self::LINK, '', $text), " \t\r\n,") ?: null);
    }

    public static function hasLink(string $text): bool
    {
        return preg_match(self::LINK, $text) === 1;
    }

    /**
     * Tempat pada pautan Google Maps. Pautan daripada aplikasi telefon selalunya membawa nama sahaja, jadi 'pin' boleh null
     * dan 'near' hanya kawasannya: cukup untuk membuka peta di situ, tetapi tidak cukup tepat untuk tetamu.
     *
     * @return array{name: string|null, pin: string|null, near: string|null}|null null jika ia bukan pautan Google Maps atau tidak dapat dibuka
     */
    public function open(string $url): ?array
    {
        for ($hop = 0; $hop <= self::HOPS; $hop++) {
            if (! $url = self::allowed($url)) {
                return null;
            }

            if (! in_array(parse_url($url, PHP_URL_HOST), self::SHORT, true)) {
                $found = self::read($url);

                return array_filter($found) ? $found : null;
            }

            try {
                $url = Http::withOptions(['allow_redirects' => false, 'stream' => true])->timeout(8)->connectTimeout(4)->get($url)->header('Location');
            } catch (ConnectionException) {
                return null;
            }
        }

        return null;
    }

    /**
     * Cari nama tempat dalam OpenStreetMap.
     *
     * Perkhidmatan percumanya membenarkan satu carian sesaat bagi seluruh laman, dan meminta hasilnya disimpan.
     *
     * @param  string|null  $near  Hanya cari di sekitar titik ini, kira-kira 30 km
     * @return list<array{name: string, about: string, pin: string}>|null null jika carian tidak dapat dibuat sekarang
     */
    public function search(string $text, ?string $near = null): ?array
    {
        $text = Str::squish($text);
        $key = 'tempat:'.sha1(app()->getLocale().'|'.Str::lower($text)."|$near");

        if (is_array($kept = Cache::get($key))) {
            return $kept;
        }

        [$lat, $lng] = $near ? array_map(floatval(...), explode(',', $near)) : [0, 0];
        $box = $near ? ['viewbox' => implode(',', [$lng - .3, $lat - .3, $lng + .3, $lat + .3]), 'bounded' => 1] : ['countrycodes' => config('site.map.countries')];

        try {
            // Kunci dibiarkan luput sendiri, jadi dua carian sentiasa berjarak sekurang-kurangnya sesaat.
            Cache::lock('tempat-cari', 2)->block(5);
            $reply = Http::withUserAgent(config('site.name').' ('.config('app.url').')')->withHeaders(['Accept-Language' => app()->getLocale() === 'zh' ? 'zh,en' : app()->getLocale().',en'])
                ->timeout(8)->connectTimeout(4)->acceptJson()
                ->get(config('site.map.search'), ['q' => $text, 'format' => 'jsonv2', 'limit' => 5, ...$box]);
        } catch (LockTimeoutException|ConnectionException) {
            return null;
        }

        if (! $reply->successful() || ! is_array($rows = $reply->json())) {
            return null;
        }

        $places = [];

        foreach ($rows as $row) {
            if (! is_array($row) || ! $pin = self::point(($row['lat'] ?? '').','.($row['lon'] ?? ''))) {
                continue;
            }

            $parts = array_map('trim', explode(',', (string) ($row['display_name'] ?? '')));
            $name = (string) ($row['name'] ?? '') ?: $parts[0];

            // Hasil bagi alamat tanpa nama bermula dengan nombor rumah, yang tidak bermakna bersendirian.
            if (ctype_digit($name) && isset($parts[1])) {
                $name = implode(', ', array_splice($parts, 0, 2, ["$parts[0], $parts[1]"]));
            }

            $places[] = ['name' => Str::limit($name, 200, ''), 'about' => Str::limit(implode(', ', $parts[0] === $name ? array_slice($parts, 1) : $parts), 300, ''), 'pin' => $pin];
        }

        Cache::put($key, $places, now()->addDays($places ? 30 : 1));

        return $places;
    }

    /**
     * Alamat Google Maps yang diterima, sentiasa melalui https, atau null.
     */
    private static function allowed(string $url): ?string
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '/';

        if (! $parts || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        // Halaman persetujuan kuki membawa alamat asal bersamanya, jadi ia tidak perlu dibuka.
        if ($host === 'consent.google.com') {
            parse_str($parts['query'] ?? '', $query);

            return is_string($query['continue'] ?? null) && parse_url($query['continue'], PHP_URL_HOST) !== $host ? self::allowed($query['continue']) : null;
        }

        $maps = match (true) {
            $host === 'maps.app.goo.gl' => true,
            $host === 'goo.gl' => str_starts_with($path, '/maps/'),
            preg_match(self::GOOGLE, $host) === 1 => str_starts_with($host, 'maps.') || preg_match('~^/maps(/|$)~', $path) === 1,
            default => false,
        };

        return $maps ? "https://$host$path".(isset($parts['query']) ? "?{$parts['query']}" : '') : null;
    }

    /**
     * Apa yang tertulis pada alamat itu sendiri.
     *
     * @return array{name: string|null, pin: string|null, near: string|null}
     */
    private static function read(string $url): array
    {
        $path = rawurldecode(str_replace('+', ' ', (string) parse_url($url, PHP_URL_PATH)));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $number = self::NUMBER;
        $name = null;

        // !3d dan !4d ialah tempat yang dipilih. Nombor selepas @ hanya tengah skrin, yang boleh jauh daripadanya.
        $pin = preg_match_all("~!3d($number)!4d($number)~", $path, $found, PREG_SET_ORDER) ? self::point(end($found)[1].','.end($found)[2]) : null;

        // Destinasi bagi pautan arah, atau tempat yang dicari.
        $texts = array_map(fn (string $field) => $query[$field] ?? null, ['destination', 'daddr', 'query', 'q', 'll']);

        if (preg_match('~/(?:place|search)/([^/]+)~', $path, $found)) {
            $texts[] = $found[1];
        } elseif (preg_match('~/dir/(.+)~', $path, $found)) {
            $stops = array_filter(explode('/', $found[1]), fn (string $stop) => $stop !== '' && ! preg_match('~^(@|data=|am=)~', $stop));
            $texts[] = end($stops) ?: null;
        }

        foreach ($texts as $text) {
            if (! is_string($text) || trim($text) === '' || str_starts_with($text, '@') || str_starts_with($text, 'data=')) {
                continue;
            }

            if ($point = self::point(preg_replace('/^loc:/', '', $text))) {
                $pin ??= $point;
            } elseif (! preg_match('/\d+°/', $text)) {
                $name ??= Str::limit(Str::squish(mb_scrub($text)), 200, '');
            }
        }

        $near = preg_match("~@($number),($number)~", $path, $found) ? self::point("$found[1],$found[2]") : null;
        $id = $path.' '.(is_string($query['ftid'] ?? null) ? "1s{$query['ftid']}" : '');

        return ['name' => $name, 'pin' => $pin, 'near' => $near ?? (preg_match('~1s0x([0-9a-f]{12,16}):0x~i', $id, $found) ? self::area($found[1]) : null)];
    }

    /**
     * Kawasan sesuatu tempat daripada nombor pengenalannya ("0x31cc…:0x…"). Separuh pertamanya ialah sel S2, iaitu petak kecil
     * di permukaan bumi. Selalunya ia dalam 150 meter daripada tempat itu, tetapi ada yang tersasar beberapa kilometer.
     */
    private static function area(string $cell): ?string
    {
        // Sisi kiub, kemudian dua bit bagi setiap satu daripada 30 aras lengkung Hilbert.
        $id = unpack('J', hex2bin(str_pad($cell, 16, '0', STR_PAD_LEFT)))[1];
        $face = ($id >> 61) & 7;
        $turns = [[0, 1, 3, 2], [0, 2, 3, 1], [3, 2, 0, 1], [3, 1, 0, 2]];
        [$i, $j, $turn] = [0, 0, $face & 1];

        for ($shift = 59; $shift > 0; $shift -= 2) {
            $step = ($id >> $shift) & 3;
            $corner = $turns[$turn][$step];
            [$i, $j] = [$i * 2 + ($corner >> 1), $j * 2 + ($corner & 1)];
            $turn ^= [1, 0, 0, 3][$step];
        }

        [$u, $v] = array_map(function (int $at) {
            $s = ($at + .5) / 2 ** 30;

            return $s >= .5 ? (4 * $s * $s - 1) / 3 : (1 - 4 * (1 - $s) ** 2) / 3;
        }, [$i, $j]);
        [$x, $y, $z] = match ($face) {
            0 => [1, $u, $v], 1 => [-$u, 1, $v], 2 => [-$u, -$v, 1], 3 => [-1, -$v, -$u], 4 => [$v, -1, -$u], 5 => [$v, $u, -1], default => [0, 0, 0],
        };

        return $x || $y || $z ? self::point(sprintf('%.6F,%.6F', rad2deg(atan2($z, hypot($x, $y))), rad2deg(atan2($y, $x)))) : null;
    }
}
