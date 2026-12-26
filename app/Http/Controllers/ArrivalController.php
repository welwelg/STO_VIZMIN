<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\ListShipmentFields;
use App\Http\Requests\FilterArrivalsRequest;
use App\Models\Destination;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The trips that wait for a date of the branch. The date is saved by
 * ShipmentController::update(), with the same rules as on the other pages.
 */
class ArrivalController extends Controller
{
    /**
     * What helps the branch to recognize the trip and check the date.
     */
    private const array SHOWN_FIELDS = ['vessel', 'eta_port', 'latest_eta_port', 'atd', ...Shipment::ARRIVAL_FIELDS];

    public function __construct(private ListShipmentFields $listFields) {}

    public function __invoke(FilterArrivalsRequest $request): Response|RedirectResponse
    {
        Gate::authorize('enterArrivals', Shipment::class);

        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();

        $matching = fn (?string $field = null): Builder => Shipment::query()
            ->visibleTo($user)
            ->waitingForArrival($field)
            ->when($filters['destination'] !== '', fn (Builder $query) => $query
                ->whereHas('allocations.item.dr.sto', fn (Builder $query) => $query->where('destination_id', $filters['destination'])))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->search($filters['search']));

        $counts = ['' => $matching()->count()];

        foreach (Shipment::ARRIVAL_FIELDS as $field) {
            $counts[$field] = $matching($field)->count();
        }

        // Trips that are due first come first. Those without an ETA come last.
        $trips = $matching($filters['tab'] === '' ? null : $filters['tab'])
            ->with([
                'period', 'overallStatus', 'warehouseStatus', 'shippingLine', 'trucker', 'shipmentMode', 'branch:id,name',
                'allocations.item.dr.sto.destination',
            ])
            ->orderByRaw('coalesce(latest_eta_port, eta_port) is null')
            ->orderByRaw('coalesce(latest_eta_port, eta_port)')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        if ($trips->currentPage() > $trips->lastPage()) {
            return redirect($trips->url($trips->lastPage()));
        }

        return Inertia::render('arrivals/index', [
            'trips' => $trips->through(fn (Shipment $shipment): array => $this->trip($shipment)),
            'counts' => $counts,
            'filters' => $filters,
            'destinations' => Destination::choices(Destination::query()->visibleTo($user)),
            'today' => today()->toDateString(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function trip(Shipment $shipment): array
    {
        $stos = $shipment->allocations->pluck('item.dr.sto')->unique('id');

        return [
            'id' => $shipment->id,
            'version' => $shipment->version,
            'cvRef' => $shipment->cv_ref,
            'status' => $shipment->overallStatus?->name,
            'statusCode' => $shipment->overallStatus?->code,
            'branch' => $shipment->branch?->name,
            'destinations' => $stos->pluck('destination.name')->unique()->values(),
            'stos' => $stos->pluck('sto_number')->values(),
            'fields' => Arr::only($this->listFields->handle($shipment), self::SHOWN_FIELDS),
            'next' => $shipment->nextArrivalField(),
        ];
    }
}
