<?php

namespace App\Http\Controllers;

use App\Http\Requests\FilterShipmentsRequest;
use App\Models\Destination;
use App\Models\MonitoringPeriod;
use App\Models\PierStatus;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\ShippingLine;
use App\Models\StoItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The 35 columns of the Excel file, one row for each item on a trip. Items that
 * are not on a trip yet come last. The table is read-only.
 */
class ShipmentTableController extends Controller
{
    public function __invoke(FilterShipmentsRequest $request): Response
    {
        Gate::authorize('viewAny', Shipment::class);

        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();
        $month = $request->month();

        $items = StoItem::query()
            ->leftJoin('shipment_allocations', 'shipment_allocations.sto_item_id', '=', 'sto_items.id')
            ->select(['sto_items.*', 'shipment_allocations.id as allocation_id'])
            ->whereHas('dr.sto', fn (Builder $query) => $query
                ->visibleTo($user)
                ->when($filters['destination'] !== '', fn (Builder $query) => $query->where('destination_id', $filters['destination'])))
            ->when($month !== null, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereIn('shipment_allocations.shipment_id', Shipment::query()->inMonth((string) $month)->select('id'))
                ->orWhere(fn (Builder $query) => $query
                    ->whereNull('shipment_allocations.id')
                    ->whereHas('dr.sto', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                        ->inMonth((string) $month)
                        ->orWhereNull('sto_date'))))))
            ->when($filters['line'] !== '', fn (Builder $query) => $query
                ->whereIn('shipment_allocations.shipment_id', Shipment::query()->where('shipping_line_id', $filters['line'])->select('id')))
            ->when($filters['pier'] !== '', fn (Builder $query) => $query
                ->whereIn('shipment_allocations.shipment_id', Shipment::query()->where('pier_status_id', $filters['pier'])->select('id')))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->search($filters['search'])
                ->orWhereIn('shipment_allocations.shipment_id', Shipment::query()->searchDetails($filters['search'])->select('id'))))
            ->with(['product', 'dr.sto.sourcePlant', 'dr.sto.destination'])
            ->orderByRaw('shipment_allocations.shipment_id is null')
            ->orderByDesc('shipment_allocations.shipment_id')
            ->orderBy('sto_items.sto_dr_id')
            ->orderBy('sto_items.line_number')
            ->paginate(50)
            ->withQueryString();

        $allocations = ShipmentAllocation::query()
            ->with(['shipment.shippingLine', 'shipment.trucker', 'shipment.warehouseStatus', 'shipment.pierStatus'])
            ->findMany($items->getCollection()->pluck('allocation_id')->filter())
            ->keyBy('id');

        return Inertia::render('shipments/table', [
            'rows' => $items->through(fn (StoItem $item): array => $this->row(
                $item,
                $allocations->get($item->getAttribute('allocation_id')),
            )),
            'filters' => $filters,
            'months' => [
                ...MonitoringPeriod::options($month === null ? [] : [$month]),
                ['value' => FilterShipmentsRequest::ALL_MONTHS, 'label' => __('All months')],
            ],
            'destinations' => Destination::choices(Destination::query()->visibleTo($user)),
            'shippingLines' => ShippingLine::choices(ShippingLine::query()),
            'pierStatuses' => PierStatus::choices(PierStatus::query()->orderBy('sort_order')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(StoItem $item, ?ShipmentAllocation $allocation): array
    {
        $sto = $item->dr?->sto;
        $trip = $allocation?->shipment;
        $date = fn (?CarbonInterface $date): ?string => $date?->format('M j, Y');

        return [
            'key' => "{$item->id}-{$allocation?->id}",
            'shipmentId' => $trip?->id,
            'stoId' => $sto?->id,
            'values' => [
                'item' => $item->product?->item_code,
                'description' => $item->product?->description,
                'sto' => $sto?->sto_number,
                'dr' => $item->dr?->dr_number,
                'quantity' => number_format($allocation === null ? $item->quantity : $allocation->quantity),
                'plant' => $sto?->sourcePlant?->name,
                'destination' => $sto?->destination?->name,
                'line' => $trip?->shippingLine?->name,
                'cv' => $trip?->cv_ref,
                'vessel' => $trip?->vessel,
                'etd' => $date($trip?->etd),
                'eta' => $date($trip?->eta_port),
                'latestEtd' => $date($trip?->latest_etd),
                'latestEta' => $date($trip?->latest_eta_port),
                'atd' => $date($trip?->atd),
                'ata' => $date($trip?->ata_port),
                'discharged' => $date($trip?->discharged_date),
                'pier' => $trip?->pierStatus?->name,
                'trucker' => $trip?->trucker?->name,
                'plate' => $trip?->plate_number,
                'warehouse' => $trip?->warehouseStatus?->name,
                'rdd' => $sto?->critical_rdd,
                'sd' => $trip?->sd_ref,
                'schedule' => $date($trip?->dispatch_schedule),
                'transmittal' => $date($sto?->transmittal_date),
                'stoDate' => $date($sto?->sto_date),
                'booking' => $date($trip?->booking_date),
                'dispatched' => $date($trip?->date_dispatched),
                'mode' => $trip?->shipment_mode,
                'area' => $sto?->source_area,
                'plan' => $sto?->plan_to_dispatch_transmittal,
                'weeks' => $item->weeks_cover ?? $sto?->weeks_cover,
                'str' => $item->str_ref ?? $sto?->str_ref,
                'bookingNo' => $trip?->booking_no,
            ],
        ];
    }
}
