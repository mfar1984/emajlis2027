<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Seorang pemenang cabutan bertuah. 'missed' bermaksud orangnya tiada di dewan semasa dipanggil.
 */
#[Fillable(['media_id', 'device', 'guest', 'table_label', 'prize', 'shown', 'missed'])]
class LuckyDraw extends Model
{
    protected function casts(): array
    {
        return ['shown' => 'boolean', 'missed' => 'boolean'];
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}
