<?php

namespace App\Actions\Shipments;

use App\Enums\LoadType;
use App\Enums\WarehouseStatusCode;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\User;

/**
 * Counts the trips of a month by source plant and destination for the dashboard.
 *
 * @phpstan-type TripCount array{plantId: int, destinationId: int, dispatched: int, dispatchedQuantity: int, forDispatch: int, forDispatchQuantity: int, newlyBooked: int, newlyBookedQuantity: int, atOriginPort: int, inTransit: int, atDestinationPort: int, delivered: int}
 */
class CountTrips
{
    /**
     * A trip counts once, under the plant and destination of its primary STO.
     * Trips carried over from an earlier month stay in their own month.
     *
     * @return list<TripCount>
     */
    public function handle(User $user, string $month): array
    {
        $loads = ShipmentAllocation::query()
            ->selectRaw('shipment_id, sum(quantity) as quantity, min(case when load_type = ? then id end) as primary_id', [LoadType::Primary->value])
            ->groupBy('shipment_id');

        $isDispatched = 'shipments.date_dispatched is not null';
        $isOnsite = 'shipments.date_dispatched is null and warehouse_statuses.code = ?';
        $isBooked = 'shipments.date_dispatched is null and (warehouse_statuses.code is null or warehouse_statuses.code <> ?)';
        $onsite = [WarehouseStatusCode::Onsite->value];

        return array_values(Shipment::query()
            ->visibleTo($user)
            ->whereRelation('period', 'month', $month)
            ->join('warehouse_statuses', 'warehouse_statuses.id', '=', 'shipments.warehouse_status_id')
            ->joinSub($loads, 'loads', 'loads.shipment_id', '=', 'shipments.id')
            ->join('shipment_allocations', 'shipment_allocations.id', '=', 'loads.primary_id')
            ->join('sto_items', 'sto_items.id', '=', 'shipment_allocations.sto_item_id')
            ->join('sto_drs', 'sto_drs.id', '=', 'sto_items.sto_dr_id')
            ->join('stos', 'stos.id', '=', 'sto_drs.sto_id')
            ->toBase()
            ->select(['stos.source_plant_id', 'stos.destination_id'])
            ->selectRaw("sum(case when {$isDispatched} then 1 else 0 end) as dispatched")
            ->selectRaw("sum(case when {$isDispatched} then loads.quantity else 0 end) as dispatched_quantity")
            ->selectRaw("sum(case when {$isOnsite} then 1 else 0 end) as for_dispatch", $onsite)
            ->selectRaw("sum(case when {$isOnsite} then loads.quantity else 0 end) as for_dispatch_quantity", $onsite)
            ->selectRaw("sum(case when {$isBooked} then 1 else 0 end) as newly_booked", $onsite)
            ->selectRaw("sum(case when {$isBooked} then loads.quantity else 0 end) as newly_booked_quantity", $onsite)
            ->selectRaw("sum(case when {$isDispatched} and shipments.atd is null then 1 else 0 end) as at_origin_port")
            ->selectRaw('sum(case when shipments.atd is not null and shipments.ata_port is null then 1 else 0 end) as in_transit')
            ->selectRaw('sum(case when shipments.ata_port is not null and shipments.delivered_date is null then 1 else 0 end) as at_destination_port')
            ->selectRaw('sum(case when shipments.delivered_date is not null then 1 else 0 end) as delivered')
            ->groupBy('stos.source_plant_id', 'stos.destination_id')
            ->orderBy('stos.source_plant_id')
            ->orderBy('stos.destination_id')
            ->get()
            ->map(fn (\stdClass $row): array => [
                'plantId' => (int) $row->source_plant_id,
                'destinationId' => (int) $row->destination_id,
                'dispatched' => (int) $row->dispatched,
                'dispatchedQuantity' => (int) $row->dispatched_quantity,
                'forDispatch' => (int) $row->for_dispatch,
                'forDispatchQuantity' => (int) $row->for_dispatch_quantity,
                'newlyBooked' => (int) $row->newly_booked,
                'newlyBookedQuantity' => (int) $row->newly_booked_quantity,
                'atOriginPort' => (int) $row->at_origin_port,
                'inTransit' => (int) $row->in_transit,
                'atDestinationPort' => (int) $row->at_destination_port,
                'delivered' => (int) $row->delivered,
            ])
            ->all());
    }
}
