<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $item_code
 * @property string $description
 */
#[Fillable(['item_code', 'description', 'is_active'])]
class Product extends MasterRecord
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    public function historyLabel(): string
    {
        return "{$this->item_code} ({$this->description})";
    }

    /**
     * @return HasMany<StoItem, $this>
     */
    public function stoItems(): HasMany
    {
        return $this->hasMany(StoItem::class);
    }

    public function usageRelations(): array
    {
        return ['stoItems' => 'STO item'];
    }
}
