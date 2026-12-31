<?php

namespace App\Models;

use App\Support\StrayFiles;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

#[Fillable(['kind', 'disk', 'path', 'thumb', 'mime', 'size', 'guest', 'wish', 'table_label', 'hidden_at', 'untoned', 'tone', 'seconds', 'starred_at', 'device', 'upload_key'])]
class Media extends Model
{
    public const KINDS = ['photo', 'video', 'voice'];

    protected $table = 'media';

    /**
     * Baris dan catatan failnya berubah bersama, kemudian failnya dipadam. Storan yang gagal dicuba semula oleh `album:clean`.
     */
    public function delete(): ?bool
    {
        $paths = array_values(array_filter([$this->path, $this->thumb, $this->untoned]));
        $gone = DB::transaction(function () use ($paths) {
            StrayFiles::note($this->disk, $paths);

            return parent::delete();
        });
        StrayFiles::remove($this->disk, $paths);

        // Telefon yang tidak menerima jawapan akan menghantar gambar ini semula. Ia tidak boleh muncul kembali.
        if ($this->upload_key) {
            Cache::put(self::deletedKey($this->event_id, $this->upload_key), true, now()->addDays(30));
        }

        return $gone;
    }

    public static function deletedKey(int $event, string $key): string
    {
        return "gambar-dipadam:$event:$key";
    }

    /**
     * Berubah setiap kali gambar dipusing (Album::turn), supaya alamatnya baharu dan pelayar tidak memakai gambar lama. Null jika tidak pernah dipusing.
     */
    public function turned(): ?string
    {
        return preg_match('/([a-z0-9]{8})-p\.jpg$/', (string) $this->path, $found) ? $found[1] : null;
    }

    protected function casts(): array
    {
        return ['hidden_at' => 'datetime', 'starred_at' => 'datetime', 'size' => 'integer', 'seconds' => 'integer', 'on_screen' => 'boolean'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
