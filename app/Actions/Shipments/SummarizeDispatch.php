<?php

namespace App\Actions\Shipments;

use App\Enums\PlantGroup;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\SourcePlant;
use App\Models\WarehouseStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use stdClass;

/**
 * The numbers above the dispatch plan: the trips at each status at warehouse,
 * and their quantity by source plant. What happens after a trip left is not
 * part of the dispatch plan.
 *
 * @phpstan-type PlantQuantity array{id: int, name: string, group: PlantGroup, quantity: int}
 * @phpstan-type StatusSummary array{name: string, total: int, quantity: int, plants: list<PlantQuantity>}
 */
class SummarizeDispatch
{
    /**
     * @param  Builder<Shipment>  $trips
     * @return array{total: int, quantity: int, plants: list<PlantQuantity>, statuses: list<StatusSummary>}
     */
    public function handle(Builder $trips): array
    {
        $totals = $trips->clone()->toBase()
            ->selectRaw('warehouse_status_id, count(*) as total')
            ->groupBy('warehouse_status_id')
            ->pluck('total', 'warehouse_status_id');

        $loads = ShipmentAllocation::query()
            ->join('shipments', 'shipments.id', '=', 'shipment_allocations.shipment_id')
            ->join('sto_items', 'sto_items.id', '=', 'shipment_allocations.sto_item_id')
            ->join('sto_drs', 'sto_drs.id', '=', 'sto_items.sto_dr_id')
            ->join('stos', 'stos.id', '=', 'sto_drs.sto_id')
            ->whereIn('shipments.id', $trips->clone()->select('shipments.id'))
            ->toBase()
            ->selectRaw('shipments.warehouse_status_id, stos.source_plant_id, sum(shipment_allocations.quantity) as quantity')
            ->groupBy('shipments.warehouse_status_id', 'stos.source_plant_id')
            ->get();

        // A plant or status that is no longer used stays while trips have it.
        $plants = SourcePlant::query()->orderBy('id')->get()
            ->filter(fn (SourcePlant $plant): bool => $plant->is_active || $loads->contains('source_plant_id', $plant->id));
        $statuses = WarehouseStatus::query()->orderBy('sort_order')->get()
            ->filter(fn (WarehouseStatus $status): bool => $status->is_active || $totals->has($status->id));

        return [
            'total' => (int) $totals->sum(),
            ...$this->quantities($loads, $plants),
            'statuses' => array_values($statuses
                ->map(fn (WarehouseStatus $status): array => [
                    'name' => $status->name,
                    'total' => (int) $totals->get($status->id),
                    ...$this->quantities($loads->where('warehouse_status_id', $status->id), $plants),
                ])
                ->all()),
        ];
    }

    /**
     * @param  Collection<int, stdClass>  $loads
     * @param  Collection<int, SourcePlant>  $plants
     * @return array{quantity: int, plants: list<PlantQuantity>}
     */
    private function quantities(Collection $loads, Collection $plants): array
    {
        return [
            'quantity' => (int) $loads->sum('quantity'),
            'plants' => array_values($plants
                ->map(fn (SourcePlant $plant): array => [
                    'id' => $plant->id,
                    'name' => $plant->label(),
                    'group' => $plant->plant_group,
                    'quantity' => (int) $loads->where('source_plant_id', $plant->id)->sum('quantity'),
                ])
                ->all()),
        ];
    }
}
