<?php

namespace App\Actions\Shipments;

use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use Illuminate\Support\Facades\DB;

class DeleteShipment
{
    /**
     * Delete a trip. Its STOs stay, and their items can be loaded again.
     */
    public function handle(Shipment $shipment): void
    {
        DB::transaction(function () use ($shipment): void {
            $shipment = Shipment::query()->whereKey($shipment->getKey())->lockForUpdate()->firstOrFail();

            $shipment->allocations()->with('item.dr.sto')->get()
                ->each(fn (ShipmentAllocation $allocation) => $allocation->setRelation('shipment', $shipment)->delete());

            $shipment->delete();
        });
    }
}
