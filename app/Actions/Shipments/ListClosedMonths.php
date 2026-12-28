<?php

namespace App\Actions\Shipments;

use App\Models\MonitoringPeriod;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The folders of Closed months, newest first, with what this user may see in
 * each. A trip counts in its own month only, as on the dashboard.
 *
 * @phpstan-type ClosedMonth array{month: string, label: string, closedAt: string|null, trips: int, quantity: int, undelivered: int}
 */
class ListClosedMonths
{
    /**
     * @param  string|null  $month  Only this one, such as "2026-12".
     * @return list<ClosedMonth>
     */
    public function handle(User $user, ?string $month = null): array
    {
        $periods = MonitoringPeriod::query()
            ->whereNotNull('closed_at')
            ->when($month !== null, fn (Builder $query) => $query->where('month', $month))
            ->orderByDesc('month')
            ->get();

        $loads = ShipmentAllocation::query()
            ->selectRaw('shipment_id, sum(quantity) as quantity')
            ->groupBy('shipment_id');

        $totals = Shipment::query()
            ->visibleTo($user)
            ->whereIn('monitoring_period_id', $periods->modelKeys())
            ->leftJoinSub($loads, 'loads', 'loads.shipment_id', '=', 'shipments.id')
            ->toBase()
            ->select('monitoring_period_id')
            ->selectRaw('count(*) as trips, sum(loads.quantity) as quantity')
            ->selectRaw('sum(case when delivered_date is null then 1 else 0 end) as undelivered')
            ->groupBy('monitoring_period_id')
            ->get()
            ->keyBy('monitoring_period_id');

        return array_values($periods
            ->map(fn (MonitoringPeriod $period): array => [
                'month' => $period->month,
                'label' => MonitoringPeriod::label($period->month),
                'closedAt' => $period->closed_at?->format('M j, Y'),
                'trips' => (int) $totals->get($period->id)?->trips,
                'quantity' => (int) $totals->get($period->id)?->quantity,
                'undelivered' => (int) $totals->get($period->id)?->undelivered,
            ])
            ->all());
    }
}
