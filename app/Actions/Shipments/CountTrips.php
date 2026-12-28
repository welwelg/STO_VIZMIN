<?php

namespace App\Actions\Shipments;

use App\Enums\LoadType;
use App\Enums\TripFigure;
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
            // Only of this month, so the older months do not make it slower.
            ->whereIn('shipment_id', Shipment::query()->inMonth($month)->select('id'))
            ->groupBy('shipment_id');

        return array_values(Shipment::query()
            ->visibleTo($user)
            ->whereRelation('period', 'month', $month)
            ->joinSub($loads, 'loads', 'loads.shipment_id', '=', 'shipments.id')
            ->join('shipment_allocations', 'shipment_allocations.id', '=', 'loads.primary_id')
            ->join('sto_items', 'sto_items.id', '=', 'shipment_allocations.sto_item_id')
            ->join('sto_drs', 'sto_drs.id', '=', 'sto_items.sto_dr_id')
            ->join('stos', 'stos.id', '=', 'sto_drs.sto_id')
            ->toBase()
            ->select(['stos.source_plant_id', 'stos.destination_id'])
            ->selectRaw($this->trips(TripFigure::Dispatched, 'dispatched'))
            ->selectRaw($this->quantity(TripFigure::Dispatched, 'dispatched_quantity'))
            ->selectRaw($this->trips(TripFigure::ForDispatch, 'for_dispatch'))
            ->selectRaw($this->quantity(TripFigure::ForDispatch, 'for_dispatch_quantity'))
            ->selectRaw($this->trips(TripFigure::NewlyBooked, 'newly_booked'))
            ->selectRaw($this->quantity(TripFigure::NewlyBooked, 'newly_booked_quantity'))
            ->selectRaw($this->trips(TripFigure::AtOriginPort, 'at_origin_port'))
            ->selectRaw($this->trips(TripFigure::InTransit, 'in_transit'))
            ->selectRaw($this->trips(TripFigure::AtDestinationPort, 'at_destination_port'))
            ->selectRaw($this->trips(TripFigure::Delivered, 'delivered'))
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

    /**
     * @param  literal-string  $name
     * @return literal-string
     */
    private function trips(TripFigure $figure, string $name): string
    {
        return "sum(case when {$figure->condition()} then 1 else 0 end) as {$name}";
    }

    /**
     * @param  literal-string  $name
     * @return literal-string
     */
    private function quantity(TripFigure $figure, string $name): string
    {
        return "sum(case when {$figure->condition()} then loads.quantity else 0 end) as {$name}";
    }
}
