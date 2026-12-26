<?php

namespace App\Actions\Shipments;

use App\Events\ShipmentChanged;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteShipment
{
    public function __construct(private HoldOpenMonth $holdOpenMonth) {}

    /**
     * Delete a trip. Its STOs stay, and their items can be loaded again.
     *
     * @throws ValidationException
     */
    public function handle(Shipment $shipment): void
    {
        DB::transaction(function () use ($shipment): void {
            $shipment = Shipment::query()->whereKey($shipment->getKey())->lockForUpdate()->firstOrFail();
            $this->holdOpenMonth->handle($shipment->monitoring_period_id, 'quantities');

            $shipment->allocations()->with('item.dr.sto')->get()
                ->each(fn (ShipmentAllocation $allocation) => $allocation->setRelation('shipment', $shipment)->delete());

            $shipment->delete();

            broadcast(new ShipmentChanged($shipment))->toOthers();
        });
    }
}
