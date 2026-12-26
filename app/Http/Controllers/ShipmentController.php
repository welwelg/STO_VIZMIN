<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\DeleteShipment;
use App\Actions\Shipments\ListShipmentChoices;
use App\Actions\Shipments\ListShipmentFields;
use App\Actions\Shipments\UpdateShipment;
use App\Actions\Stos\ListStoFields;
use App\Enums\MonthStatus;
use App\Enums\TripFigure;
use App\Http\Requests\ChangeStoDetailRequest;
use App\Http\Requests\FilterShipmentsRequest;
use App\Http\Requests\UpdateShipmentRequest;
use App\Models\Activity;
use App\Models\Destination;
use App\Models\MonitoringPeriod;
use App\Models\ReplenImport;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\ShipmentEvent;
use App\Models\SourcePlant;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ShipmentController extends Controller
{
    public function __construct(
        private ListShipmentFields $listFields,
        private ListShipmentChoices $listChoices,
        private ListStoFields $listStoFields,
    ) {}

    /**
     * List the containers of a month, newest first, with the STOs inside.
     */
    public function index(FilterShipmentsRequest $request): Response|RedirectResponse
    {
        Gate::authorize('viewAny', Shipment::class);

        $user = $request->user();
        $filters = $request->filters();
        $month = $request->month();
        $report = $request->report();

        $listed = fn (): Builder => $report['figure'] === ''
            ? Shipment::query()->visibleTo($user)->when($month !== null, fn (Builder $query) => $query->inMonth((string) $month))
            : $this->countedInReport($user, $month, $report);
        // Searched once, because each tab below counts the same trips again.
        $found = $filters['search'] === '' ? null : $listed()->search($filters['search'])->pluck('id');
        $matching = fn (): Builder => $listed()
            ->when($filters['plant'] !== '' || $filters['destination'] !== '', fn (Builder $query) => $query
                ->whereHas('allocations.item.dr.sto', fn (Builder $query) => $query
                    ->when($filters['plant'] !== '', fn (Builder $query) => $query->where('source_plant_id', $filters['plant']))
                    ->when($filters['destination'] !== '', fn (Builder $query) => $query->where('destination_id', $filters['destination']))))
            ->when($found !== null, fn (Builder $query) => $query->whereIntegerInRaw('shipments.id', $found ?? []));

        $tabs = [
            '' => $matching(),
            'action' => $matching()->needingAction($user),
        ];
        foreach (FilterShipmentsRequest::STOPS as $stop) {
            $tabs[$stop->value] = $matching()->inFigure($stop);
        }
        $counts = array_map(fn (Builder $query): int => $query->count(), $tabs);

        $monthStatus = MonitoringPeriod::statusOf($month ?? now()->format('Y-m'));

        $shipments = $tabs[$filters['tab']]
            ->with(['period', 'overallStatus', 'allocations.item.dr.sto:id,sto_number,source_plant_id,destination_id', 'allocations.item.dr.sto.sourcePlant:id,code,name', 'allocations.item.dr.sto.destination:id,name'])
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        if ($shipments->currentPage() > $shipments->lastPage()) {
            return redirect($shipments->url($shipments->lastPage()));
        }

        $toReview = Shipment::query()->whereKey($shipments->pluck('id'))->withCvToReview($user)->pluck('id');

        return Inertia::render('shipments/index', [
            'shipments' => $shipments->through(fn (Shipment $shipment): array => [
                'id' => $shipment->id,
                'cvRef' => $shipment->cv_ref,
                'vessel' => $shipment->vessel,
                'stos' => $shipment->allocations->groupBy('item.dr.sto_id')
                    ->map(fn (Collection $loaded): array => [
                        'number' => $loaded->first()?->item->dr->sto->sto_number,
                        'plant' => $loaded->first()?->item->dr->sto->sourcePlant->label(),
                        'destination' => $loaded->first()?->item->dr->sto->destination->name,
                        'drs' => $loaded->pluck('item.dr')->unique('id')->pluck('dr_number'),
                    ])->values(),
                'status' => $shipment->overallStatus?->name,
                'statusCode' => $shipment->overallStatus?->code,
                'action' => $shipment->actionNeeded($user),
                'cvToReview' => $toReview->contains($shipment->id),
                'carriedFrom' => $this->carriedFrom($shipment, $month),
            ]),
            'counts' => $counts,
            'filters' => [...$filters, ...$report],
            'report' => $report['figure'] === '' ? null : $this->describeReport($user, $month, $report, $listed()),
            'months' => $this->months($month),
            'period' => $month === null ? null : [
                'month' => $month,
                'label' => MonitoringPeriod::label($month),
                'status' => $monthStatus->label(),
                'isClosed' => $monthStatus === MonthStatus::Closed,
                'canClose' => $monthStatus !== MonthStatus::Upcoming && $user->can('close', MonitoringPeriod::class),
            ],
            'plants' => SourcePlant::choices(SourcePlant::query()),
            'destinations' => Destination::choices(Destination::query()->visibleTo($user)),
            'canCreate' => $user->can('create', Shipment::class),
            'canUpload' => $user->can('create', ReplenImport::class),
        ]);
    }

    public function show(Request $request, Shipment $shipment): Response
    {
        Gate::authorize('view', $shipment);

        $user = $request->user();

        $shipment->load([
            'period', 'branch:id,name', 'overallStatus', 'pierStatus', 'warehouseStatus', 'shippingLine', 'trucker', 'shipmentMode',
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
                'fields' => Arr::except($this->listFields->handle($shipment, $user), Shipment::DISPATCH_PLAN_ONLY),
                'editable' => array_values(array_diff($shipment->editableFields($user), Shipment::DISPATCH_PLAN_ONLY)),
                'editableSto' => ChangeStoDetailRequest::editableFields($user),
                'stos' => $this->loadedStos($shipment->allocations),
                'events' => $shipment->events->map(fn (ShipmentEvent $event): array => [
                    'id' => $event->id,
                    'description' => $event->description,
                    'user' => $event->user_name,
                    'date' => $event->created_at->format('M j, Y g:i A'),
                ]),
            ],
            'sameCv' => $this->sameCv($shipment, $user),
            'history' => $this->history($shipment, $user),
            'choices' => $this->listChoices->handle(),
            'canManage' => $user->can('manage', $shipment),
            'canReviewCv' => $user->can('reviewCv', $shipment),
            'isLocked' => $shipment->isLockedFor($user),
            'isMonthClosed' => $shipment->isInClosedMonth(),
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
     * The other containers of the month with the same CV Ref., to review.
     *
     * @return array{toReview: bool, month: string, containers: list<array<string, mixed>>}|null
     */
    private function sameCv(Shipment $shipment, User $user): ?array
    {
        if ($shipment->cv_ref_clean === null || Shipment::isBranchView($user)) {
            return null;
        }

        $others = Shipment::query()
            ->visibleTo($user)
            ->withSameCvAs($shipment)
            ->whereKeyNot($shipment->id)
            ->with(['overallStatus', 'allocations.item.dr.sto:id,sto_number'])
            ->orderBy('id')
            ->get();

        return $others->isEmpty() ? null : [
            'toReview' => $others->push($shipment)->contains('cv_approved_at', null),
            'month' => MonitoringPeriod::label((string) $shipment->period?->month),
            'containers' => array_values($others->except([$shipment->id])->map(fn (Shipment $other): array => [
                'id' => $other->id,
                'status' => $other->overallStatus?->name,
                'stos' => $other->allocations->pluck('item.dr.sto.sto_number')->unique()->values(),
            ])->all()),
        ];
    }

    /**
     * The trips behind one number of the dashboard. They stay in their own
     * month there, unlike in the normal list.
     *
     * @param  array{figure: string, plants: list<int>, destinations: list<int>}  $report
     * @return Builder<Shipment>
     */
    private function countedInReport(User $user, ?string $month, array $report): Builder
    {
        $query = Shipment::query()->visibleTo($user);

        if ($report['figure'] === FilterShipmentsRequest::CARRIED_OVER) {
            return $query->carriedInto($month ?? now()->format('Y-m'));
        }

        return $query
            ->when($month !== null, fn (Builder $query) => $query->whereRelation('period', 'month', $month))
            ->inFigure(TripFigure::from($report['figure']))
            ->countedUnder($report['plants'], $report['destinations']);
    }

    /**
     * What the opened number is, with its total to compare.
     *
     * @param  array{figure: string, plants: list<int>, destinations: list<int>}  $report
     * @param  Builder<Shipment>  $trips
     * @return array{figure: string, plants: string, destinations: string, trips: int, quantity: int}
     */
    private function describeReport(User $user, ?string $month, array $report, Builder $trips): array
    {
        return [
            'figure' => $report['figure'] === FilterShipmentsRequest::CARRIED_OVER
                ? __('Carried over into :month', ['month' => MonitoringPeriod::label($month ?? now()->format('Y-m'))])
                : TripFigure::from($report['figure'])->label(),
            'plants' => SourcePlant::query()->whereKey($report['plants'])->orderBy('id')->get()->map(fn (SourcePlant $plant): string => $plant->label())->implode(', '),
            'destinations' => Destination::query()->visibleTo($user)->whereKey($report['destinations'])->orderBy('name')->pluck('name')->implode(', '),
            'trips' => $trips->count(),
            'quantity' => (int) ShipmentAllocation::query()->whereIn('shipment_id', $trips->select('id'))->sum('quantity'),
        ];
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
                    'sourcePlant' => $sto->sourcePlant?->label(),
                    'destination' => $sto->destination?->name,
                    'fields' => $this->listStoFields->handle($sto, $loaded->pluck('item')),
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
     * The latest changes to this trip and to the STOs and DRs on it. What was
     * loaded is in its timeline.
     *
     * @return list<array<string, mixed>>
     */
    private function history(Shipment $shipment, User $user): array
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
                'changes' => $entry->fieldChanges([...Shipment::hiddenFields($user), ...Shipment::DISPATCH_PLAN_ONLY]),
            ])
            ->where('changes', '!=', [])
            ->all());
    }
}
