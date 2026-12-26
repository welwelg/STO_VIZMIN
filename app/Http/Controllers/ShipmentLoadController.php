<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\ChangeLoad;
use App\Actions\Shipments\LoadShipment;
use App\Actions\Shipments\UpdateShipment;
use App\Http\Requests\ChangeLoadRequest;
use App\Http\Requests\SaveLoadRequest;
use App\Models\MonitoringPeriod;
use App\Models\Shipment;
use App\Models\ShippingLine;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What is loaded on a trip. A new trip starts with its first items.
 */
class ShipmentLoadController extends Controller
{
    private const int MOST_STOS = 20;

    public function create(Request $request): Response
    {
        Gate::authorize('create', Shipment::class);

        $months = array_map(
            fn (int $offset): string => now()->startOfMonth()->addMonths($offset)->format('Y-m'),
            [-2, -1, 0, 1, 2],
        );

        return Inertia::render('shipments/load', [
            'shipment' => null,
            'today' => now()->format('Y-m-d'),
            'month' => MonitoringPeriod::working(),
            'months' => MonitoringPeriod::openOptions($months),
            'shippingLines' => ShippingLine::choices(ShippingLine::query()),
            ...$this->stosToLoad($request),
        ]);
    }

    public function store(SaveLoadRequest $request, LoadShipment $loadShipment, UpdateShipment $updateShipment): RedirectResponse
    {
        $shipment = $loadShipment->create($request->details(), $request->loads(), $request->user());
        $updateShipment->announce(collect([$shipment]));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Container added.')]);

        return to_route('shipments.show', $shipment);
    }

    public function edit(Request $request, Shipment $shipment): Response
    {
        Gate::authorize('manage', $shipment);

        return Inertia::render('shipments/load', [
            'shipment' => [
                'id' => $shipment->id,
                'cvRef' => $shipment->cv_ref,
                'version' => $shipment->version,
                'branch' => $shipment->branch?->name,
            ],
            ...$this->stosToLoad($request, $shipment),
        ]);
    }

    public function add(SaveLoadRequest $request, Shipment $shipment, LoadShipment $loadShipment): RedirectResponse
    {
        $loadShipment->add($shipment, $request->integer('version'), $request->loads(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Items loaded.')]);

        return to_route('shipments.show', $shipment);
    }

    public function update(ChangeLoadRequest $request, Shipment $shipment, ChangeLoad $changeLoad): RedirectResponse
    {
        $changeLoad->handle($shipment, $request->integer('version'), $request->quantities(), $request->user());

        return back();
    }

    /**
     * The first STOs that match and still have quantity left. For an existing
     * trip, only those that go to the same branch.
     *
     * @return array<string, mixed>
     */
    private function stosToLoad(Request $request, ?Shipment $shipment = null): array
    {
        $search = $request->string('search')->trim()->toString();

        /** @var User $user */
        $user = $request->user();

        $stos = Sto::query()
            ->visibleTo($user)
            ->when($shipment !== null, fn (Builder $query) => $query->whereRelation('destination', 'branch_id', $shipment?->branch_id))
            ->whereHas('items', fn (Builder $query) => $query
                ->notFullyLoaded()
                ->when($search !== '', fn (Builder $query) => $query->search($search)))
            ->with([
                'sourcePlant:id,name,code', 'destination:id,name',
                'drs.items' => fn ($query) => $query->with('product')->withSum('allocations', 'quantity'),
            ])
            ->orderByDesc('id')
            ->limit(self::MOST_STOS + 1)
            ->get();

        return [
            'search' => $search,
            'stos' => $stos->take(self::MOST_STOS)->map(fn (Sto $sto): array => [
                'id' => $sto->id,
                'number' => $sto->sto_number,
                'sourcePlant' => $sto->sourcePlant?->label(),
                'destination' => $sto->destination?->name,
                'items' => $sto->drs->flatMap(fn (StoDr $dr) => $dr->items->map(fn (StoItem $item): array => [
                    'id' => $item->id,
                    'dr' => $dr->dr_number,
                    'line' => $item->line_number,
                    'code' => $item->product?->item_code,
                    'description' => $item->product?->description,
                    'quantity' => $item->quantity,
                    'remaining' => $item->quantity - (int) $item->getAttribute('allocations_sum_quantity'),
                ])),
            ]),
            'hasMore' => $stos->count() > self::MOST_STOS,
        ];
    }
}
