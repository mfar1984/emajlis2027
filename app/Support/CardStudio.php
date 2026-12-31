<?php

namespace App\Support;

use App\Models\Event;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Menulis kad dan tema dari panel admin ke folder kedua CardCatalog.
 */
class CardStudio
{
    private const COVER = [800, 1480];

    private const THUMB = [480, 888];

    public function __construct(private readonly CardCatalog $catalog, private readonly string $folder) {}

    /**
     * Nilai satu kad untuk borang.
     *
     * @return array<string, mixed>
     */
    public function values(string $slug): array
    {
        $values = $this->form($this->catalog->raw($slug));

        return isset($this->catalog->everything()[$slug]['scene']) ? $values : CardLook::plain($values);
    }

    /**
     * @param  array<string, mixed>  $data  Isi kad.json
     * @return array<string, mixed>
     */
    private function form(array $data): array
    {
        return [
            'code' => $data['kod'],
            'names' => $data['nama'],
            'stories' => $data['cerita'],
            'price' => $data['harga'],
            'theme' => $data['tema'],
            'events' => $data['majlis'],
            'font' => CardLook::ORIGINAL[$data['huruf']] ?? $data['huruf'],
            'opening' => $data['bukaan'],
            'motif' => $data['corak'] ?? null,
            'seal' => $data['segel']['bentuk'] ?? 'bulat',
            'mark' => $data['segel']['ikon'] ?? null,
            'seal_colour' => $data['segel']['warna'] ?? null,
            'top' => $data['ruang_tulisan']['atas'] ?? 30,
            'bottom' => $data['ruang_tulisan']['bawah'] ?? 30,
            'colours' => collect(CardCatalog::COLOURS)->map(fn (string $css, string $name) => $this->hex($data['warna'][$name] ?? $data['warna']['tulisan']))->all(),
            'active' => $data['aktif'] ?? true,
        ];
    }

    /**
     * Kad baharu bermula dengan corak dan bentuk bingkai daripada kad $from.
     *
     * @param  array<string, mixed>  $values
     */
    public function create(array $values, string $from, ?UploadedFile $cover): string
    {
        $base = Str::slug($values['names']['en']) ?: 'card';
        $slug = $base;

        // 'create', 'themes' dan 'preview' ialah alamat dalam panel admin.
        for ($n = 2; in_array($slug, ['create', 'themes', 'preview'], true) || $this->catalog->file($slug, 'kad.json') || $this->catalog->isRetired($slug) || is_dir("{$this->folder}/$slug"); $n++) {
            $slug = "$base-$n";
        }

        // Nama contoh ditulis untuk majlis kad asal, jadi ia tidak dibawa sekali.
        $data = array_diff_key($this->data($values), ['contoh' => null]);
        $data['bentuk_gambar'] = $this->catalog->raw($from)['bentuk_gambar'] ?? '.5rem';

        if ($cover) {
            $this->cover($slug, $cover);
        }

        if ($motif = $this->catalog->file($from, 'corak.svg')) {
            File::ensureDirectoryExists("{$this->folder}/$slug");
            File::copy($motif, "{$this->folder}/$slug/corak.svg");
        }

        $this->write("$slug/kad.json", $data);

        return $slug;
    }

    /**
     * Hanya medan yang berbeza daripada fail asal disimpan, supaya pembetulan dalam git masih sampai.
     *
     * @param  array<string, mixed>  $values
     */
    public function update(string $slug, array $values, ?UploadedFile $cover): void
    {
        $data = $this->data($values);

        if ($cover || Arr::only($data, CardCatalog::LOOK) != Arr::only($this->data($this->values($slug)), CardCatalog::LOOK)) {
            $this->keep($slug);
        }

        if ($cover) {
            $this->cover($slug, $cover);
        }

        $shipped = $this->catalog->shipped($slug);

        if ($shipped !== null) {
            $original = $this->data($this->form($shipped));
            $data = array_filter($data, fn (mixed $value, string $field) => $value !== $original[$field], ARRAY_FILTER_USE_BOTH);
        } else {
            $data = array_replace($this->catalog->raw($slug), $data);
        }

        $this->write("$slug/kad.json", (object) $data);
    }

    /**
     * Kad pelanggan yang sudah aktif tidak bertukar rupa: ia terus memakai salinan rupa sebelum perubahan ini.
     */
    private function keep(string $slug): void
    {
        $events = Event::query()->where('card', $slug)->where('active', true)->whereNull('card_version');

        if ($events->exists()) {
            $events->toBase()->update(['card_version' => $this->catalog->keep($slug)]);
        }
    }

    /**
     * Kad daripada nilai borang yang belum disimpan. Gambar yang baru dipilih masih berada dalam pelayar staf, jadi hanya alamatnya diterima.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function draft(array $values, string $slug, bool $new, ?string $cover): array
    {
        $raw = $this->catalog->raw($slug);
        $look = Arr::only($this->data([...$this->form($raw), ...$values]), CardCatalog::LOOK);
        $card = $this->catalog->draft($slug, [...$raw, ...$look], ! $new);

        return $cover ? [...$card, 'art' => $cover, 'thumb' => $cover, 'motion' => null, 'scene' => null] : $card;
    }

    /**
     * Kad yang datang bersama kod tidak boleh dipadam, hanya dijadikan draf.
     */
    public function delete(string $slug): void
    {
        abort_if($this->catalog->shipped($slug) !== null || ! $this->catalog->everything()->has($slug), 404);

        File::deleteDirectory("{$this->folder}/$slug");
        $this->catalog->refresh();
    }

    /**
     * @param  array<string, string>  $names
     */
    public function saveTheme(?string $key, array $names): string
    {
        $all = $this->catalog->themeNames();

        if ($key === null) {
            $base = Str::slug($names['en']) ?: 'theme';
            $key = $base;

            for ($n = 2; isset($all[$key]); $n++) {
                $key = "$base-$n";
            }
        }

        $this->write('tema.json', [...$this->ownThemes(), $key => $names]);

        return $key;
    }

    /**
     * Tema yang dicipta dalam panel admin sahaja, bukan yang datang bersama kod.
     */
    public function ownsTheme(string $key): bool
    {
        return isset($this->ownThemes()[$key]) && ! isset($this->catalog->shippedThemes()[$key]);
    }

    public function deleteTheme(string $key): void
    {
        $this->write('tema.json', (object) array_diff_key($this->ownThemes(), [$key => null]));
    }

    /**
     * Kod seterusnya bagi satu tema: awalan yang paling banyak dipakai, dan nombor selepas yang terakhir.
     */
    public function nextCode(string $theme): string
    {
        $codes = $this->catalog->everything()->pluck('code');
        $prefix = $this->catalog->everything()->where('theme', $theme)->countBy(fn (array $card) => preg_replace('/\d+$/', '', $card['code']))->sortDesc()->keys()->first()
            ?? Str::upper(Str::substr(Str::slug($theme, ''), 0, 2));
        $last = $codes->filter(fn (string $code) => preg_match('/^'.preg_quote($prefix, '/').'\d+$/', $code))->map(fn (string $code) => (int) substr($code, strlen($prefix)))->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function ownThemes(): array
    {
        return File::exists("{$this->folder}/tema.json") ? File::json("{$this->folder}/tema.json") : [];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function data(array $values): array
    {
        return [
            'kod' => $values['code'],
            'nama' => $values['names'],
            'cerita' => $values['stories'],
            'tema' => $values['theme'],
            'harga' => $values['price'],
            'majlis' => $values['events'],
            'huruf' => array_search($values['font'], CardLook::ORIGINAL, true) ?: $values['font'],
            'bukaan' => $values['opening'],
            'corak' => $values['motif'],
            'segel' => ['bentuk' => $values['seal'], 'ikon' => $values['mark'], 'warna' => $values['seal_colour']],
            'ruang_tulisan' => ['atas' => $values['top'], 'bawah' => $values['bottom']],
            'warna' => $values['colours'],
            'aktif' => $values['active'],
        ];
    }

    /** Pemilih warna pelayar hanya menerima bentuk enam digit. */
    private function hex(string $colour): string
    {
        $digits = ltrim($colour, '#');

        return Str::lower('#'.(strlen($digits) < 6 ? preg_replace('/(.)/', '$1$1', substr($digits, 0, 3)) : substr($digits, 0, 6)));
    }

    /**
     * Gambar dilukis semula sebagai WebP pada saiz yang tepat. Fail asal yang dimuat naik tidak pernah disimpan.
     */
    private function cover(string $slug, UploadedFile $file): void
    {
        $source = @imagecreatefromstring($file->getContent()) ?: throw new RuntimeException('Gambar tidak boleh dibaca.');
        File::ensureDirectoryExists("{$this->folder}/$slug");

        foreach (['depan.webp' => self::COVER, 'kecil.webp' => self::THUMB] as $name => $size) {
            imagewebp($this->fit($source, ...$size), "{$this->folder}/$slug/$name", 84);
        }
    }

    /**
     * Penuhkan ukuran yang diberi dan potong lebihannya sama rata, seperti object-fit: cover.
     */
    private function fit(GdImage $source, int $width, int $height): GdImage
    {
        $scale = max($width / imagesx($source), $height / imagesy($source));
        $cropWidth = (int) round($width / $scale);
        $cropHeight = (int) round($height / $scale);
        $target = imagecreatetruecolor($width, $height);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, intdiv(imagesx($source) - $cropWidth, 2), intdiv(imagesy($source) - $cropHeight, 2), $width, $height, $cropWidth, $cropHeight);

        return $target;
    }

    private function write(string $file, array|object $data): void
    {
        File::ensureDirectoryExists(dirname("{$this->folder}/$file"));
        File::replace("{$this->folder}/$file", json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 0644);
        $this->catalog->refresh();
    }
}
