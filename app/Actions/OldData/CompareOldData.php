<?php

namespace App\Actions\OldData;

use App\Actions\Shipments\CountTrips;
use App\Models\Destination;
use App\Models\SourcePlant;
use App\Models\User;

/**
 * Puts the trips and quantities of the old files next to those of the system,
 * by month, source plant and destination, as the dashboard counts them.
 *
 * @phpstan-import-type OldDataPlan from PlanOldData
 *
 * @phpstan-type ComparedTotal array{month: string, plant: string, destination: string, fileTrips: int, fileQuantity: int, systemTrips: int, systemQuantity: int}
 */
class CompareOldData
{
    public function __construct(private CountTrips $countTrips) {}

    /**
     * @param  OldDataPlan  $plan
     * @param  bool  $withPlanned  Count what will be added as if it is in the system.
     * @return list<ComparedTotal>
     */
    public function handle(array $plan, User $user, bool $withPlanned): array
    {
        $counts = [];
        $planned = array_fill_keys(array_merge(...array_column($plan['groups'], 'rows')), $withPlanned);

        foreach ($plan['trips'] as $trip) {
            $isAdded = $planned[$trip['row']] ?? false;
            $counts[] = [
                'month' => $trip['month'], 'plant' => $trip['plant'], 'destination' => $trip['destination'],
                'fileTrips' => 1, 'fileQuantity' => $trip['quantity'],
                'systemTrips' => $isAdded ? 1 : 0, 'systemQuantity' => $isAdded ? $trip['quantity'] : 0,
            ];
        }

        $plants = SourcePlant::query()->pluck('name', 'id');
        $destinations = Destination::query()->pluck('name', 'id');

        foreach (array_unique(array_column($plan['sheets'], 'month')) as $month) {
            foreach ($this->countTrips->handle($user, $month) as $count) {
                $counts[] = [
                    'month' => $month,
                    'plant' => (string) $plants[$count['plantId']],
                    'destination' => (string) $destinations[$count['destinationId']],
                    'fileTrips' => 0,
                    'fileQuantity' => 0,
                    'systemTrips' => $count['dispatched'] + $count['forDispatch'] + $count['newlyBooked'],
                    'systemQuantity' => $count['dispatchedQuantity'] + $count['forDispatchQuantity'] + $count['newlyBookedQuantity'],
                ];
            }
        }

        return array_values(collect($counts)
            ->groupBy(fn (array $count): string => "{$count['month']}|{$count['plant']}|{$count['destination']}")
            ->sortKeys()
            ->map(fn ($same): array => [
                ...$same[0],
                'fileTrips' => (int) $same->sum('fileTrips'),
                'fileQuantity' => (int) $same->sum('fileQuantity'),
                'systemTrips' => (int) $same->sum('systemTrips'),
                'systemQuantity' => (int) $same->sum('systemQuantity'),
            ])
            ->all());
    }
}
