<?php

namespace App\Actions\Shipments;

use App\Enums\PlantGroup;
use App\Models\Destination;
use App\Models\Shipment;
use App\Models\SourcePlant;
use App\Models\User;

/**
 * The monthly report of the dashboard, for the page and for its Excel export.
 *
 * @phpstan-import-type TripCount from CountTrips
 *
 * @phpstan-type MonthlyReport array{plants: list<array{id: int, code: string|null, name: string, group: PlantGroup}>, destinations: list<array{id: int, name: string, branch: string|null}>, trips: list<TripCount>, carriedOver: int}
 */
class BuildMonthlyReport
{
    public function __construct(private CountTrips $countTrips) {}

    /**
     * @return MonthlyReport
     */
    public function handle(User $user, string $month): array
    {
        $trips = $this->countTrips->handle($user, $month);

        return [
            'plants' => array_values(SourcePlant::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', array_column($trips, 'plantId')))
                ->orderBy('id')->get()
                ->map(fn (SourcePlant $plant): array => [
                    'id' => $plant->id,
                    'code' => $plant->code,
                    'name' => $plant->name,
                    'group' => $plant->plant_group,
                ])
                ->all()),
            'destinations' => array_values(Destination::query()->visibleTo($user)
                ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', array_column($trips, 'destinationId')))
                ->with('branch:id,name')->orderBy('branch_id')->orderBy('name')->get()
                ->map(fn (Destination $destination): array => [
                    'id' => $destination->id,
                    'name' => $destination->name,
                    'branch' => $destination->branch?->name,
                ])
                ->all()),
            'trips' => $trips,
            'carriedOver' => Shipment::query()->visibleTo($user)->carriedInto($month)->count(),
        ];
    }
}
