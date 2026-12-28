<?php

namespace App\Actions\Shipments;

use App\Http\Requests\FilterShipmentsRequest;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The trips of the dispatch plan with the filters of the page, for the page and
 * for its loading plan files.
 *
 * @phpstan-type DispatchFilters array{search: string, month: string, date: string, tab: string, dispatched: string, plant: string, destination: string, status: string}
 */
class FilterDispatchTrips
{
    /**
     * The trips of any month, those of the chosen month, and those of each tab
     * in that month. Clone a query before you use it more than once.
     *
     * @param  DispatchFilters  $filters
     * @return array{anyMonth: Builder<Shipment>, month: Builder<Shipment>, tabs: array<string, Builder<Shipment>>}
     */
    public function handle(User $user, array $filters): array
    {
        $isAllMonths = $filters['month'] === FilterShipmentsRequest::ALL_MONTHS;

        // Searched once, because each tab below counts the same trips again.
        // Of another month, only what did not leave yet is counted.
        $found = $filters['search'] === '' ? null : Shipment::query()
            ->visibleTo($user)
            ->unless($isAllMonths, fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->inMonth($filters['month'])->orWhereNull('date_dispatched')))
            ->search($filters['search'])
            ->pluck('id');

        $anyMonth = Shipment::query()
            ->visibleTo($user)
            ->when($found !== null, fn (Builder $query) => $query->whereIntegerInRaw('shipments.id', $found ?? []))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('warehouse_status_id', $filters['status']))
            ->when($filters['plant'] !== '' || $filters['destination'] !== '', fn (Builder $query) => $query
                ->whereHas('allocations.item.dr.sto', fn (Builder $query) => $query
                    ->when($filters['plant'] !== '', fn (Builder $query) => $query->where('source_plant_id', $filters['plant']))
                    ->when($filters['destination'] !== '', fn (Builder $query) => $query->where('destination_id', $filters['destination']))));
        $month = $anyMonth->clone()->when(! $isAllMonths, fn (Builder $query) => $query->inMonth($filters['month']));

        return [
            'anyMonth' => $anyMonth,
            'month' => $month,
            'tabs' => [
                'waiting' => $month->clone()->whereNull('date_dispatched'),
                '' => $month->clone()->dispatchOn($filters['date']),
                'late' => $month->clone()->lateToDispatch(),
                'unscheduled' => $month->clone()->whereNull('dispatch_schedule')->whereNull('date_dispatched'),
                'dispatched' => $month->clone()->whereNotNull('date_dispatched'),
            ],
        ];
    }

    /**
     * The trips in the list on the page, in its order. Null in the dispatched
     * tab until one of its days is open.
     *
     * @param  array<string, Builder<Shipment>>  $tabs
     * @param  DispatchFilters  $filters
     * @return Builder<Shipment>|null
     */
    public function listed(array $tabs, array $filters): ?Builder
    {
        if ($filters['tab'] === 'dispatched' && $filters['dispatched'] === '') {
            return null;
        }

        return $tabs[$filters['tab']]->clone()
            ->when(in_array($filters['tab'], ['waiting', 'late'], true), fn (Builder $query) => $query
                ->orderByRaw('dispatch_schedule is null')
                ->orderBy('dispatch_schedule'))
            ->when($filters['tab'] === 'dispatched', fn (Builder $query) => $query->whereDate('date_dispatched', $filters['dispatched']))
            ->orderByRaw('call_time_from is null')
            ->orderBy('call_time_from')
            ->orderBy('id');
    }
}
