<?php

namespace App\Models;

use Database\Factories\TruckerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $name
 */
#[Fillable(['name', 'is_active'])]
class Trucker extends MasterRecord
{
    /** @use HasFactory<TruckerFactory> */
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
