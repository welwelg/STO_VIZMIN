<?php

namespace App\Actions\Shipments;

use App\Enums\LoadType;
use App\Enums\PlantGroup;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\SourcePlant;
use Illuminate\Database\Eloquent\Builder;

/**
 * Splits trips into the loading plan files the team makes: one for Kalawaan and
 * Marilao together, and one for each toller. A trip is in one file only, that of
 * the plant of its primary STO, as on the dashboard.
 *
 * @phpstan-type LoadingPlan array{key: string, name: string, plant: SourcePlant|null, trips: list<int>}
 */
class SplitLoadingPlans
{
    /**
     * Only the files that have trips. The plant is null for Kalawaan and Marilao.
     *
     * @param  Builder<Shipment>  $trips
     * @return list<LoadingPlan>
     */
    public function handle(Builder $trips): array
    {
        $loads = ShipmentAllocation::query()
            ->selectRaw('shipment_id, coalesce(min(case when load_type = ? then id end), min(id)) as primary_id', [LoadType::Primary->value])
            ->whereIn('shipment_id', $trips->clone()->reorder()->select('shipments.id'))
            ->groupBy('shipment_id');

        $plantOfTrip = ShipmentAllocation::query()
            ->joinSub($loads, 'loads', 'loads.primary_id', '=', 'shipment_allocations.id')
            ->join('sto_items', 'sto_items.id', '=', 'shipment_allocations.sto_item_id')
            ->join('sto_drs', 'sto_drs.id', '=', 'sto_items.sto_dr_id')
            ->join('stos', 'stos.id', '=', 'sto_drs.sto_id')
            ->toBase()
            ->pluck('stos.source_plant_id', 'loads.shipment_id');

        $plans = [];

        foreach (SourcePlant::query()->whereIn('id', $plantOfTrip->unique())->orderBy('id')->get() as $plant) {
            $isToller = $plant->plant_group === PlantGroup::Toller;
            $key = $isToller ? (string) $plant->id : $plant->plant_group->value;

            $plans[$key] ??= [
                'key' => $key,
                'name' => $isToller ? $plant->name : $plant->plant_group->label(),
                'plant' => $isToller ? $plant : null,
                'trips' => [],
            ];
            array_push($plans[$key]['trips'], ...array_map(intval(...), $plantOfTrip->filter(fn (mixed $id): bool => (int) $id === $plant->id)->keys()->all()));
        }

        return array_values($plans);
    }
}
