<?php

namespace App\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Logo, ikon tab dan gambar perkongsian laman, dimuat naik dalam Settings, tab General.
 */
class BrandImages
{
    /** Folder dalam public. Ia tidak masuk git, seperti koleksi-kad-panel. */
    private const FOLDER = 'jenama';

    public const KINDS = ['logo', 'icon', 'share'];

    public function __construct(private readonly Settings $settings) {}

    /**
     * Gambar dilukis semula, jadi fail asal yang dimuat naik (dan apa-apa yang tersorok di dalamnya) tidak pernah disimpan.
     * Logo kekal PNG kerana sesetengah aplikasi e-mel tidak memaparkan WebP.
     */
    public function save(string $kind, UploadedFile $file): void
    {
        $source = @imagecreatefromstring($file->getContent()) ?: throw new RuntimeException('Gambar tidak boleh dibaca.');
        // Nama baharu setiap kali, supaya pelayar tidak menunjukkan gambar lama daripada cache.
        $path = self::FOLDER."/$kind-".Str::lower(Str::random(10)).($kind === 'share' ? '.jpg' : '.png');
        File::ensureDirectoryExists(public_path(self::FOLDER));

        $saved = match ($kind) {
            'logo' => imagepng($this->shrink($source, 720, 200), public_path($path)),
            'icon' => imagepng($this->fill($source, 512, 512), public_path($path)),
            'share' => imagejpeg($this->fill($source, 1200, 630, solid: true), public_path($path), 86),
        };

        if (! $saved) {
            throw new RuntimeException('Gambar tidak dapat disimpan.');
        }

        $this->replace($kind, $path);
    }

    /** Kembali kepada gambar asal laman. */
    public function reset(string $kind): void
    {
        $this->replace($kind, null);
    }

    private function replace(string $kind, ?string $path): void
    {
        $old = config("site.images.$kind");
        $this->settings->save('images', [$kind => $path]);

        if ($old) {
            File::delete(public_path($old));
        }
    }

    /** Kecilkan supaya muat, tanpa memotong. */
    private function shrink(GdImage $source, int $width, int $height): GdImage
    {
        $scale = min(1, $width / imagesx($source), $height / imagesy($source));
        $target = $this->canvas(max(1, (int) round(imagesx($source) * $scale)), max(1, (int) round(imagesy($source) * $scale)));
        imagecopyresampled($target, $source, 0, 0, 0, 0, imagesx($target), imagesy($target), imagesx($source), imagesy($source));

        return $target;
    }

    /** Penuhkan ukuran dan potong lebihannya sama rata. */
    private function fill(GdImage $source, int $width, int $height, bool $solid = false): GdImage
    {
        $scale = max($width / imagesx($source), $height / imagesy($source));
        $cropWidth = (int) round($width / $scale);
        $cropHeight = (int) round($height / $scale);
        $target = $this->canvas($width, $height, $solid);
        imagecopyresampled($target, $source, 0, 0, intdiv(imagesx($source) - $cropWidth, 2), intdiv(imagesy($source) - $cropHeight, 2), $width, $height, $cropWidth, $cropHeight);

        return $target;
    }

    private function canvas(int $width, int $height, bool $solid = false): GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, $solid);
        imagesavealpha($canvas, ! $solid);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 255, 255, 255, $solid ? 0 : 127));

        return $canvas;
    }
}
