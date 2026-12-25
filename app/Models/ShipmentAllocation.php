<?php

namespace App\Models;

use App\Concerns\RecordsHistory;
use App\Enums\LoadType;
use Database\Factories\ShipmentAllocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much of one STO item is loaded on one trip.
 *
 * @property int $id
 * @property int $shipment_id
 * @property int $sto_item_id
 * @property int $quantity
 * @property LoadType $load_type
 */
#[Fillable(['shipment_id', 'sto_item_id', 'quantity', 'load_type'])]
class ShipmentAllocation extends Model
{
    /** @use HasFactory<ShipmentAllocationFactory> */
    use HasFactory, RecordsHistory;

    /**
     * @return BelongsTo<Shipment, $this>
     */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /**
     * @return BelongsTo<StoItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(StoItem::class, 'sto_item_id');
    }

    public function historyLabel(): string
    {
        return "{$this->shipment?->historyLabel()}, {$this->item?->historyLabel()}";
    }

    /**
     * @return list<string>
     */
    protected function historyAttributes(): array
    {
        return ['quantity', 'load_type'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['load_type' => LoadType::class];
    }
}
