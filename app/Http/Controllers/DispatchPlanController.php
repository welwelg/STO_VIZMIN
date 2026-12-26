<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\ListShipmentChoices;
use App\Actions\Shipments\ListShipmentFields;
use App\Actions\Stos\ListStoFields;
use App\Enums\WarehouseStatusCode;
use App\Http\Requests\ChangeStoDetailRequest;
use App\Http\Requests\FilterDispatchRequest;
use App\Models\Destination;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\SourcePlant;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\User;
use App\Models\WarehouseStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The trips by dispatch date, first those that did not leave yet. These are the
 * same trips as on the STO monitoring page, so the containers of a replen file
 * are here at once. DispatchPlanSaveController saves the changed lines, and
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
    ) {}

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
            'waiting' => $matching()->whereNull('date_dispatched'),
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
            ->when(in_array($filters['tab'], ['waiting', 'late'], true), fn (Builder $query) => $query
                ->orderByRaw('dispatch_schedule is null')
                ->orderBy('dispatch_schedule'))
            ->orderByRaw('call_time_from is null')
            ->orderBy('call_time_from')
            ->orderBy('id')
            ->paginate(100)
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
            'choices' => $this->listChoices->handle(),
            // Entering the date dispatched also gives this status.
            'dispatchedStatus' => (string) WarehouseStatus::query()->where('code', WarehouseStatusCode::Dispatched)->value('id'),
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
            'status' => $shipment->overallStatus?->name,
            'plants' => $stos->pluck('sourcePlant.name')->unique()->values(),
            'destinations' => $stos->pluck('destination.name')->unique()->values(),
            'quantity' => (int) $shipment->allocations->sum('quantity'),
            'fields' => Arr::except($this->listFields->handle($shipment), self::LATER_FIELDS),
            'editable' => array_values(array_diff($shipment->editableFields($user), self::LATER_FIELDS)),
            'editableSto' => ChangeStoDetailRequest::editableFields($user),
            'stos' => $stos->map(fn (Sto $sto): array => [
                'id' => $sto->id,
                'number' => $sto->sto_number,
                'version' => $sto->version,
                'fields' => $this->listStoFields->handle($sto),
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
                'quantity' => $allocation->quantity,
            ]),
        ];
    }
}
