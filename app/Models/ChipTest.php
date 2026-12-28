<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu bayaran ujian dari Integrations. Ia bukan jualan dan tiada tempahan.
 */
#[Fillable(['token', 'reference', 'amount', 'is_test', 'status', 'method', 'detail', 'checkout_url', 'paid_at'])]
class ChipTest extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'integer', 'is_test' => 'boolean', 'paid_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }
}
