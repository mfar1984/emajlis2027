<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu e-mel yang cuba dihantar. Isinya tidak disimpan kerana ia membawa pautan peribadi, dan rekod dibuang selepas 90 hari.
 */
#[Unguarded]
class MailRecord extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Diterima oleh pelayan e-mel kita. Ia belum tentu sampai ke peti masuk. */
    public const SENT = 'sent';

    public const FAILED = 'failed';

    /** SMTP belum disambungkan, jadi tiada apa-apa yang dihantar. */
    public const OFF = 'off';

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(90));
    }

    /**
     * @return array<string, mixed>
     */
    public function row(): array
    {
        return [
            ...$this->only(['id', 'kind', 'email', 'status', 'reason', 'detail']),
            'staff' => $this->staff?->name,
            'at' => $this->created_at->toIso8601String(),
        ];
    }
}
