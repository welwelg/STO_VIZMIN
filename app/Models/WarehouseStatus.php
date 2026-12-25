<?php

namespace App\Models;

use Database\Factories\WarehouseStatusFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'sort_order', 'is_active'])]
class WarehouseStatus extends Status
{
    /** @use HasFactory<WarehouseStatusFactory> */
    use HasFactory;

    /**
     * @return HasMany<Shipment, $this>
     */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public function usageRelations(): array
    {
        return ['shipments' => 'container'];
    }
}
