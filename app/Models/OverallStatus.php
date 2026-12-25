<?php

namespace App\Models;

use Database\Factories\OverallStatusFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'sort_order', 'is_active'])]
class OverallStatus extends Status
{
    /** @use HasFactory<OverallStatusFactory> */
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
