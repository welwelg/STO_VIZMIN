<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\DeleteShipment;
use App\Actions\Shipments\ListShipmentFields;
use App\Actions\Shipments\UpdateShipment;
use App\Http\Requests\ChangeStoDetailRequest;
use App\Http\Requests\FilterShipmentsRequest;
use App\Http\Requests\UpdateShipmentRequest;
use App\Models\Activity;
use App\Models\MonitoringPeriod;
use App\Models\ReplenImport;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\ShipmentEvent;
use App\Models\ShippingLine;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\Trucker;
use App\Models\WarehouseStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ShipmentController extends Controller
{
    /**
     * List the containers of a month, newest first, with the STOs inside.
     */
    public function index(FilterShipmentsRequest $request): Response|RedirectResponse
    {
        Gate::authorize('viewAny', Shipment::class);

        $user = $request->user();
        $filters = $request->filters();
        $month = $request->month();

        $matching = fn (): Builder => Shipment::query()
            ->visibleTo($user)
            ->when($month !== null, fn (Builder $query) => $query->inMonth((string) $month))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->search($filters['search']));

        $tabs = [
            '' => $matching(),
            'action' => $matching()->needingAction($user),
            'way' => $matching()->whereNotNull('date_dispatched')->whereNull('ata_port'),
            'port' => $matching()->whereNotNull('ata_port')->whereNull('delivered_date'),
            'delivered' => $matching()->whereNotNull('delivered_date'),
        ];
        $counts = array_map(fn (Builder $query): int => $query->count(), $tabs);

        $shipments = $tabs[$filters['tab']]
            ->with(['period', 'overallStatus', 'allocations.item.dr.sto:id,sto_number'])
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        if ($shipments->currentPage() > $shipments->lastPage()) {
            return redirect($shipments->url($shipments->lastPage()));
        }

        return Inertia::render('shipments/index', [
            'shipments' => $shipments->through(fn (Shipment $shipment): array => [
                'id' => $shipment->id,
                'cvRef' => $shipment->cv_ref,
                'stos' => $shipment->allocations->pluck('item.dr.sto.sto_number')->unique()->values(),
                'status' => $shipment->overallStatus?->name,
                'action' => $shipment->actionNeeded($user),
                'carriedFrom' => $this->carriedFrom($shipment, $month),
            ]),
            'counts' => $counts,
            'filters' => $filters,
            'months' => $this->months($month),
            'canCreate' => $user->can('create', Shipment::class),
            'canUpload' => $user->can('create', ReplenImport::class),
        ]);
    }

    public function show(Request $request, Shipment $shipment, ListShipmentFields $listFields): Response
    {
        Gate::authorize('view', $shipment);

        $user = $request->user();

        $shipment->load([
            'period', 'branch:id,name', 'overallStatus', 'pierStatus', 'warehouseStatus', 'shippingLine', 'trucker',
            'events', 'allocations.item.product', 'allocations.item.dr.sto.sourcePlant',
            'allocations.item.dr.sto.destination',
            'allocations.item.allocations.shipment:id,cv_ref',
        ]);

        return Inertia::render('shipments/show', [
            'shipment' => [
                'id' => $shipment->id,
                'version' => $shipment->version,
                'cvRef' => $shipment->cv_ref,
                'branch' => $shipment->branch?->name,
                'status' => $shipment->overallStatus?->name,
                'pierStatus' => $shipment->pierStatus?->name,
                'action' => $shipment->actionNeeded($user),
                'fields' => $listFields->handle($shipment),
                'editable' => $shipment->editableFields($user),
                'editableSto' => ChangeStoDetailRequest::editableFields($user),
                'stos' => $this->loadedStos($shipment->allocations),
                'events' => $shipment->events->map(fn (ShipmentEvent $event): array => [
                    'id' => $event->id,
                    'description' => $event->description,
                    'user' => $event->user_name,
                    'date' => $event->created_at->format('M j, Y g:i A'),
                ]),
            ],
            'history' => $this->history($shipment),
            'choices' => [
                'month' => $this->monthChoices((string) $shipment->period?->month),
                'shipping_line_id' => ShippingLine::choices(ShippingLine::query()),
                'trucker_id' => Trucker::choices(Trucker::query()),
                'warehouse_status_id' => WarehouseStatus::choices(WarehouseStatus::query()->orderBy('sort_order')),
                'shipment_mode' => array_map(
                    fn (string $mode): array => ['value' => $mode, 'label' => $mode, 'active' => true],
                    Shipment::MODES,
                ),
            ],
            'canManage' => $user->can('manage', $shipment),
        ]);
    }

    public function update(UpdateShipmentRequest $request, Shipment $shipment, UpdateShipment $updateShipment): RedirectResponse
    {
        $updateShipment->handle(
            $shipment,
            $request->integer('version'),
            $request->shipmentAttributes(),
            $request->validated('reason'),
            $request->user(),
        );

        return back();
    }

    public function destroy(Shipment $shipment, DeleteShipment $deleteShipment): RedirectResponse
    {
        Gate::authorize('manage', $shipment);

        $deleteShipment->handle($shipment);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Container deleted. Its STOs can be loaded again.')]);

        return to_route('shipments.index');
    }

    /**
     * The name of the trip's own month, when the list shows a later one.
     */
    private function carriedFrom(Shipment $shipment, ?string $month): ?string
    {
        $own = (string) $shipment->period?->month;

        return $month === null || $own === $month ? null : MonitoringPeriod::label($own);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function months(?string $selected): array
    {
        return [
            ...MonitoringPeriod::options($selected === null ? [] : [$selected]),
            ['value' => FilterShipmentsRequest::ALL_MONTHS, 'label' => __('All months')],
        ];
    }

    /**
     * @return list<array{value: string, label: string, active: bool}>
     */
    private function monthChoices(string $own): array
    {
        return array_map(
            fn (array $month): array => [...$month, 'active' => true],
            MonitoringPeriod::options([$own, now()->startOfMonth()->addMonth()->format('Y-m')]),
        );
    }

    /**
     * The loaded items by STO, in the order they were loaded.
     *
     * @param  Collection<int, ShipmentAllocation>  $allocations
     * @return list<array<string, mixed>>
     */
    private function loadedStos(Collection $allocations): array
    {
        return array_values($allocations
            ->groupBy(fn (ShipmentAllocation $allocation): int => $allocation->item->dr->sto_id)
            ->map(function (Collection $loaded): array {
                $sto = $loaded->first()->item->dr->sto;

                return [
                    'id' => $sto->id,
                    'number' => $sto->sto_number,
                    'version' => $sto->version,
                    'loadType' => $loaded->first()->load_type,
                    'sourcePlant' => $sto->sourcePlant?->name,
                    'destination' => $sto->destination?->name,
                    'fields' => $this->stoFields($sto),
                    'drs' => $loaded->pluck('item.dr')->unique('id')
                        ->map(fn (StoDr $dr): array => ['id' => $dr->id, 'number' => $dr->dr_number])
                        ->values(),
                    'otherContainers' => $loaded
                        ->flatMap(fn (ShipmentAllocation $allocation) => $allocation->item->allocations->pluck('shipment'))
                        ->reject(fn (Shipment $shipment): bool => $shipment->id === $loaded->first()->shipment_id)
                        ->unique('id')
                        ->map(fn (Shipment $shipment): array => ['id' => $shipment->id, 'cvRef' => $shipment->cv_ref])
                        ->values(),
                    'items' => $loaded->map(fn (ShipmentAllocation $allocation): array => [
                        'id' => $allocation->id,
                        'code' => $allocation->item->product?->item_code,
                        'description' => $allocation->item->product?->description,
                        'dr' => $allocation->item->dr->dr_number,
                        'weeksCover' => $allocation->item->weeks_cover,
                        'strRef' => $allocation->item->str_ref,
                        'loaded' => $allocation->quantity,
                        'quantity' => $allocation->item->quantity,
                        'remaining' => $allocation->item->quantity - (int) $allocation->item->allocations->sum('quantity'),
                    ])->values(),
                ];
            })
            ->all());
    }

    /**
     * @return array<string, array{value: string, text: string|null}>
     */
    private function stoFields(Sto $sto): array
    {
        $fields = [];

        foreach (['critical_rdd', 'source_area', 'plan_to_dispatch_transmittal', 'weeks_cover', 'str_ref'] as $field) {
            $value = $sto->getAttribute($field);
            $fields[$field] = ['value' => (string) $value, 'text' => $value];
        }

        foreach (['sto_date', 'transmittal_date'] as $field) {
            $date = $sto->getAttribute($field);
            $fields[$field] = ['value' => (string) $date?->format('Y-m-d'), 'text' => $date?->format('M j, Y')];
        }

        return $fields;
    }

    /**
     * The latest changes to this trip and to the STOs and DRs on it. What was
     * loaded is in its timeline.
     *
     * @return list<array<string, mixed>>
     */
    private function history(Shipment $shipment): array
    {
        $drs = $shipment->allocations->pluck('item.dr')->unique('id');

        return array_values(Activity::query()
            ->where(fn (Builder $query) => $query
                ->whereMorphedTo('subject', $shipment)
                ->orWhere(fn (Builder $query) => $query
                    ->where('subject_type', (new Sto)->getMorphClass())
                    ->whereIn('subject_id', $drs->pluck('sto_id')->unique()))
                ->orWhere(fn (Builder $query) => $query
                    ->where('subject_type', (new StoDr)->getMorphClass())
                    ->whereIn('subject_id', $drs->pluck('id'))))
            ->where('event', 'updated')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (Activity $entry): array => [
                'id' => $entry->id,
                'date' => $entry->created_at?->format('M j, Y g:i A'),
                'user' => $entry->causer_name,
                'branch' => $entry->causer_branch,
                'subject' => match ($entry->subject_type) {
                    (new Sto)->getMorphClass() => "STO {$entry->subject_label}",
                    (new StoDr)->getMorphClass() => $entry->subject_label,
                    default => null,
                },
                'changes' => $entry->fieldChanges(),
            ])
            ->all());
    }
}
