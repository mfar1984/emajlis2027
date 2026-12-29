<?php

namespace App\Models;

use App\Support\CardCatalog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['kind', 'item', 'name', 'list_price', 'price', 'terms'])]
class OrderItem extends Model
{
    public const CARD = 'card';

    public const PLAN = 'plan';

    public const ADDON = 'addon';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['list_price' => 'integer', 'price' => 'integer', 'terms' => 'array'];
    }

    /**
     * Nama dalam bahasa yang diberi. Nama semasa dibeli digunakan jika kad itu sudah tiada.
     */
    public function label(string $locale): string
    {
        return match ($this->kind) {
            // Kamera sahaja sudah menyebut kamera pada namanya.
            self::PLAN => $this->item === 'camera' ? plan_name('camera', $locale) : __('camera.name', locale: $locale).', '.__("pricing.$this->item.name", locale: $locale),
            self::ADDON => __("receipt.addon.$this->item", locale: $locale),
            default => app(CardCatalog::class)->everything()->get($this->item)['names'][$locale] ?? $this->name,
        };
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
