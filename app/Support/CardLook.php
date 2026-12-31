<?php

namespace App\Support;

use App\Models\Event;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use IntlCalendar;

/**
 * Rupa dan isi tambahan yang dipilih oleh tuan rumah untuk kadnya, di atas rekaan asal.
 *
 * Hanya pilihan yang berbeza daripada DEFAULTS disimpan dalam events.look, jadi kad yang tidak pernah diubah kekal seperti rekaan asalnya.
 * Null bermaksud "ikut rekaan". Gambar yang dimuat naik disimpan berasingan dalam events.look_files.
 */
class CardLook
{
    public const DEFAULTS = [
        'font' => null, 'text' => null, 'size' => null, 'place' => null, 'cover' => null,
        'back' => null, 'back_colour' => null, 'back_y' => 50, 'back_zoom' => 1, 'back_fade' => 50, 'art' => true, 'fall' => true, 'whole' => false, 'rule' => null,
        'palette' => null, 'paper' => null, 'ink' => null, 'button' => null, 'door' => null,
        'opening' => null, 'motif' => null,
        'seal' => null, 'mark' => null, 'initials' => null, 'label' => null, 'seal_colour' => null, 'pulse' => true,
        'kind' => null, 'hijri' => false, 'hijri_shift' => 0,
        'formal' => false, 'greeting' => null, 'hosts1' => null, 'hosts2' => null, 'invite' => null, 'full1' => null, 'full2' => null,
        'gallery' => true, 'gallery_grid' => false, 'reply_by' => null, 'counts' => false,
    ];

    /** Pilihan yang dipulangkan oleh "Kembali ke asal" dalam setiap bahagian. */
    public const GROUPS = [
        'font' => ['font', 'text', 'size', 'place', 'cover'],
        'back' => ['back', 'back_colour', 'back_y', 'back_zoom', 'back_fade', 'art', 'fall', 'whole', 'rule', 'cover'],
        'colour' => ['palette', 'paper', 'ink', 'button', 'door'],
        'open' => ['opening', 'motif', 'door'],
        'seal' => ['seal', 'mark', 'initials', 'label', 'seal_colour', 'pulse'],
    ];

    /** Huruf nama: nama fon, kumpulan, saiz berbanding huruf lain, dan tebal. Failnya dimuat oleh resources/css/huruf.css. */
    public const FONTS = [
        'great-vibes' => ['Great Vibes', 'hand', 3.1, 400], 'parisienne' => ['Parisienne', 'hand', 2.6, 400], 'allura' => ['Allura', 'hand', 3.2, 400],
        'alex-brush' => ['Alex Brush', 'hand', 3, 400], 'pinyon' => ['Pinyon Script', 'hand', 2.8, 400], 'dancing' => ['Dancing Script', 'hand', 2.8, 500],
        'playfair' => ['Playfair Display', 'classic', 2.5, 500], 'marcellus' => ['Marcellus', 'classic', 2.5, 400], 'cormorant' => ['Cormorant Garamond', 'classic', 2.9, 500],
        'cinzel' => ['Cinzel', 'classic', 2.1, 400], 'italiana' => ['Italiana', 'classic', 2.7, 400],
        'el-messiri' => ['El Messiri', 'classic', 2.35, 500], 'yeseva' => ['Yeseva One', 'classic', 2.3, 400],
        'jakarta' => ['Plus Jakarta Sans Variable', 'modern', 2.5, 500], 'josefin' => ['Josefin Sans', 'modern', 2.5, 300], 'poiret' => ['Poiret One', 'modern', 2.6, 400],
        'fredoka' => ['Fredoka', 'fun', 2.5, 400], 'pacifico' => ['Pacifico', 'fun', 2.2, 400],
    ];

    /** Huruf ayat lain pada kad. Yang pertama ialah huruf asal. */
    public const TEXTS = ['jakarta' => 'Plus Jakarta Sans Variable', 'lora' => 'Lora', 'cormorant' => 'Cormorant Garamond', 'josefin' => 'Josefin Sans'];

    /** Empat gaya huruf yang asal dalam kad.json, dan fonnya. Rekaan lain menulis kunci FONTS terus. */
    public const ORIGINAL = ['skrip' => 'great-vibes', 'klasik' => 'playfair', 'anggun' => 'marcellus', 'moden' => 'jakarta'];

    private const SIZES = ['small' => .82, 'large' => 1.18];

    /** Ruang di atas dan di bawah nama, dalam peratus tinggi muka depan. */
    private const PLACES = ['top' => [7, 52], 'middle' => [25, 25], 'bottom' => [50, 14]];

    public const OPENINGS = ['sampul', 'pintu', 'tirai', 'surat', 'buku', 'gulung', 'bulatan', 'pudar', 'terus'];

    /** Bukaan dan butang yang dibina dalam adegan 3D sebuah kad, dan gantinya apabila adegan itu tidak dipaparkan. */
    public const SCENE = 'adegan';

    public const PLAIN = ['opening' => 'pintu', 'seal' => 'lilin'];

    public const SEALS = ['bulat', 'lilin', 'bunga', 'hati', 'permata', 'plak', 'gambar', 'tulisan'];

    public const MARKS = [
        'hati' => 'M12 20s-8-5-8-11a4.4 4.4 0 0 1 8-2.5A4.4 4.4 0 0 1 20 9c0 6-8 11-8 11z',
        'cincin' => 'M9 20a5.5 5.5 0 1 0 0-11 5.5 5.5 0 0 0 0 11zM15 20a5.5 5.5 0 1 0 0-11 5.5 5.5 0 0 0 0 11zM7 6l2-2.5L11 6 9 9z',
        'bulan' => 'M15 4a8.5 8.5 0 1 0 5 12A7 7 0 0 1 15 4zM19 6l.8 1.7 1.8.2-1.3 1.3.3 1.9-1.6-.9-1.6.9.3-1.9-1.3-1.3 1.8-.2z',
        'bunga' => 'M12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM12 9.5c-3-3-1.5-6 0-6s3 3 0 6zM12 14.5c-3 3-1.5 6 0 6s3-3 0-6zM9.5 12c-3-3-6-1.5-6 0s3 3 6 0zM14.5 12c3-3 6-1.5 6 0s-3 3-6 0z',
    ];

    /** Kertas, tulisan, garis, penutup, hiasan dan butang. */
    public const PALETTES = [
        'emas' => ['#fffaf0', '#5a4016', '#c9a45c', '#a9823f', '#fbe9c4', '#8a6424'],
        'hijau' => ['#fbfcf6', '#2f4630', '#8fa583', '#4c6b4b', '#e7efdc', '#44633f'],
        'biru' => ['#f8fbfd', '#1f3f5b', '#8fb0c6', '#2f5f80', '#dcebf3', '#285673'],
        'ungu' => ['#fcfaff', '#4a3470', '#a88fce', '#7f61ab', '#ece2f8', '#5f4490'],
        'coklat' => ['#fdf9f5', '#4b3428', '#b99c88', '#7b5a48', '#f0e0d3', '#6a4a3a'],
        'malam' => ['#1c1a24', '#f3e6cf', '#9c855c', '#27232f', '#d8bd86', '#d8bd86'],
    ];

    /** Warna latar yang dicadangkan. */
    public const BACKS = ['#f6e9e2', '#efe3cf', '#e4ead9', '#dbe7ee', '#e6def2', '#f7d9de', '#6d2c3a', '#23303d'];

    /** Ayat undangan siap, dalam lang/*.json. */
    public const VERSES = ['couple', 'parents', 'families', 'short'];

    public const PHOTOS = 10;

    /** Panjang setiap teks yang ditaip. */
    public const LONG = ['initials' => 9, 'label' => 24, 'kind' => 40, 'greeting' => 120, 'hosts1' => 120, 'hosts2' => 120, 'invite' => 300, 'full1' => 80, 'full2' => 80];

    private const COLOURS = ['cover', 'back_colour', 'paper', 'ink', 'button', 'door', 'seal_colour'];

    private const SWITCHES = ['art', 'fall', 'whole', 'pulse', 'hijri', 'formal', 'gallery', 'gallery_grid', 'counts'];

    private const DARK = '#33211b';

    private const LIGHT = '#ffffff';

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(CardCatalog $catalog): array
    {
        $among = fn (array $values) => ['nullable', 'string', Rule::in($values)];

        return [
            'look' => ['sometimes', 'array:'.implode(',', array_keys(self::DEFAULTS))],
            'look.font' => $among(array_keys(self::FONTS)),
            'look.text' => $among(array_keys(self::TEXTS)),
            'look.size' => $among(array_keys(self::SIZES)),
            'look.place' => $among(array_keys(self::PLACES)),
            'look.back' => $among(['colour', 'photo']),
            'look.back_y' => ['integer', 'between:0,100'],
            'look.back_zoom' => ['numeric', 'between:1,2.5'],
            'look.back_fade' => ['integer', 'between:0,85'],
            'look.rule' => $among(['ornament', 'none']),
            'look.palette' => $among(array_keys(self::PALETTES)),
            'look.opening' => $among(self::OPENINGS),
            'look.motif' => $among([...$catalog->everything()->keys()->all(), 'none']),
            'look.seal' => $among(self::SEALS),
            // 'huruf' ialah singkatan nama pada rekaan yang asalnya memakai ikon.
            'look.mark' => $among([...array_keys(self::MARKS), 'huruf']),
            'look.hijri_shift' => ['integer', 'between:-1,1'],
            'look.reply_by' => ['nullable', 'date_format:Y-m-d', 'after:2020-01-01', 'before:+10 years'],
            ...array_fill_keys(array_map(fn (string $name) => "look.$name", self::COLOURS), ['nullable', 'string', function (string $field, mixed $value, Closure $fail) {
                if (! is_string($value) || ! preg_match('/^#[0-9a-f]{6}$/Di', $value)) {
                    $fail(__('studio.error.colour'));
                }
            }]),
            ...array_fill_keys(array_map(fn (string $name) => "look.$name", self::SWITCHES), ['boolean:strict']),
            ...collect(self::LONG)->mapWithKeys(fn (int $most, string $name) => ["look.$name" => ['nullable', 'string', "max:$most"]])->all(),
        ];
    }

    /**
     * Letakkan perubahan di atas pilihan semasa, dan simpan hanya yang berbeza daripada rekaan asal.
     *
     * @param  array<string, mixed>|null  $now
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>|null
     */
    public static function merge(?array $now, array $changes): ?array
    {
        foreach (array_intersect_key($changes, self::LONG) as $name => $text) {
            $text = trim((string) $text);
            // Label yang dikosongkan bermaksud butang tanpa tulisan, bukan tulisan asal.
            $changes[$name] = $text === '' && ! ($name === 'label' && $changes[$name] !== null) ? null : $text;
        }

        return array_filter(array_intersect_key([...$now ?? [], ...$changes], self::DEFAULTS), fn (mixed $value, string $name) => $value != self::DEFAULTS[$name] || ($name === 'label' && $value === ''), ARRAY_FILTER_USE_BOTH) ?: null;
    }

    /**
     * Semua pilihan satu majlis, termasuk yang masih asal.
     *
     * @return array<string, mixed>
     */
    public static function all(Event $event): array
    {
        return [...self::DEFAULTS, ...array_intersect_key($event->look ?? [], self::DEFAULTS)];
    }

    /**
     * Segala yang diperlukan untuk melukis kad: warna akhir, gaya, dan bahagian yang berubah daripada rekaan asal.
     *
     * @param  array<string, mixed>  $design
     * @return array<string, mixed>
     */
    public static function draw(Event $event, array $design, CardCatalog $catalog): array
    {
        $look = self::all($event);
        $files = $event->look_files ?? [];
        // Gambar boleh dibuang selepas ia dipilih, dan ketika itu latar kembali kepada lukisan asal.
        $back = $look['back'] === 'photo' && empty($files['back']) ? null : $look['back'];
        $colours = self::colours($look, $design, $back, $files['back_tone'] ?? null);
        $was = $design['colours'];
        $font = $look['font'] ?? $design['face'];
        $named = $look['font'] || $look['size'] || ($look['text'] && $font === 'jakarta');
        $under = self::under($look, $colours, $back, $files['back_tone'] ?? null);
        $vars = [];

        foreach ($colours as $name => $value) {
            if ($value !== ($was[$name] ?? null)) {
                $vars["--k-$name"] = $value;
            }
        }

        if ($look['palette'] || $look['ink'] || $look['paper']) {
            $vars['--a-tajuk'] = $colours['ink'];
        }

        // Warna pada kawalan Studio, tanpa huruf supaya huruf dashboard tidak turut berubah.
        $palette = $vars;

        if ($look['font']) {
            $vars['--font-serif'] = self::heading($font);
        }

        if ($look['text']) {
            $vars['--font-sans'] = self::family(self::TEXTS[$look['text']], 'system-ui, sans-serif');
        }

        if ($named) {
            $vars += self::named($font, (bool) $design['art'], self::SIZES[$look['size']] ?? 1);
        }

        if ($look['place'] && $design['art']) {
            [$vars['--k-top'], $vars['--k-bottom']] = array_map(fn (int $space) => "$space%", self::PLACES[$look['place']]);
        }

        if ($back) {
            $vars['--l-warna'] = $back === 'colour' ? $look['back_colour'] ?? $colours['paper'] : $colours['paper'];
            $vars += ['--l-y' => "{$look['back_y']}%", '--l-besar' => $look['back_zoom'], '--l-tirai' => self::veil($colours['cover']), '--l-pudar' => $back === 'photo' ? $look['back_fade'] / 100 : 0];
        }

        // Latar tuan rumah sendiri mengambil tempat adegan 3D, bersama bukaan dan butangnya.
        $scene = $back ? null : $design['scene'] ?? null;
        $original = $scene ? $design : self::plain($design);

        $seal = $look['seal'] ?? $original['seal'];
        $sealed = self::sealed($seal, $look['seal_colour'] ?? $design['seal_colour'], $colours);
        $vars = [...$vars, ...$sealed];
        $palette = [...$palette, ...$sealed];

        $motif = match ($look['motif']) {
            null => null,
            'none' => 'linear-gradient(transparent, transparent)',
            default => $catalog->owned($look['motif'])['motif'] ?? null,
        };

        return [
            'look' => $look,
            'scene' => (bool) $scene,
            'touched' => (bool) $event->look,
            'style' => self::css($vars),
            'palette' => self::css($palette),
            // Pemilih warna pelayar hanya menerima enam digit.
            'colours' => array_map(fn (string $colour) => self::hex(self::rgb($colour)), $colours),
            'font' => $named ? 'sendiri' : $design['font'],
            'opening' => $look['opening'] ?? $original['opening'],
            'motif' => $motif,
            'back' => $back,
            'photo' => $back === 'photo' ? self::url($event, 'back') : null,
            'seal' => $seal === 'gambar' && empty($files['seal']) ? $original['seal'] : $seal,
            'mark' => $look['mark'] === 'huruf' ? null : $look['mark'] ?? $design['mark'],
            'seal_photo' => empty($files['seal']) ? null : self::url($event, 'seal'),
            'gallery' => $look['gallery'] ? self::gallery($event) : [],
            // Nama pada rekaan asal sudah disemak semasa ia dilukis.
            'clear' => ! $under || self::contrast($colours['cover'], $under) >= 3,
            'legible' => self::contrast($colours['ink'], $colours['paper']) >= 4,
            'fix' => $under ? self::fix($look, $colours, $back, $files['back_tone'] ?? null) : null,
        ];
    }

    /**
     * Bukaan dan butang biasa bagi kad yang dipaparkan tanpa adegan 3D.
     *
     * @template T of array<string, mixed>
     *
     * @param  T  $design
     * @return T
     */
    public static function plain(array $design): array
    {
        foreach (self::PLAIN as $part => $plain) {
            $design[$part] = $design[$part] === self::SCENE ? $plain : $design[$part];
        }

        return $design;
    }

    /**
     * Pemboleh ubah bagi rekaan yang fon atau butangnya berbeza daripada empat gaya dan bulatan asal.
     *
     * @param  array<string, mixed>  $design
     * @return list<string>
     */
    public static function extras(array $design): array
    {
        $vars = [
            ...$design['font'] === 'sendiri' ? self::named($design['face'], (bool) $design['art']) : [],
            ...$design['seal'] !== 'bulat' || $design['seal_colour'] ? self::sealed($design['seal'], $design['seal_colour'], $design['colours']) : [],
        ];

        return array_map(fn (string $name, string|int|float $value) => "$name:$value", array_keys($vars), $vars);
    }

    /** Fon untuk tajuk dalam isi kad. Tulisan tangan sukar dibaca pada tajuk kecil, jadi ia berpasangan dengan Playfair. */
    public static function heading(string $font): string
    {
        return self::family(self::FONTS[$font][1] === 'hand' ? 'Playfair Display' : self::FONTS[$font][0]);
    }

    /** @return array<string, string|int|float> */
    private static function named(string $font, bool $art, float $times = 1): array
    {
        [$family, $group, $scale, $weight] = self::FONTS[$font];

        return ['--h-nama' => self::family($family), '--h-saiz' => round($scale * ($art || $group === 'hand' ? 1 : .85) * $times, 3), '--h-tebal' => $weight];
    }

    /**
     * Warna butang tengah. Tulisannya dipilih mengikut warna itu sendiri, supaya ia sentiasa boleh dibaca.
     *
     * @param  array<string, string>  $colours
     * @return array<string, string>
     */
    private static function sealed(string $seal, ?string $own, array $colours): array
    {
        $wax = $seal === 'lilin';

        return ['--e-isi' => $own ?? $colours[$wax ? 'button' : 'paper'], '--e-tulis' => $own ? self::on($own, $colours['ink']) : $colours[$wax ? 'on' : 'ink']];
    }

    /**
     * Gambar galeri mengikut susunan, dengan id untuk menyusun dan membuangnya.
     *
     * @return list<array{id: string, url: string}>
     */
    public static function gallery(Event $event): array
    {
        return array_map(fn (string $path) => ['id' => self::id($path), 'url' => route('kad.fail', [$event->slug, self::id($path)])], $event->look_files['gallery'] ?? []);
    }

    /**
     * Fail di sebalik alamat awam satu gambar, atau null jika ia bukan milik kad ini.
     */
    public static function path(Event $event, string $name): ?string
    {
        $files = $event->look_files ?? [];

        return match ($name) {
            'latar' => $files['back'] ?? null,
            'butang' => $files['seal'] ?? null,
            default => collect($files['gallery'] ?? [])->first(fn (string $path) => self::id($path) === $name),
        };
    }

    public static function url(Event $event, string $which): string
    {
        return route('kad.fail', [$event->slug, ['back' => 'latar', 'seal' => 'butang'][$which]]).'?v='.substr(md5($event->look_files[$which] ?? ''), 0, 8);
    }

    public static function id(string $path): string
    {
        return pathinfo($path, PATHINFO_FILENAME);
    }

    /**
     * @return list<string>
     */
    public static function files(Event $event): array
    {
        $files = $event->look_files ?? [];

        return array_values(array_filter([$files['back'] ?? null, $files['seal'] ?? null, ...$files['gallery'] ?? []]));
    }

    /**
     * Tarikh Hijrah mengikut Umm al-Qura, dengan pelarasan sehari oleh tuan rumah kerana anak bulan dilihat di Malaysia.
     */
    public static function hijri(?CarbonInterface $at, int $shift = 0): ?string
    {
        if (! $at || ! class_exists(IntlCalendar::class)) {
            return null;
        }

        $day = $at->toImmutable()->setTime(12, 0)->addDays($shift);
        $calendar = IntlCalendar::createInstance($day->tzName, 'en@calendar=islamic-umalqura');
        $calendar->setTime($day->getTimestampMs());

        return __('jemput.hijri', [
            'day' => $calendar->get(IntlCalendar::FIELD_DAY_OF_MONTH), 'year' => $calendar->get(IntlCalendar::FIELD_YEAR),
            'month' => __('jemput.hijri.'.($calendar->get(IntlCalendar::FIELD_MONTH) + 1)),
        ]);
    }

    /**
     * Warna purata di belakang nama, supaya nama itu sendiri boleh menjadi terang atau gelap.
     */
    public static function tone(UploadedFile $file): ?string
    {
        [$width, $height] = @getimagesize($file->getRealPath()) ?: [0, 0];

        // Gambar yang terlalu besar tidak dibuka, kerana ia boleh menghabiskan memori. Pelayar sudah mengecilkannya terlebih dahulu.
        if (! $width || $width * $height > 9_000_000 || ! $image = @imagecreatefromstring($file->getContent())) {
            return null;
        }

        $dot = imagecreatetruecolor(8, 8);
        imagefill($dot, 0, 0, imagecolorallocate($dot, 255, 255, 255));
        imagecopyresampled($dot, $image, 0, 0, 0, (int) ($height * .25), 8, 8, $width, max(1, (int) ($height * .45)));
        $sum = [0, 0, 0];

        for ($i = 0; $i < 64; $i++) {
            $pixel = imagecolorat($dot, $i % 8, intdiv($i, 8));
            $sum = [$sum[0] + ($pixel >> 16 & 255), $sum[1] + ($pixel >> 8 & 255), $sum[2] + ($pixel & 255)];
        }

        return self::hex(array_map(fn (int $each) => $each / 64, $sum));
    }

    /**
     * Garis luar butang yang dilukis dengan formula: lilin yang cair dan bunga sepuluh kelopak.
     */
    public static function outline(string $seal): string
    {
        return ['lilin' => self::curve(fn (float $t) => 44 + 2.4 * sin(3 * $t + 1) + 1.6 * sin(5 * $t) + sin(8 * $t + 2)),
            'bunga' => self::curve(fn (float $t) => 41 + 6 * abs(cos(5 * $t))),
            'hati' => 'M50 90C20 70 5 52 5 33 5 18 16 9 28 9c10 0 18 6 22 14 4-8 12-14 22-14 12 0 23 9 23 24 0 19-15 37-45 57z'][$seal];
    }

    /**
     * @param  array<string, mixed>  $look
     * @param  array<string, mixed>  $design
     * @return array<string, string>
     */
    private static function colours(array $look, array $design, ?string $back, ?string $tone): array
    {
        $colours = $design['colours'];

        if ($look['palette']) {
            $colours = [...$colours, ...array_combine(['paper', 'ink', 'line', 'door', 'foil', 'button'], self::PALETTES[$look['palette']])];
            $colours['on'] = self::on($colours['button']);
        }

        foreach (['paper', 'ink', 'button', 'door'] as $name) {
            $colours[$name] = $look[$name] ?? $colours[$name];
        }

        if ($look['button']) {
            $colours['on'] = self::on($look['button']);
        }

        // Nama di atas lukisan asal kekal dengan warnanya sendiri. Di atas kertas atau latar baharu, ia mengikut warna tulisan.
        if ($look['ink'] || ! $design['art'] || $back) {
            $colours['cover'] = $colours['ink'];
        }

        if ($back === 'colour') {
            $behind = $look['back_colour'] ?? $colours['paper'];
            $colours['cover'] = self::contrast($colours['ink'], $behind) >= 3 ? $colours['ink'] : self::on($behind);
        } elseif ($back === 'photo') {
            $bright = self::light($tone ?? '#808080') > .32;
            $colours['cover'] = $bright ? (self::light($colours['ink']) > .4 ? self::DARK : $colours['ink']) : self::LIGHT;
        }

        $colours['cover'] = $look['cover'] ?? $colours['cover'];

        return $colours;
    }

    /**
     * Warna di belakang nama, atau null jika nama itu masih pada lukisan asal dengan warna asalnya.
     */
    private static function under(array $look, array $colours, ?string $back, ?string $tone): ?string
    {
        return match (true) {
            $back === 'colour' => $look['back_colour'] ?? $colours['paper'],
            $back === 'photo' => self::mix($tone ?? '#808080', self::veil($colours['cover']), $look['back_fade'] / 100),
            $look['cover'] || $look['ink'] => $colours['paper'],
            default => null,
        };
    }

    /**
     * Perubahan paling kecil yang menjadikan nama mudah dibaca.
     *
     * @return array<string, mixed>
     */
    private static function fix(array $look, array $colours, ?string $back, ?string $tone): array
    {
        if ($back !== 'photo') {
            $behind = $back === 'colour' ? $look['back_colour'] ?? $colours['paper'] : $colours['paper'];

            return ['cover' => $look['cover'] === null || self::contrast($colours['ink'], $behind) < 4 ? self::on($behind) : null];
        }

        $cover = self::light($tone ?? '#808080') > .32 ? self::DARK : self::LIGHT;

        for ($fade = $look['back_fade']; $fade < 85 && self::contrast($cover, self::mix($tone ?? '#808080', self::veil($cover), $fade / 100)) < 4.5;) {
            $fade += 5;
        }

        return ['cover' => $cover, 'back_fade' => min(85, $fade)];
    }

    /** Tirai di antara gambar dan nama: gelap di belakang nama yang cerah, dan sebaliknya. */
    private static function veil(string $cover): string
    {
        return self::light($cover) > .4 ? '#1b110d' : '#fffaf6';
    }

    /** Warna tulisan yang jelas di atas satu warna, mendahulukan warna pilihan jika ia cukup jelas. */
    private static function on(string $behind, ?string $wanted = null): string
    {
        if ($wanted && self::contrast($wanted, $behind) >= 4.5) {
            return $wanted;
        }

        return self::contrast(self::LIGHT, $behind) >= self::contrast(self::DARK, $behind) ? self::LIGHT : self::DARK;
    }

    private static function family(string $name, string $rest = "'Songti SC', serif"): string
    {
        return "'$name', 'Noto Serif SC', $rest";
    }

    /** @param  array<string, string|int|float>  $vars  Setiap nilai datang daripada pemalar atau sudah disahkan */
    private static function css(array $vars): string
    {
        return implode(';', array_map(fn (string $name, string|int|float $value) => "$name:$value", array_keys($vars), $vars));
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        $hex = strlen($hex) < 6 ? preg_replace('/(.)/', '$1$1', substr($hex, 0, 3)) : $hex;

        return array_map(hexdec(...), str_split(substr($hex, 0, 6), 2));
    }

    /** @param  array<int, int|float>  $rgb */
    private static function hex(array $rgb): string
    {
        return vsprintf('#%02x%02x%02x', array_map(fn (int|float $each) => (int) round($each), $rgb));
    }

    private static function mix(string $from, string $to, float $much): string
    {
        return self::hex(array_map(fn (int $a, int $b) => $a * (1 - $much) + $b * $much, self::rgb($from), self::rgb($to)));
    }

    /** Kecerahan relatif WCAG, 0 hingga 1. */
    private static function light(string $hex): float
    {
        [$red, $green, $blue] = array_map(fn (int $each) => ($each /= 255) <= .03928 ? $each / 12.92 : (($each + .055) / 1.055) ** 2.4, self::rgb($hex));

        return .2126 * $red + .7152 * $green + .0722 * $blue;
    }

    private static function contrast(string $one, string $two): float
    {
        $lights = [self::light($one) + .05, self::light($two) + .05];

        return max($lights) / min($lights);
    }

    private static function curve(Closure $radius): string
    {
        $path = '';

        for ($i = 0; $i < 120; $i++) {
            $angle = $i * M_PI / 60;
            $path .= sprintf('%s%.1F %.1F', $i ? 'L' : 'M', 50 + $radius($angle) * cos($angle), 50 + $radius($angle) * sin($angle));
        }

        return "{$path}z";
    }
}
