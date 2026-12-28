<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['kind', 'disk', 'path', 'thumb', 'mime', 'size', 'guest', 'table_label', 'hidden_at', 'untoned', 'tone', 'seconds', 'starred_at', 'device', 'upload_key'])]
class Media extends Model
{
    public const KINDS = ['photo', 'video', 'voice'];

    protected $table = 'media';

    protected static function booted(): void
    {
        static::deleted(fn (self $media) => Storage::disk($media->disk)->delete(array_filter([$media->path, $media->thumb, $media->untoned])));
    }

    protected function casts(): array
    {
        return ['hidden_at' => 'datetime', 'starred_at' => 'datetime', 'size' => 'integer', 'seconds' => 'integer'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
