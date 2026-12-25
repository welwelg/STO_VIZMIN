<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\ListShipmentFields;
use App\Http\Requests\FilterDispatchRequest;
use App\Models\Destination;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\SourcePlant;
use App\Models\Trucker;
use App\Models\User;
use App\Models\WarehouseStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The trips by dispatch date. These are the same trips as on the STO monitoring
 * page, and a change here is saved by ShipmentController::update().
 */
class DispatchPlanController extends Controller
{
    /**
     * Shown on the plan, and entered on the page of the container.
     */
    private const array BOOKING_FIELDS = ['booking_date', 'shipment_mode', 'vessel'];

    public function __construct(private ListShipmentFields $listFields) {}

    public function __invoke(FilterDispatchRequest $request): Response|RedirectResponse
    {
        Gate::authorize('viewAny', Shipment::class);

        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();

        $matching = fn (): Builder => Shipment::query()
            ->visibleTo($user)
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('warehouse_status_id', $filters['status']))
            ->when($filters['plant'] !== '' || $filters['destination'] !== '', fn (Builder $query) => $query
                ->whereHas('allocations.item.dr.sto', fn (Builder $query) => $query
                    ->when($filters['plant'] !== '', fn (Builder $query) => $query->where('source_plant_id', $filters['plant']))
                    ->when($filters['destination'] !== '', fn (Builder $query) => $query->where('destination_id', $filters['destination']))));

        $tabs = [
            '' => $matching()->dispatchOn($filters['date']),
            'late' => $matching()->lateToDispatch(),
            'unscheduled' => $matching()->whereNull('dispatch_schedule')->whereNull('date_dispatched'),
        ];
        $counts = array_map(fn (Builder $query): int => $query->count(), $tabs);

        $trips = $tabs[$filters['tab']]
            ->with([
                'period', 'overallStatus', 'warehouseStatus', 'shippingLine', 'trucker', 'allocations.item.product',
                'allocations.item.dr.sto.sourcePlant', 'allocations.item.dr.sto.destination',
            ])
            ->when($filters['tab'] === 'late', fn (Builder $query) => $query->orderBy('dispatch_schedule'))
            ->orderByRaw('call_time_from is null')
            ->orderBy('call_time_from')
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        if ($trips->currentPage() > $trips->lastPage()) {
            return redirect($trips->url($trips->lastPage()));
        }

        return Inertia::render('dispatch/index', [
            'trips' => $trips->through(fn (Shipment $shipment): array => $this->trip($shipment, $user)),
            'counts' => $counts,
            'filters' => $filters,
            'today' => today()->toDateString(),
            'plants' => SourcePlant::choices(SourcePlant::query()),
            'destinations' => Destination::choices(Destination::query()->visibleTo($user)),
            'choices' => [
                'trucker_id' => Trucker::choices(Trucker::query()),
                'warehouse_status_id' => WarehouseStatus::choices(WarehouseStatus::query()->orderBy('sort_order')),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function trip(Shipment $shipment, User $user): array
    {
        $stos = $shipment->allocations->pluck('item.dr.sto')->unique('id');

        return [
            'id' => $shipment->id,
            'version' => $shipment->version,
            'cvRef' => $shipment->cv_ref,
            'status' => $shipment->overallStatus?->name,
            'plants' => $stos->pluck('sourcePlant.name')->unique()->values(),
            'destinations' => $stos->pluck('destination.name')->unique()->values(),
            'quantity' => (int) $shipment->allocations->sum('quantity'),
            'fields' => Arr::only($this->listFields->handle($shipment), [...Shipment::DISPATCH_FIELDS, ...self::BOOKING_FIELDS]),
            'editable' => array_values(array_intersect($shipment->editableFields($user), Shipment::DISPATCH_FIELDS)),
            'items' => $shipment->allocations->map(fn (ShipmentAllocation $allocation): array => [
                'id' => $allocation->id,
                'code' => $allocation->item?->product?->item_code,
                'description' => $allocation->item?->product?->description,
                'sto' => $allocation->item?->dr?->sto?->sto_number,
                'dr' => $allocation->item?->dr?->dr_number,
                'quantity' => $allocation->quantity,
            ]),
        ];
    }
}
