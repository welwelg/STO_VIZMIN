<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\ListShipmentChoices;
use App\Actions\Shipments\ListShipmentFields;
use App\Actions\Shipments\SummarizeDispatch;
use App\Actions\Stos\ListStoFields;
use App\Enums\MonthStatus;
use App\Enums\WarehouseStatusCode;
use App\Http\Requests\ChangeStoDetailRequest;
use App\Http\Requests\FilterDispatchRequest;
use App\Http\Requests\FilterShipmentsRequest;
use App\Models\Destination;
use App\Models\MonitoringPeriod;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\SourcePlant;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\User;
use App\Models\WarehouseStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/**
 * The trips by dispatch date, first those that did not leave yet. Those that
 * left are in a tab of their own, by the day they left. Where they are after
 * that is on STO monitoring, and not here. These are the
 * same trips as on the STO monitoring page, by the same month, so the containers
 * of a replen file are here at once. DispatchPlanSaveController saves the changed lines, and
 * DispatchPlanUpdateController gives several trips the same details.
 */
class DispatchPlanController extends Controller
{
    /**
     * What happens after a trip left. This is entered on the page of the
     * container.
     */
    public const array LATER_FIELDS = ['atd', ...Shipment::ARRIVAL_FIELDS];

    public function __construct(
        private ListShipmentFields $listFields,
        private ListShipmentChoices $listChoices,
        private ListStoFields $listStoFields,
        private SummarizeDispatch $summarize,
    ) {}

    public function __invoke(FilterDispatchRequest $request): Response|RedirectResponse
    {
        Gate::authorize('viewAny', Shipment::class);

        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();

        $isAllMonths = $filters['month'] === FilterShipmentsRequest::ALL_MONTHS;

        // Searched once, because each tab below counts the same trips again.
        // Of another month, only what did not leave yet is counted.
        $found = $filters['search'] === '' ? null : Shipment::query()
            ->visibleTo($user)
            ->unless($isAllMonths, fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->inMonth($filters['month'])->orWhereNull('date_dispatched')))
            ->search($filters['search'])
            ->pluck('id');

        $anyMonth = fn (): Builder => Shipment::query()
            ->visibleTo($user)
            ->when($found !== null, fn (Builder $query) => $query->whereIntegerInRaw('shipments.id', $found ?? []))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('warehouse_status_id', $filters['status']))
            ->when($filters['plant'] !== '' || $filters['destination'] !== '', fn (Builder $query) => $query
                ->whereHas('allocations.item.dr.sto', fn (Builder $query) => $query
                    ->when($filters['plant'] !== '', fn (Builder $query) => $query->where('source_plant_id', $filters['plant']))
                    ->when($filters['destination'] !== '', fn (Builder $query) => $query->where('destination_id', $filters['destination']))));
        $matching = fn (): Builder => $anyMonth()->when(! $isAllMonths, fn (Builder $query) => $query->inMonth($filters['month']));

        $tabs = [
            'waiting' => $matching()->whereNull('date_dispatched'),
            '' => $matching()->dispatchOn($filters['date']),
            'late' => $matching()->lateToDispatch(),
            'unscheduled' => $matching()->whereNull('dispatch_schedule')->whereNull('date_dispatched'),
            'dispatched' => $matching()->whereNotNull('date_dispatched'),
        ];
        $counts = array_map(fn (Builder $query): int => $query->count(), $tabs);

        // The dispatched tab always lists the days, with the trips of the one that is open.
        $isDispatched = $filters['tab'] === 'dispatched';
        $days = $isDispatched ? $this->dispatchedDays($tabs['dispatched'], $filters['dispatched']) : null;
        $trips = $isDispatched && $filters['dispatched'] === ''
            ? null
            : $this->trips($tabs[$filters['tab']], $filters, $user);

        foreach (array_filter([$days, $trips]) as $list) {
            if ($list->currentPage() > $list->lastPage()) {
                return redirect($list->url($list->lastPage()));
            }
        }

        return Inertia::render('dispatch/index', [
            'trips' => $trips,
            'days' => $days,
            'counts' => $counts,
            'summary' => $this->summarize->handle($matching()),
            // What still has to leave in another month is not in this one, so the page says so.
            'otherMonths' => $anyMonth()->whereNull('date_dispatched')->count() - $counts['waiting'],
            'filters' => $filters,
            'months' => [
                ...MonitoringPeriod::filterOptions($isAllMonths ? null : $filters['month']),
                ['value' => FilterShipmentsRequest::ALL_MONTHS, 'label' => __('All months')],
            ],
            'closedMonth' => ! $isAllMonths && MonitoringPeriod::statusOf($filters['month']) === MonthStatus::Closed
                ? MonitoringPeriod::label($filters['month'])
                : null,
            'today' => today()->toDateString(),
            'plants' => SourcePlant::choices(SourcePlant::query()),
            'destinations' => Destination::choices(Destination::query()->visibleTo($user)),
            'choices' => $this->listChoices->handle(),
            // Entering the date dispatched also gives this status.
            'dispatchedStatus' => (string) WarehouseStatus::query()->where('code', WarehouseStatusCode::Dispatched)->value('id'),
        ]);
    }

    /**
     * @param  Builder<Shipment>  $query
     * @param  array{tab: string, dispatched: string, ...}  $filters
     * @return LengthAwarePaginator<int, stdClass>
     */
    private function trips(Builder $query, array $filters, User $user): LengthAwarePaginator
    {
        return $query
            ->with([
                'period', 'warehouseStatus', 'shippingLine', 'trucker', 'shipmentMode', 'allocations.item.product',
                'allocations.item.dr.sto.sourcePlant', 'allocations.item.dr.sto.destination',
            ])
            ->when(in_array($filters['tab'], ['waiting', 'late'], true), fn (Builder $query) => $query
                ->orderByRaw('dispatch_schedule is null')
                ->orderBy('dispatch_schedule'))
            ->when($filters['tab'] === 'dispatched', fn (Builder $query) => $query->whereDate('date_dispatched', $filters['dispatched']))
            ->orderByRaw('call_time_from is null')
            ->orderBy('call_time_from')
            ->orderBy('id')
            ->paginate(100)
            ->withQueryString()
            // As an object, because Inertia looks for props in every value of an
            // array, which takes longer than the rest of the page.
            ->through(fn (Shipment $shipment): stdClass => (object) $this->trip($shipment, $user));
    }

    /**
     * The trips of each source plant, by the day they left. A trip with STOs of
     * two plants counts for both.
     *
     * @param  Builder<Shipment>  $trips
     * @return Collection<int, stdClass>
     */
    private function plantTotals(Builder $trips): Collection
    {
        return ShipmentAllocation::query()
            ->join('shipments', 'shipments.id', '=', 'shipment_allocations.shipment_id')
            ->join('sto_items', 'sto_items.id', '=', 'shipment_allocations.sto_item_id')
            ->join('sto_drs', 'sto_drs.id', '=', 'sto_items.sto_dr_id')
            ->join('stos', 'stos.id', '=', 'sto_drs.sto_id')
            ->whereIn('shipments.id', $trips->clone()->select('shipments.id'))
            ->toBase()
            ->selectRaw('date(shipments.date_dispatched) as day, stos.source_plant_id, count(distinct shipments.id) as total')
            ->groupByRaw('date(shipments.date_dispatched), stos.source_plant_id')
            ->get();
    }

    /**
     * The days that trips left, the latest first, with their source plants. When
     * a day is open, it is the page with that day. Another page closes it.
     *
     * @param  Builder<Shipment>  $dispatched
     * @return LengthAwarePaginator<array-key, array{date: string, trips: int, plants: list<array{name: string, total: int}>}>
     */
    private function dispatchedDays(Builder $dispatched, string $openDay): LengthAwarePaginator
    {
        $perPage = 31;
        $page = $openDay === '' ? null : max(1, (int) ceil(
            $dispatched->clone()->whereDate('date_dispatched', '>=', $openDay)->toBase()->distinct()->count(DB::raw('date(date_dispatched)')) / $perPage,
        ));

        $days = $dispatched->clone()->toBase()
            ->selectRaw('date(date_dispatched) as day, count(*) as trips')
            ->groupByRaw('date(date_dispatched)')
            ->orderByDesc('day')
            ->paginate($perPage, pageName: 'days', page: $page)
            ->withQueryString()
            ->appends(['dispatched' => null, 'page' => null]);

        $plantTotals = $this->plantTotals($dispatched)->groupBy('day');
        $plants = SourcePlant::query()->orderBy('id')->get();

        return $days->through(fn (stdClass $day): array => [
            'date' => (string) $day->day,
            'trips' => (int) $day->trips,
            'plants' => array_values($plants
                ->map(fn (SourcePlant $plant): array => [
                    'name' => $plant->label(),
                    'total' => (int) $plantTotals->get($day->day)?->firstWhere('source_plant_id', $plant->id)?->total,
                ])
                ->where('total', '>', 0)
                ->all()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function trip(Shipment $shipment, User $user): array
    {
        $drs = $shipment->allocations->pluck('item.dr')->unique('id');
        $stos = $drs->pluck('sto')->unique('id');

        return [
            'id' => $shipment->id,
            'version' => $shipment->version,
            'cvRef' => $shipment->cv_ref,
            'plants' => $stos->map(fn (Sto $sto): ?string => $sto->sourcePlant?->label())->unique()->values(),
            'destinations' => $stos->pluck('destination.name')->unique()->values(),
            'quantity' => (int) $shipment->allocations->sum('quantity'),
            'fields' => Arr::except($this->listFields->handle($shipment, $user), self::LATER_FIELDS),
            'editable' => array_values(array_diff($shipment->editableFields($user), self::LATER_FIELDS)),
            'editableSto' => ChangeStoDetailRequest::editableFields($user),
            'stos' => $stos->map(fn (Sto $sto): array => [
                'id' => $sto->id,
                'number' => $sto->sto_number,
                'version' => $sto->version,
                'fields' => $this->listStoFields->handle($sto, $shipment->allocations->pluck('item')->where('dr.sto_id', $sto->id)),
                'drs' => $drs->where('sto_id', $sto->id)
                    ->map(fn (StoDr $dr): array => ['id' => $dr->id, 'number' => $dr->dr_number])
                    ->values(),
            ])->values(),
            'items' => $shipment->allocations->map(fn (ShipmentAllocation $allocation): array => [
                'id' => $allocation->id,
                'code' => $allocation->item?->product?->item_code,
                'description' => $allocation->item?->product?->description,
                'sto' => $allocation->item?->dr?->sto?->sto_number,
                'dr' => $allocation->item?->dr?->dr_number,
                'weeksCover' => $allocation->item?->weeks_cover,
                'quantity' => $allocation->quantity,
            ]),
        ];
    }
}
