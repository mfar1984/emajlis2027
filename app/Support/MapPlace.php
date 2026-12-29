<?php

namespace App\Support;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Cari titik tepat sesuatu tempat: daripada pautan Google Maps, koordinat, atau nama tempat.
 *
 * Pautan datang daripada pengguna, jadi pelayan hanya membuka alamat Google yang disenaraikan di sini,
 * dan setiap lencongan disemak semula sebelum diikuti.
 */
class MapPlace
{
    /** Pautan pendek daripada butang Kongsi. */
    private const SHORT = ['maps.app.goo.gl', 'goo.gl'];

    private const GOOGLE = '~^((www|maps)\.)?google\.(com|com\.my|com\.sg|com\.bn|co\.id|co\.th)$~';

    private const HOPS = 5;

    /** Halaman Google Maps dibaca setakat ini sahaja (bait). */
    private const PAGE = 1_500_000;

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
        if (preg_match('~https?://\S+~i', $text, $found)) {
            return $found[0];
        }

        return preg_match('~(?<![\w.@-])(maps\.app\.goo\.gl|goo\.gl/maps|(?:(?:www|maps)\.)?google\.[a-z.]{2,6}/maps)\S*~i', $text, $found) ? "https://$found[0]" : null;
    }

    /**
     * Tempat pada pautan Google Maps. 'pin' null bermaksud hanya namanya diketahui, dan 'sure' false bermaksud
     * titik itu cuma tengah peta yang sedang dilihat.
     *
     * @return array{name: string|null, pin: string|null, sure: bool}|null null jika ia bukan pautan Google Maps atau tidak dapat dibuka
     */
    public function open(string $url): ?array
    {
        $name = null;
        $near = null;

        for ($hop = 0; $hop <= self::HOPS; $hop++) {
            if (! $url = self::allowed($url)) {
                return null;
            }

            $short = in_array(parse_url($url, PHP_URL_HOST), self::SHORT, true);

            if (! $short) {
                $found = self::read($url);
                $name = $found['name'] ?? $name;
                $near ??= $found['near'];

                if ($found['pin']) {
                    return ['name' => $name, 'pin' => $found['pin'], 'sure' => true];
                }

                // Peta yang dibuka tanpa memilih tempat: tiada apa lagi untuk dicari pada halamannya.
                if ($near && ! $name) {
                    break;
                }
            }

            if (! $page = $this->fetch($url)) {
                break;
            }

            if ($page->redirect()) {
                $url = self::absolute($page->header('Location'), $url);

                continue;
            }

            if (! $short && $pin = $page->successful() ? self::pinned(self::body($page)) : null) {
                return ['name' => $name, 'pin' => $pin, 'sure' => true];
            }

            break;
        }

        return $name || $near ? ['name' => $name, 'pin' => $near, 'sure' => false] : null;
    }

    /**
     * Cari nama tempat dalam OpenStreetMap.
     *
     * Perkhidmatan percumanya membenarkan satu carian sesaat bagi seluruh laman, dan meminta hasilnya disimpan.
     *
     * @return list<array{name: string, about: string, pin: string}>|null null jika carian tidak dapat dibuat sekarang
     */
    public function search(string $text): ?array
    {
        $text = Str::squish($text);
        $key = 'tempat:'.sha1(app()->getLocale().'|'.Str::lower($text));

        if (is_array($kept = Cache::get($key))) {
            return $kept;
        }

        try {
            // Kunci dibiarkan luput sendiri, jadi dua carian sentiasa berjarak sekurang-kurangnya sesaat.
            Cache::lock('tempat-cari', 2)->block(5);
            $reply = Http::withUserAgent(config('site.name').' ('.config('app.url').')')->withHeaders(['Accept-Language' => app()->getLocale() === 'zh' ? 'zh,en' : app()->getLocale().',en'])
                ->timeout(8)->connectTimeout(4)->acceptJson()
                ->get(config('site.map.search'), array_filter(['q' => $text, 'format' => 'jsonv2', 'limit' => 5, 'countrycodes' => config('site.map.countries')]));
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
            $places[] = ['name' => Str::limit($name, 200, ''), 'about' => Str::limit(implode(', ', $parts[0] === $name ? array_slice($parts, 1) : $parts), 300, ''), 'pin' => $pin];
        }

        Cache::put($key, $places, now()->addDays($places ? 30 : 1));

        return $places;
    }

    /**
     * Alamat yang selamat dibuka, sentiasa melalui https, atau null.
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
            $texts[] = count($stops) > 1 ? end($stops) : null;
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

        return ['name' => $name, 'pin' => $pin, 'near' => preg_match("~@($number),($number)~", $path, $found) ? self::point("$found[1],$found[2]") : null];
    }

    /**
     * Penanda pada gambar peta yang disertakan Google dalam halaman satu tempat.
     */
    private static function pinned(string $page): ?string
    {
        $page = rawurldecode(html_entity_decode($page, ENT_QUOTES | ENT_HTML5));

        return preg_match('~staticmap\?[^"\s]*?markers=(?:[^"&\s]*\|)?('.self::NUMBER.','.self::NUMBER.')(?![\d.])~', $page, $found) ? self::point($found[1]) : null;
    }

    private function fetch(string $url): ?Response
    {
        try {
            return Http::withOptions(['allow_redirects' => false, 'stream' => true])->withHeaders(['Accept-Language' => 'en'])->timeout(8)->connectTimeout(4)->get($url);
        } catch (ConnectionException) {
            return null;
        }
    }

    private static function body(Response $page): string
    {
        $stream = $page->toPsrResponse()->getBody();
        $text = '';

        try {
            while (! $stream->eof() && strlen($text) < self::PAGE) {
                $text .= $stream->read(65536);
            }
        } catch (\RuntimeException) {
            // Sambungan terputus: apa yang sudah dibaca mungkin mencukupi.
        }

        return $text;
    }

    private static function absolute(string $location, string $from): string
    {
        return str_starts_with($location, '/') && ! str_starts_with($location, '//') ? 'https://'.parse_url($from, PHP_URL_HOST).$location : $location;
    }
}
