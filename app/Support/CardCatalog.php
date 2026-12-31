<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Koleksi kad digital. Setiap folder dalam public/koleksi-kad ialah satu kad,
 * jadi menambah kad bermaksud menambah folder. Lihat public/koleksi-kad/README.md.
 *
 * Kad baharu dan perubahan daripada panel admin disimpan dalam folder kedua, $own, dengan
 * bentuk yang sama. Fail di situ mengatasi fail asal, jadi folder dalam git tidak pernah diubah.
 */
class CardCatalog
{
    /** Medan kad.json yang menentukan rupa. Kad yang sudah aktif mengekalkan nilai lamanya apabila staf mengubahnya. */
    public const LOOK = ['huruf', 'bukaan', 'ruang_tulisan', 'bentuk_gambar', 'warna', 'segel', 'corak'];

    /** Folder rupa lama dalam folder panel. Nama ini tidak boleh menjadi slug. */
    private const KEPT = '_lama';

    /** Folder dalam git bagi rekaan yang sudah dikeluarkan. Ia tidak dijual, tetapi masih melukis kad yang sudah memakainya. */
    public const RETIRED = '_bersara';

    public const ENTRANCES = ['mekar', 'tumbuh', 'turun', 'naik', 'kiri', 'kanan', 'pudar', 'lukis', 'pusing', 'lambung', 'diam'];

    public const MOTIONS = ['buai', 'apung', 'hanyut', 'kelip', 'nyala', 'pusing', 'diam'];

    public const COLOURS = [
        'dinding' => 'wall', 'teks' => 'text', 'kertas' => 'paper', 'tulisan' => 'ink', 'garis' => 'line',
        'pintu' => 'door', 'hiasan' => 'foil', 'butang' => 'button', 'atas_butang' => 'on', 'muka' => 'cover',
    ];

    private ?Collection $cards = null;

    private ?array $themes = null;

    private array $kept = [];

    private array $retired = [];

    public function __construct(private readonly string $path, private readonly ?string $own = null) {}

    /**
     * Semua kad yang dijual, mengikut slug dan disusun mengikut kod.
     */
    public function all(): Collection
    {
        return $this->everything()->where('active', true);
    }

    /**
     * Termasuk draf. Folder yang rosak dilaporkan dalam log dan dilangkau,
     * supaya satu kesilapan tidak menutup seluruh kedai.
     */
    public function everything(): Collection
    {
        return $this->cards ??= collect([$this->path, $this->own])->filter()
            ->flatMap(fn (string $path) => glob("$path/*/kad.json"))
            ->map(fn (string $file) => basename(dirname($file)))
            ->unique()
            // Perubahan panel bagi rekaan yang sudah bersara masih ada dalam folder kedua.
            ->reject(fn (string $slug) => $this->shipped($slug) === null && $this->isRetired($slug))
            ->mapWithKeys(function (string $slug) {
                try {
                    return [$slug => $this->read($slug)];
                } catch (Throwable $error) {
                    report($this->problem($slug, 'dilangkau', $error));

                    return [];
                }
            })
            ->sortBy('code');
    }

    /**
     * Susunan lalai katalog: satu kad daripada setiap tema bergilir-gilir, supaya baris pertama pelbagai.
     */
    public function mixed(): Collection
    {
        return $this->all()->groupBy('theme')
            ->flatMap(fn (Collection $cards) => $cards->sortBy(fn (array $card) => $card['art'] === null)->values()->map(fn (array $card, int $turn) => [...$card, 'turn' => $turn]))
            ->sortBy('turn');
    }

    public function find(string $slug): ?array
    {
        return $this->all()->get($slug);
    }

    /**
     * Rekaan bagi kad yang sudah dimiliki, termasuk draf dan rekaan yang sudah bersara.
     *
     * @return array<string, mixed>|null
     */
    public function owned(string $slug): ?array
    {
        return $this->everything()->get($slug) ?? $this->retired($slug);
    }

    /** Adakah staf pernah mengubah kad ini dalam panel admin. */
    public function isEdited(string $slug): bool
    {
        return $this->own !== null && is_dir("{$this->own}/$slug");
    }

    public function isRetired(string $slug): bool
    {
        return is_file("{$this->path}/".self::RETIRED."/$slug/kad.json");
    }

    /**
     * Rekaan dalam folder _bersara, dengan perubahan panel admin yang pernah dibuat padanya.
     *
     * @return array<string, mixed>|null
     */
    private function retired(string $slug): ?array
    {
        if (! $this->isRetired($slug)) {
            return null;
        }

        return $this->retired[$slug] ??= rescue(fn () => [...$this->build($slug, $this->old($slug), fn (string $name) => $this->first(array_filter([$this->own ? "{$this->own}/$slug" : null, $this->oldFolder($slug)]), $name)), 'active' => false]);
    }

    /**
     * @return array<string, mixed> Isi kad.json sebelum rekaan itu bersara
     */
    private function old(string $slug): array
    {
        $own = $this->own && is_file("{$this->own}/$slug/kad.json") ? $this->json("{$this->own}/$slug/kad.json") : [];

        return array_replace($this->json("{$this->oldFolder($slug)}/kad.json"), $own);
    }

    private function oldFolder(string $slug): string
    {
        return "{$this->path}/".self::RETIRED."/$slug";
    }

    /**
     * Rekaan $slug sudah diganti dengan rekaan baharu yang memakai nama sama. Simpan rupa lamanya, dan pulangkan namanya
     * untuk events.card_version. Selepas itu hanya harga daripada panel admin dikekalkan pada rekaan baharu.
     */
    public function supersede(string $slug): string
    {
        $version = $this->store($slug, $this->old($slug));
        $own = "{$this->own}/$slug";

        if (is_dir($own)) {
            $price = is_file("$own/kad.json") ? array_intersect_key($this->json("$own/kad.json"), ['harga' => null]) : [];
            File::deleteDirectory($own);

            if ($price) {
                File::ensureDirectoryExists($own);
                File::put("$own/kad.json", json_encode($price, JSON_THROW_ON_ERROR));
            }
        }

        $this->refresh();

        return $version;
    }

    /**
     * @param  array<int, string>  $slugs
     */
    public function only(array $slugs): Collection
    {
        return collect($slugs)->map(fn (string $slug) => $this->find($slug))->filter()->keyBy('slug');
    }

    /**
     * Nama tema dalam bahasa semasa, mengikut kunci.
     *
     * @return array<string, string>
     */
    public function themes(): array
    {
        return array_map($this->localised(...), $this->themeNames());
    }

    /**
     * @return array<string, array<string, string>> Nama dalam setiap bahasa, mengikut kunci tema
     */
    public function themeNames(): array
    {
        return $this->themes ??= array_merge($this->shippedThemes(), $this->own && is_file("{$this->own}/tema.json") ? $this->json("{$this->own}/tema.json") : []);
    }

    /**
     * @return array<string, array<string, string>> Tema dalam git sahaja
     */
    public function shippedThemes(): array
    {
        return $this->json("{$this->path}/tema.json");
    }

    /**
     * Baca semula daripada fail selepas panel admin mengubahnya.
     */
    public function refresh(): void
    {
        $this->cards = $this->themes = null;
        $this->kept = $this->retired = [];
    }

    /**
     * Isi kad.json: fail asal, dengan perubahan daripada panel admin di atasnya.
     *
     * @return array<string, mixed>
     */
    public function raw(string $slug): array
    {
        return array_replace($this->shipped($slug) ?? [], $this->own && is_file("{$this->own}/$slug/kad.json") ? $this->json("{$this->own}/$slug/kad.json") : []);
    }

    /**
     * Isi kad.json dalam git, atau null bagi kad yang dicipta dalam panel admin.
     *
     * @return array<string, mixed>|null
     */
    public function shipped(string $slug): ?array
    {
        return is_file("{$this->path}/$slug/kad.json") ? $this->json("{$this->path}/$slug/kad.json") : null;
    }

    /**
     * Lokasi satu fail kad, mendahulukan yang dimuat naik dalam panel admin.
     */
    public function file(string $slug, string $name): ?string
    {
        return $this->first(array_map(fn (string $path) => "$path/$slug", array_filter([$this->own, $this->path])), $name);
    }

    /** Corak kad lain, termasuk rekaan yang sudah bersara. */
    private function motif(string $slug): ?string
    {
        return $this->file($slug, 'corak.svg') ?? $this->first([$this->oldFolder($slug)], 'corak.svg');
    }

    /** @param  list<string>  $folders */
    private function first(array $folders, string $name): ?string
    {
        foreach ($folders as $folder) {
            if (file_exists("$folder/$name")) {
                return "$folder/$name";
            }
        }

        return null;
    }

    /**
     * Bentuk butang tengah yang boleh menjadi rupa asal. Butang bergambar hanya untuk gambar tuan rumah.
     *
     * @return list<string>
     */
    public static function seals(): array
    {
        return array_values(array_diff(CardLook::SEALS, ['gambar']));
    }

    private function json(string $file): array
    {
        return json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Kad lain yang paling hampir: tema yang sama dahulu, kemudian jenis majlis yang sama.
     */
    public function related(array $card, int $count): Collection
    {
        return $this->all()->except($card['slug'])
            ->sortByDesc(fn (array $other) => ($other['theme'] === $card['theme'] ? 10 : 0) + count(array_intersect($other['events'], $card['events'])))
            ->take($count);
    }

    /**
     * Isi contoh untuk satu kad pada satu suasana (site.events), atau pada majlis yang lebih khusus
     * di bawahnya (site.occasions). Pasangan contoh milik kad kekal untuk semua majlis perkahwinan.
     */
    public function sample(string $event, ?array $card = null, ?string $occasion = null): array
    {
        $preset = config("site.cards.$event");
        $own = $event === ($card['sample']['majlis'] ?? 'wedding') ? ($card['sample'] ?? []) : [];

        if ($occasion && $event !== 'wedding') {
            $own = [];
        }

        $name = $own['nama'] ?? ($occasion && Lang::has("occasions.$occasion.card") ? __("occasions.$occasion.card") : __("events.$event.card"));

        return [
            'event' => $event,
            'design' => $card['slug'] ?? $preset['design'],
            'initials' => $own['singkatan'] ?? $preset['initials'],
            'at' => $preset['at'],
            'image' => $preset['image'],
            'focus' => $preset['focus'],
            'name' => $name,
            'stacked' => str_replace(' & ', "\n&\n", $name),
            'date' => __("events.$event.date"),
            'kind' => match (true) {
                isset($own['jenis']) => $this->localised($own['jenis']),
                $occasion !== null => __("occasions.$occasion"),
                default => __("kad.$event.kind"),
            },
            'by' => $own['oleh'] ?? __("kad.$event.by"),
            ...collect(['host', 'invite', 'venue', 'place'])->mapWithKeys(fn ($part) => [$part => __("kad.$event.$part")]),
            'programme' => collect($preset['times'])->map(fn ($time, $i) => ['time' => $time, 'what' => __("kad.$event.p".($i + 1))])->all(),
        ];
    }

    /**
     * Isi kad pelanggan: nama, tarikh dan tempat mereka sendiri di atas isi contoh.
     *
     * @param  array{type: string, type_name?: ?string, name: string, date: ?string, venue: ?string}  $own
     * @return array<string, mixed>
     */
    public function personal(array $card, array $own): array
    {
        $names = preg_split('/\s+(?:&|dan|and|与)\s+/iu', $own['name'], 2);

        return array_replace($this->sample($this->types()[$own['type']], $card, $own['type']), array_filter([
            'kind' => $own['type'] === EventForm::OTHER ? EventForm::typeName($own['type'], $own['type_name'] ?? null) : null,
            'name' => $own['name'],
            'stacked' => implode("\n&\n", $names),
            'initials' => implode(' & ', array_map(fn (string $name) => Str::upper(Str::substr($name, 0, 1)), $names)),
            'date' => $own['date'] ? CarbonImmutable::parse($own['date'])->locale(app()->getLocale())->isoFormat('LL') : null,
            'venue' => $own['venue'],
        ]));
    }

    /**
     * Semua majlis dalam menu, mengikut kunci => suasana.
     *
     * @return array<string, string>
     */
    public function occasions(?array $card = null): array
    {
        $all = array_merge(...array_column(config('site.occasions'), 'items'));

        return $card ? array_filter($all, fn (string $event) => in_array($event, $card['events'], true)) : $all;
    }

    /**
     * Semua jenis acara yang boleh ditempah, termasuk yang tidak memerlukan kad.
     *
     * @return array<string, string>
     */
    public function types(): array
    {
        return [...$this->occasions(), ...config('site.camera_occasions')];
    }

    /**
     * Teks muka depan kad bagi setiap majlis yang sesuai, supaya katalog boleh menukarnya apabila ditapis.
     */
    public function faces(array $card): array
    {
        return collect($this->occasions($card))->map(function (string $event, string $occasion) use ($card) {
            $sample = $this->sample($event, $card, $occasion);

            return [
                'kind' => $sample['kind'],
                'name' => $sample[$card['art'] ? 'stacked' : 'name'],
                'date' => $sample['date'],
                'main' => $event === $card['events'][0],
                ...($card['art'] ? [] : ['image' => asset("images/kecil-{$sample['image']}.webp"), 'focus' => $sample['focus']]),
            ];
        })->all();
    }

    /**
     * CSS untuk kad yang diberi: warna dan corak, diikuti gaya.css folder itu jika ada.
     */
    public function css(iterable $cards): string
    {
        $cards = collect($cards);
        // Fail fon tambahan hanya dimuat apabila ada kad yang memakainya. @import mesti berada di baris pertama.
        $fonts = $cards->contains('font', 'sendiri') ? '@import url("'.Vite::asset('resources/css/huruf.css')."\");\n" : '';

        return $fonts.$cards->map(function (array $card) {
            // Tajuk kecil dalam kad mengikut fon nama, kecuali tuan rumah sudah memilih fonnya sendiri.
            $heads = $card['font'] === 'sendiri' ? "[data-design='{$card['slug']}']:not([style*='--font-serif']) .kad-screen{--font-serif:".CardLook::heading($card['face']).'}' : '';

            return "[data-design='{$card['slug']}']{{$this->vars($card)}}$heads{$card['css']}";
        })->implode("\n");
    }

    /**
     * Pemboleh ubah CSS satu kad.
     *
     * @param  array<string, mixed>  $card
     */
    public function vars(array $card): string
    {
        return collect($card['colours'])->map(fn ($value, $name) => "--k-$name:$value")->values()
            ->push("--k-motif:{$card['motif']}", "--k-cut:{$card['cut']}", "--k-top:{$card['space'][0]}%", "--k-bottom:{$card['space'][1]}%", ...CardLook::extras($card))
            ->implode(';');
    }

    /**
     * Simpan rupa semasa satu kad sebelum ia diubah, dan pulangkan namanya untuk events.card_version.
     */
    public function keep(string $slug): string
    {
        return $this->store($slug, $this->raw($slug));
    }

    /** @param  array<string, mixed>  $data  Isi kad.json yang disimpan */
    private function store(string $slug, array $data): string
    {
        $version = Str::lower(Str::random(12));
        $folder = "{$this->own}/".self::KEPT."/$version";
        File::ensureDirectoryExists($folder);

        if (is_dir("{$this->own}/$slug")) {
            File::copyDirectory("{$this->own}/$slug", $folder);
        }

        // Corak yang dipinjam disalin, kerana kad asalnya boleh dipadam kemudian.
        if (! in_array($data['corak'] ?? null, [null, 'none'], true)) {
            if ($motif = $this->motif($data['corak'])) {
                File::copy($motif, "$folder/corak.svg");
            }

            $data['corak'] = null;
        }

        File::put("$folder/kad.json", json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $version;
    }

    /**
     * Kad dengan rupa lamanya. Nama, harga dan tema tetap yang semasa.
     *
     * @return array<string, mixed>|null
     */
    public function kept(string $slug, string $version): ?array
    {
        return $this->kept["$slug/$version"] ??= rescue(function () use ($slug, $version) {
            $folder = "{$this->own}/".self::KEPT."/$version";
            $old = $this->json("$folder/kad.json");
            // Rupa yang disimpan sebelum rekaan itu bersara atau diganti memakai lukisan lama.
            $past = $this->isRetired($slug) && ($this->shipped($slug)['terbitan'] ?? null) !== ($old['terbitan'] ?? 1);
            $now = array_diff_key($past && $this->shipped($slug) === null ? $this->old($slug) : $this->raw($slug), array_flip([...self::LOOK, 'salam', 'terbitan']));

            return $this->build($slug, [...$old, ...$now], fn (string $name) => $this->first([$folder, $past ? $this->oldFolder($slug) : "{$this->path}/$slug"], $name));
        });
    }

    /**
     * Kad daripada nilai yang belum disimpan, untuk pratonton dalam panel admin.
     *
     * @param  array<string, mixed>  $data  Isi kad.json
     * @return array<string, mixed>
     */
    public function draft(string $slug, array $data, bool $cover): array
    {
        return $this->build($slug, $data, fn (string $name) => $cover || in_array($name, ['corak.svg', 'gaya.css'], true) ? $this->file($slug, $name) : null);
    }

    private function read(string $slug): array
    {
        return $this->build($slug, $this->raw($slug), fn (string $name) => $this->file($slug, $name));
    }

    /**
     * @param  array<string, mixed>  $data  Isi kad.json
     * @param  Closure(string): ?string  $file  Lokasi satu fail kad ini
     * @return array<string, mixed>
     */
    private function build(string $slug, array $data, Closure $file): array
    {
        $locales = array_keys(config('site.locales'));

        Validator::make([...$data, 'folder' => $slug], [
            'folder' => 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
            'kod' => 'required|string|max:12',
            'harga' => 'required|integer|min:0',
            'tema' => 'required|in:'.implode(',', array_keys($this->themes())),
            'majlis' => 'required|array|min:1',
            'aktif' => 'nullable|boolean:strict',
            'majlis.*' => 'in:'.implode(',', array_keys(config('site.events'))),
            'huruf' => 'required|in:'.implode(',', [...array_keys(CardLook::ORIGINAL), ...array_keys(CardLook::FONTS)]),
            'bukaan' => 'required|in:'.implode(',', [...CardLook::OPENINGS, CardLook::SCENE]),
            'segel' => 'nullable|array:bentuk,ikon,warna',
            'segel.bentuk' => 'nullable|in:'.implode(',', [...self::seals(), CardLook::SCENE]),
            'segel.ikon' => 'nullable|in:'.implode(',', array_keys(CardLook::MARKS)),
            'segel.warna' => ['nullable', 'regex:/^#[0-9a-f]{6}$/iD'],
            'terbitan' => 'nullable|integer',
            'salam' => 'nullable|string|max:120',
            'corak' => 'nullable|string|regex:/^[a-z0-9-]+$/D',
            'bentuk_gambar' => 'nullable|regex:/^[\d.%rem ]+$/',
            'ruang_tulisan.atas' => 'nullable|integer|between:0,80',
            'ruang_tulisan.bawah' => 'nullable|integer|between:0,80',
            'warna' => 'required|array:'.implode(',', array_keys(self::COLOURS)),
            ...collect(self::COLOURS)->keys()->mapWithKeys(fn ($name) => ["warna.$name" => ($name === 'muka' ? 'nullable' : 'required').'|hex_color']),
            ...collect($locales)->flatMap(fn ($locale) => ["nama.$locale" => 'required|string', "cerita.$locale" => 'required|string']),
        ])->validate();

        $cover = $file('depan.webp');
        $thumb = $file('kecil.webp');
        $motif = match ($data['corak'] ?? null) {
            null => $file('corak.svg'),
            'none' => null,
            default => $this->motif($data['corak']),
        };
        $style = $file('gaya.css');
        $motion = $file('gerak');
        $face = CardLook::ORIGINAL[$data['huruf']] ?? $data['huruf'];

        // Lapisan gerakan dilukis untuk muka depan asal, jadi muka depan yang diganti dipaparkan tanpa gerakan.
        if ($motion && $cover && dirname($motion) !== dirname($cover)) {
            $motion = null;
        }

        $scene = $file('adegan');

        // Adegan 3D juga dibina bersama muka depannya.
        if ($scene && (! $cover || dirname($scene) !== dirname($cover) || ! is_file("$scene/pentas.html"))) {
            $scene = null;
        }

        $card = [
            'slug' => $slug,
            'code' => $data['kod'],
            'price' => $data['harga'],
            'active' => $data['aktif'] ?? true,
            'names' => $data['nama'],
            'stories' => $data['cerita'],
            'theme' => $data['tema'],
            'events' => $data['majlis'],
            // 'face' ialah kunci dalam CardLook::FONTS. Fon di luar empat gaya asal dilukis dengan pemboleh ubah --h-*.
            'face' => $face,
            'font' => array_search($face, CardLook::ORIGINAL, true) ?: 'sendiri',
            'opening' => $data['bukaan'],
            'seal' => $data['segel']['bentuk'] ?? 'bulat',
            'mark' => $data['segel']['ikon'] ?? null,
            'seal_colour' => $data['segel']['warna'] ?? null,
            'cover' => $cover,
            'art' => $cover ? $this->asset($cover) : null,
            'thumb' => $thumb ? $this->asset($thumb) : null,
            'motion' => $motion ? $this->motion($motion, $slug) : null,
            'scene' => $scene,
            'greeting' => $data['salam'] ?? null,
            'sample' => $data['contoh'] ?? [],
            'space' => [$data['ruang_tulisan']['atas'] ?? 30, $data['ruang_tulisan']['bawah'] ?? 30],
            'cut' => $data['bentuk_gambar'] ?? '.5rem',
            'colours' => collect(self::COLOURS)->mapWithKeys(fn ($css, $name) => [$css => $data['warna'][$name] ?? $data['warna']['tulisan']])->all(),
            'motif' => $motif ? 'url("data:image/svg+xml;base64,'.base64_encode(file_get_contents($motif)).'")' : 'none',
            'css' => $style ? trim(file_get_contents($style)) : '',
        ];

        return $scene ? $card : CardLook::plain($card);
    }

    /**
     * Pentas 3D satu kad: susunan lapisan, gaya, dan gambarnya. Kodnya ialah resources/js/adegan/{slug}.js.
     *
     * @param  array<string, mixed>  $card
     * @return array{html: string, css: string, seal: string, folder: string, version: int}|null
     */
    public function scene(array $card): ?array
    {
        if (! ($folder = $card['scene'] ?? null)) {
            return null;
        }

        $version = max(array_map(filemtime(...), glob("$folder/*")));
        $url = asset(ltrim(Str::after($folder, public_path()), '/'));

        return [
            'html' => preg_replace('/src="([\w-]+\.webp)"/', "src=\"$url/\$1?v=$version\"", file_get_contents("$folder/pentas.html")),
            'css' => preg_replace('/url\(([\w-]+\.webp)\)/', "url($url/\$1?v=$version)", file_get_contents("$folder/adegan.css")),
            'seal' => "$url/segel.webp?v=$version",
            'folder' => $url,
            'version' => $version,
        ];
    }

    /**
     * Huruf, bukaan dan butang setiap rekaan bagi telefon contoh, yang boleh bertukar rekaan di pelayar.
     *
     * @param  iterable<array<string, mixed>>  $cards
     * @return array<string, array{scene: bool, opening: string, font: string, seal: ?string}>
     */
    public function looks(iterable $cards): array
    {
        return collect($cards)->mapWithKeys(fn (array $card) => [$card['slug'] => [
            'scene' => (bool) $card['scene'],
            'opening' => $card['opening'],
            'font' => $card['font'],
            'seal' => $this->scene($card)['seal'] ?? null,
        ]])->all();
    }

    /**
     * Lapisan yang bergerak pada muka depan, daripada gerak/gerak.json. Folder menyatakan gambar, kedudukan
     * dan masa sahaja; kesan gerakan itu sendiri dikongsi semua kad dalam app.css.
     */
    private function motion(string $folder, string $slug): ?array
    {
        if (! is_file("$folder/gerak.json")) {
            return null;
        }

        try {
            return $this->readMotion($folder);
        } catch (Throwable $error) {
            report($this->problem($slug, 'dipaparkan tanpa gerakan', $error));

            return null;
        }
    }

    private function readMotion(string $folder): array
    {
        $data = json_decode(file_get_contents("$folder/gerak.json"), true, flags: JSON_THROW_ON_ERROR);
        $image = ['regex:/^[a-z0-9-]+\.(webp|png)$/'];

        Validator::make($data, [
            'latar' => ['nullable', ...$image],
            'tulisan' => 'nullable|in:tulis,naik',
            'bahan' => 'required|array',
            'bahan.*.fail' => 'required|array|min:1',
            'bahan.*.fail.*' => $image,
            'bahan.*.paksi' => 'required|array|size:2',
            'bahan.*.paksi.*' => 'numeric',
            'kumpulan' => 'required|array',
            'kumpulan.*.paksi' => 'required|array|size:2',
            'kumpulan.*.paksi.*' => 'numeric',
            'kumpulan.*.buai' => 'required|numeric',
            'kumpulan.*.lapisan' => 'required|array',
            'kumpulan.*.lapisan.*.bahan' => 'required|in:'.implode(',', array_keys($data['bahan'] ?? [])),
            ...collect(['x', 'y', 'lebar', 'putar', 'mula', 'buai'])->mapWithKeys(fn ($field) => ["kumpulan.*.lapisan.*.$field" => 'required|numeric']),
            'kumpulan.*.lapisan.*.masuk' => 'in:'.implode(',', self::ENTRANCES),
            'kumpulan.*.lapisan.*.gerak' => 'in:'.implode(',', self::MOTIONS),
            'kumpulan.*.lapisan.*.masa' => 'numeric|not_in:0',
            'jatuh.arah' => 'in:turun,naik',
            'jatuh.fail' => 'required_with:jatuh|array|min:1',
            'jatuh.fail.*' => $image,
            'jatuh.bilangan' => 'required_with:jatuh|integer|between:1,40',
        ])->validate();

        $link = fn (string $file) => $this->asset("$folder/$file");
        $data['latar'] = isset($data['latar']) ? $link($data['latar']) : null;
        $data['bahan'] = array_map(fn (array $part) => [...$part, 'fail' => array_map($link, $part['fail'])], $data['bahan']);

        if (isset($data['jatuh'])) {
            $data['jatuh']['fail'] = array_map($link, $data['jatuh']['fail']);
        }

        return $data;
    }

    private function problem(string $slug, string $outcome, Throwable $error): RuntimeException
    {
        return new RuntimeException("Kad digital \"$slug\" $outcome: {$error->getMessage()}", previous: $error);
    }

    public function name(array $card): string
    {
        return $this->localised($card['names']);
    }

    public function story(array $card): string
    {
        return $this->localised($card['stories']);
    }

    /**
     * Teks carian: kod dan nama dalam semua bahasa, tema dan jenis majlis.
     */
    public function keywords(array $card): string
    {
        return Str::lower(implode(' ', [
            $card['code'], ...array_values($card['names']), $this->themes()[$card['theme']],
            ...array_map(fn ($occasion) => __("occasions.$occasion"), array_keys($this->occasions($card))),
        ]));
    }

    private function localised(array $text): string
    {
        return $text[app()->getLocale()] ?? $text[config('app.fallback_locale')] ?? reset($text);
    }

    private function asset(string $file): string
    {
        return asset(ltrim(Str::after($file, public_path()), '/')).'?v='.filemtime($file);
    }
}
