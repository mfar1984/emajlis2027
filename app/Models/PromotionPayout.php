<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ganjaran yang sudah dibayar kepada pemilik satu kod.
 */
#[Fillable(['staff_id', 'amount', 'reference'])]
class PromotionPayout extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }
}
