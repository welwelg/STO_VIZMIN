<?php

namespace Database\Factories;

use App\Enums\LoadType;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\StoItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShipmentAllocation>
 */
class ShipmentAllocationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shipment_id' => Shipment::factory(),
            'sto_item_id' => StoItem::factory(),
            'quantity' => 1,
            'load_type' => LoadType::Primary,
        ];
    }
}
