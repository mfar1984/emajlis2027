<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Media;
use GdImage;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use ZipStream\CompressionMethod;
use ZipStream\ZipStream;

/**
 * Gambar dan nota suara tetamu: disimpan, dipaparkan dan dimuat turun. Fail peribadi, jadi ia tidak pernah berada dalam public/.
 */
class Album
{
    /** Tona yang boleh dipakai pada gambar. 'plain' bermaksud tanpa tona. */
    public const TONES = ['warm', 'classic', 'mono', 'plain'];

    /** Siapa yang melihat album: tuan rumah sahaja, tetamu serta-merta, atau tetamu mulai masa tertentu. */
    public const VIEWS = ['private', 'live', 'later'];

    /** Sisi paling panjang yang diterima. Telefon mengecilkan gambar kepada 2560 sebelum menghantarnya. */
    public const EDGE = 3000;

    private const SOUNDS = ['audio/webm' => 'webm', 'video/webm' => 'webm', 'audio/mp4' => 'm4a', 'video/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/ogg' => 'ogg', 'application/ogg' => 'ogg'];

    private const MIMES = ['webm' => 'audio/webm', 'm4a' => 'audio/mp4', 'ogg' => 'audio/ogg'];

    /**
     * R2 dipakai sebaik sahaja sambungannya lulus ujian dalam panel admin. Sebelum itu, fail disimpan di pelayan sendiri.
     */
    public static function disk(): string
    {
        return app(Settings::class)->status('r2')['state'] === 'connected' ? 'r2' : 'local';
    }

    /**
     * Tona yang boleh dipakai dalam satu acara. Yang pertama dipilih untuk tetamu, jadi gambar bermula tanpa tona.
     *
     * @return list<string>
     */
    public static function tones(Event $event): array
    {
        return $event->film_tone === 'choose' ? ['plain', ...config('site.tones')] : [$event->film_tone];
    }

    /**
     * Baki filem satu telefon.
     */
    public static function left(Event $event, string $device, string $kind = 'photo'): int
    {
        $used = $event->media()->where('device', self::device($device))->where('kind', $kind)->count();

        return max(0, ($kind === 'photo' ? $event->shots : config('site.camera.voices')) - $used);
    }

    /**
     * Simpan satu gambar atau nota suara. False bermaksud filem telefon ini, atau album ini, sudah penuh.
     *
     * @param  array{kind: string, guest: ?string, wish?: ?string, device: string, key: string, tone: ?string, seconds: ?int, table: ?string}  $about
     * @param  ?UploadedFile  $original  gambar yang sama sebelum kesan "Cantik" dipakai dalam telefon
     * @param  ?UploadedFile  $stamp  cap nama, tarikh dan masa sebagai PNG lut sinar
     */
    public static function add(Event $event, UploadedFile $file, array $about, ?UploadedFile $original = null, ?UploadedFile $stamp = null): bool
    {
        $sent = fn () => $event->media()->where('upload_key', $about['key'])->exists() || Cache::has(Media::deletedKey($event->id, $about['key']));

        if ($sent()) {
            return true;
        }

        if (self::full($event, $about)) {
            return false;
        }

        $disk = self::disk();
        $name = "majlis/$event->id/".Str::lower((string) Str::ulid());
        $files = $about['kind'] === 'photo' ? self::develop($file, $about['tone'] ?? 'plain', $name, $original, $stamp) : self::sound($file, $name);
        $paths = array_values(array_filter([$files['path'][0], $files['thumb'][0] ?? null, $files['original'][0] ?? null]));
        StrayFiles::note($disk, $paths);

        try {
            foreach (array_filter([$files['path'], $files['thumb'] ?? null, $files['original'] ?? null]) as [$path, $bytes]) {
                if (! Storage::disk($disk)->put($path, $bytes)) {
                    throw new RuntimeException("Gagal menyimpan $path");
                }
            }

            $kept = DB::transaction(function () use ($event, $about, $disk, $files, $paths) {
                // Dua gambar dari telefon yang sama boleh tiba serentak, jadi baki dikira semula di bawah kunci.
                $now = Event::query()->lockForUpdate()->find($event->id);

                if (self::full($now, $about)) {
                    return false;
                }

                StrayFiles::forget($paths);
                $event->media()->create([
                    'kind' => $about['kind'], 'disk' => $disk, 'mime' => $files['mime'], 'guest' => $about['guest'], 'wish' => $about['wish'] ?? null, 'table_label' => $about['table'],
                    'path' => $files['path'][0], 'thumb' => $files['thumb'][0] ?? null, 'untoned' => $files['original'][0] ?? null,
                    'size' => array_sum(array_map(fn (?array $each) => strlen($each[1] ?? ''), [$files['path'], $files['thumb'] ?? null, $files['original'] ?? null])),
                    'tone' => $about['tone'], 'seconds' => $about['seconds'], 'device' => self::device($about['device']), 'upload_key' => $about['key'],
                    'hidden_at' => $now->album_review ? now() : null,
                ]);

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            $kept = false;
        } catch (Throwable $error) {
            StrayFiles::remove($disk, $paths);

            throw $error;
        }

        if (! $kept) {
            StrayFiles::remove($disk, $paths);
        }

        return $kept || $sent();
    }

    /**
     * Fail gambar yang sah, supaya fail lain yang dinamakan .jpg tidak masuk.
     */
    public static function readable(UploadedFile $file, string $kind): bool
    {
        if ($kind === 'voice') {
            return isset(self::SOUNDS[$file->getMimeType()]);
        }

        [$width, $height, $type] = @getimagesize($file->getRealPath()) ?: [0, 0, 0];

        return $type === IMAGETYPE_JPEG && min($width, $height) >= 100 && max($width, $height) <= self::EDGE;
    }

    /**
     * Tetamu boleh hilang hak melihat pada bila-bila masa, jadi pelayar mereka mesti bertanya semula dan pautan R2 mereka pendek.
     *
     * @param  'path'|'thumb'|'untoned'  $which
     * @param  bool  $inline  hantar failnya terus walaupun ia dalam R2, kerana gambar dari domain lain tidak boleh dilukis dalam frame
     */
    public static function response(Media $media, string $which = 'path', bool $download = false, bool $guest = false, bool $inline = false): Response
    {
        $path = $media->$which ?? $media->path;
        $disk = Storage::disk($media->disk);
        $name = self::name($media, $which === 'untoned');

        if ($media->disk !== 'local' && $inline) {
            return $disk->response($path, $name, ['Cache-Control' => 'private, no-cache', 'X-Content-Type-Options' => 'nosniff', 'Content-Type' => $media->mime]);
        }

        if ($media->disk !== 'local') {
            $options = $download ? ['ResponseContentDisposition' => "attachment; filename=\"$name\""] : [];

            return redirect()->away($disk->temporaryUrl($path, now()->addMinutes($guest ? 2 : 60), $options))->header('Cache-Control', $guest ? 'private, no-store' : 'private, max-age=3000');
        }

        abort_unless($disk->exists($path), 404);
        $headers = ['Cache-Control' => $guest ? 'private, no-cache' : 'private, max-age=3000', 'X-Content-Type-Options' => 'nosniff', 'Content-Type' => $media->mime];

        // Pelayar iPhone hanya memainkan suara jika pelayan menyokong permintaan sebahagian fail.
        $response = $download ? $disk->download($path, $name, $headers) : response()->file($disk->path($path), $headers);

        if (! $download) {
            $response->isNotModified(request());
        }

        return $response;
    }

    /**
     * Pusing satu gambar 90° ikut arah jam: gambar, gambar kecil dan salinan asal bersama-sama. Fail baharu mendapat nama baharu,
     * supaya pelayar dan skrin dewan tidak memaparkan yang lama.
     */
    public static function turn(Media $media): void
    {
        $name = "majlis/$media->event_id/".Str::lower((string) Str::ulid()).'-p';
        $old = array_filter(['path' => $media->path, 'thumb' => $media->thumb, 'untoned' => $media->untoned]);
        $new = array_intersect_key(['path' => "$name.jpg", 'thumb' => "$name-kecil.jpg", 'untoned' => "$name-asal.jpg"], $old);
        StrayFiles::note($media->disk, $new);

        try {
            foreach ($old as $which => $path) {
                $bytes = Storage::disk($media->disk)->get($path) ?? throw new RuntimeException("Gagal membaca $path");

                if (! Storage::disk($media->disk)->put($new[$which], JpegTurn::right($bytes))) {
                    throw new RuntimeException("Gagal menyimpan $new[$which]");
                }
            }

            $kept = DB::transaction(function () use ($media, $old, $new) {
                // Dua orang boleh menekan butang ini serentak. Hanya yang pertama dikira.
                if (! Media::query()->whereKey($media->id)->where('path', $old['path'])->update($new)) {
                    return false;
                }

                StrayFiles::forget($new);
                StrayFiles::note($media->disk, $old);

                return true;
            });
        } catch (Throwable $error) {
            StrayFiles::remove($media->disk, $new);

            throw $error;
        }

        StrayFiles::remove($media->disk, array_values($kept ? $old : $new));
        $media->refresh();
    }

    /** @return resource|null */
    public static function stream(Media $media, string $path)
    {
        return Storage::disk($media->disk)->readStream($path);
    }

    /**
     * Alirkan album sebagai ZIP terus kepada pelayar, tanpa membina fail besar di pelayan.
     *
     * @param  'all'|'original'|'starred'  $what
     */
    public static function zip(Event $event, string $what): Response
    {
        $rows = $event->media()->orderBy('id')
            ->when($what === 'original', fn ($media) => $media->where('kind', 'photo'))
            ->when($what === 'starred', fn ($media) => $media->whereNotNull('starred_at'));
        $wishes = $what === 'all' ? self::wishes($event)->reorder()->oldest('at')->get() : collect();
        $folders = ['photo' => __('album.zip.photos'), 'video' => __('album.zip.videos'), 'voice' => __('album.zip.voices')];

        return response()->stream(function () use ($rows, $what, $wishes, $folders) {
            set_time_limit(0);
            $zip = new ZipStream(sendHttpHeaders: false, defaultCompressionMethod: CompressionMethod::STORE);

            $missing = [];

            foreach ($rows->lazyById(200) as $media) {
                // Satu fail yang gagal dibaca tidak merosakkan seluruh ZIP, tetapi ia disenaraikan supaya tuan rumah tahu.
                $stream = rescue(fn () => Storage::disk($media->disk)->readStream($what === 'original' ? $media->untoned ?? $media->path : $media->path));

                if ($stream) {
                    $zip->addFileFromStream($folders[$media->kind].'/'.self::name($media, $what === 'original'), $stream, lastModificationDateTime: $media->created_at->setTimezone(config('admin.timezone')));
                    fclose($stream);
                } else {
                    $missing[] = self::name($media, $what === 'original');
                }
            }

            if ($wishes->isNotEmpty()) {
                $zip->addFile(__('album.zip.wishes').'.txt', "\u{FEFF}".$wishes->map(fn ($rsvp) => trim("$rsvp->name\r\n$rsvp->wish"))->implode("\r\n\r\n"));
            }

            if ($missing) {
                $zip->addFile(__('album.zip.missing').'.txt', "\u{FEFF}".__('album.zip.missing.about')."\r\n\r\n".implode("\r\n", $missing));
            }

            $zip->finish();
        }, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.(Str::slug($event->name) ?: 'album').($what === 'all' ? '' : "-$what").'.zip"',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Nama fail dibina daripada meja dan tetamu, contohnya "0042-m4-faiz.jpg".
     */
    private static function name(Media $media, bool $original): string
    {
        $extension = $media->kind === 'photo' && $original ? 'jpg' : pathinfo($media->path, PATHINFO_EXTENSION);

        return implode('-', array_filter([sprintf('%04d', $media->id), Str::slug((string) $media->table_label), Str::limit(Str::slug((string) $media->guest), 40, ''), $original ? 'asal' : null])).".$extension";
    }

    /**
     * Ucapan bertulis, yang terbaharu dahulu: dari RSVP pada kad, atau dari kamera bagi acara tanpa kad.
     * Ucapan yang sama daripada tetamu yang sama disenaraikan sekali sahaja.
     */
    public static function wishes(Event $event): Builder
    {
        $wishes = $event->camera_only
            ? $event->media()->toBase()->whereNotNull('wish')->selectRaw('guest as name, wish, max(created_at) as at, max(id) as id')->groupBy('device', 'guest', 'wish')
            : $event->rsvps()->toBase()->whereNotNull('wish')->select(['name', 'wish', 'answered_at as at', 'id']);

        return DB::query()->fromSub($wishes, 'ucapan')->latest('at')->latest('id');
    }

    public static function device(string $key): string
    {
        return hash('sha256', $key);
    }

    /**
     * @param  array<string, mixed>  $about
     */
    private static function full(Event $event, array $about): bool
    {
        return self::left($event, $about['device'], $about['kind']) < 1 || $event->media()->count() >= config('site.camera.most');
    }

    /**
     * Cuci satu gambar: salinan asal, versi bertona dan gambar kecil. Semuanya ditulis semula, jadi lokasi GPS dan data telefon tidak ikut disimpan.
     *
     * @return array{mime: string, path: array{string, string}, thumb: array{string, string}, original: array{string, string}|null}
     */
    private static function develop(UploadedFile $file, string $tone, string $name, ?UploadedFile $untouched = null, ?UploadedFile $stamp = null): array
    {
        $photo = self::upright($file);
        $mark = $stamp ? self::mark($stamp, $photo) : null;
        $original = match (true) {
            $untouched !== null => ["$name-asal.jpg", self::jpeg(self::upright($untouched), 90)],
            $tone !== 'plain' || $mark !== null => ["$name-asal.jpg", self::jpeg($photo, 90)],
            default => null,
        };
        self::tint($photo, $tone);

        if ($mark) {
            self::stamp($photo, $mark);
        }

        $scale = min(1, 640 / max(imagesx($photo), imagesy($photo)));

        return [
            'mime' => 'image/jpeg',
            'path' => ["$name.jpg", self::jpeg($photo, 88)],
            'thumb' => ["$name-kecil.jpg", self::jpeg(imagescale($photo, max(1, (int) round(imagesx($photo) * $scale)), max(1, (int) round(imagesy($photo) * $scale))), 78)],
            'original' => $original,
        ];
    }

    /**
     * Cap yang rosak atau terlalu besar diabaikan. Gambar tetamu tetap disimpan tanpanya.
     */
    private static function mark(UploadedFile $file, GdImage $photo): ?GdImage
    {
        if (! $file->isValid() || $file->getSize() > 1024 * 1024) {
            return null;
        }

        [$width, $height, $type] = @getimagesize($file->getRealPath()) ?: [0, 0, 0];
        $fits = $width > 0 && $width <= imagesx($photo) && $height <= imagesy($photo) && $width * $height <= imagesx($photo) * imagesy($photo) * .15;

        return $type === IMAGETYPE_PNG && $fits ? (@imagecreatefrompng($file->getRealPath()) ?: null) : null;
    }

    /**
     * Tengah tepi kanan pada gambar tegak, tengah tepi bawah pada gambar melintang. Tempat yang sama dikira dalam kamera/cap.js.
     */
    private static function stamp(GdImage $photo, GdImage $mark): void
    {
        [$width, $height, $w, $h] = [imagesx($photo), imagesy($photo), imagesx($mark), imagesy($mark)];
        imagealphablending($photo, true);
        [$x, $y] = $height >= $width ? [$width - $w, intdiv($height - $h, 2)] : [intdiv($width - $w, 2), $height - $h];
        imagecopy($photo, $mark, $x, $y, 0, 0, $w, $h);
    }

    private static function upright(UploadedFile $file): GdImage
    {
        $photo = imagecreatefromjpeg($file->getRealPath()) ?: throw new RuntimeException('Gambar tidak dapat dibaca');
        // Orientasi disimpan dalam EXIF yang akan hilang, jadi gambar dipusingkan dahulu.
        $turn = [3 => 180, 6 => -90, 8 => 90][function_exists('exif_read_data') ? (@exif_read_data($file->getRealPath())['Orientation'] ?? 1) : 1] ?? 0;

        return $turn ? imagerotate($photo, $turn, 0) : $photo;
    }

    /**
     * Tona filem. Rupa yang sama dianggarkan dengan CSS pada skrin kamera ([data-tone] dalam kamera.css).
     */
    private static function tint(GdImage $photo, string $tone): void
    {
        match ($tone) {
            'warm' => [imagefilter($photo, IMG_FILTER_CONTRAST, -6), imagefilter($photo, IMG_FILTER_COLORIZE, 16, 4, -14)],
            'classic' => [imagefilter($photo, IMG_FILTER_CONTRAST, 8), imagefilter($photo, IMG_FILTER_COLORIZE, 10, 16, -2)],
            'mono' => [imagefilter($photo, IMG_FILTER_GRAYSCALE), imagefilter($photo, IMG_FILTER_CONTRAST, -14)],
            default => null,
        };

        if ($tone === 'plain') {
            return;
        }

        // Bintik halus seperti filem: jubin kecil bertitik terang dan gelap yang hampir lut sinar.
        $grain = imagecreatetruecolor(192, 192);
        imagealphablending($grain, false);

        for ($y = 0; $y < 192; $y++) {
            for ($x = 0; $x < 192; $x++) {
                $light = mt_rand(0, 1) * 255;
                imagesetpixel($grain, $x, $y, (mt_rand(112, 126) << 24) | ($light << 16) | ($light << 8) | $light);
            }
        }

        imagealphablending($photo, true);
        imagesettile($photo, $grain);
        imagefilledrectangle($photo, 0, 0, imagesx($photo) - 1, imagesy($photo) - 1, IMG_COLOR_TILED);
    }

    private static function jpeg(GdImage $image, int $quality): string
    {
        ob_start();
        imageinterlace($image, true);
        imagejpeg($image, null, $quality);

        return ob_get_clean();
    }

    /**
     * @return array{mime: string, path: array{string, string}}
     */
    private static function sound(UploadedFile $file, string $name): array
    {
        $extension = self::SOUNDS[$file->getMimeType()];

        return ['mime' => self::MIMES[$extension], 'path' => ["$name.$extension", $file->getContent()]];
    }
}
