<?php

namespace App\Support;

use App\Models\Media;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Fail album yang belum ada pemilik dalam pangkalan data. Ia dicatat dahulu, supaya proses yang terputus atau storan
 * yang tidak dapat dihubungi tidak meninggalkan fail selama-lamanya. Baki dibersihkan setiap hari oleh `album:clean`.
 */
class StrayFiles
{
    /**
     * @param  array<int, string>  $paths
     */
    public static function note(string $disk, array $paths): void
    {
        DB::table('stray_files')->insert(array_map(fn (string $path) => ['disk' => $disk, 'path' => $path, 'created_at' => now()], array_values($paths)));
    }

    /**
     * @param  array<int, string>  $paths
     */
    public static function forget(array $paths): void
    {
        DB::table('stray_files')->whereIn('path', array_values($paths))->delete();
    }

    /**
     * Padam fail sekarang. Jika storan gagal, catatannya kekal untuk dicuba semula esok.
     *
     * @param  array<int, string>  $paths
     */
    public static function remove(string $disk, array $paths): bool
    {
        $gone = rescue(fn () => Storage::disk($disk)->delete($paths), false);

        if ($gone) {
            self::forget($paths);
        }

        return (bool) $gone;
    }

    public static function clean(): int
    {
        $count = 0;

        foreach (DB::table('stray_files')->where('created_at', '<', now()->subDay())->orderBy('id')->limit(2000)->get() as $row) {
            // Fail yang masih dipakai tidak boleh dipadam, walau apa pun sebab ia tercatat di sini.
            $used = Media::query()->whereAny(['path', 'thumb', 'untoned'], $row->path)->exists();
            $used ? self::forget([$row->path]) : $count += (int) self::remove($row->disk, [$row->path]);
        }

        return $count;
    }
}
