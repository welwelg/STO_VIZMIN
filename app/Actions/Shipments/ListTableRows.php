<?php

namespace App\Actions\Shipments;

use App\Enums\LoadType;
use App\Enums\TableColumn;
use App\Http\Requests\FilterShipmentsRequest;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The rows of the full table: one for each item on a trip, and one for each
 * item that is not on a trip yet. The page and the Excel export use the same
 * rows, so they always agree.
 *
 * @phpstan-type TableFilters array{search: string, month: string, tab: string, plant: string, destination: string, line: string, pier: string, show: string, sort: string, direction: string}
 */
class ListTableRows
{
    /**
     * The rows in order, ready for values(). The order is always the same, so
     * reading it in parts never skips or repeats a row.
     *
     * @param  TableFilters  $filters
     * @return Builder<StoItem>
     */
    public function handle(array $filters, User $user): Builder
    {
        $firstOfTrip = "row_number() over (partition by shipment_allocations.shipment_id order by case when shipment_allocations.load_type = '".LoadType::Primary->value."' then 0 else 1 end, shipment_allocations.id)";

        return $this->matching($filters, $user)
            ->select(['sto_items.*', 'shipment_allocations.id as allocation_id'])
            ->selectRaw("case when shipment_allocations.id is not null and {$firstOfTrip} = 1 then 1 end as trip_count")
            ->with([
                'product', 'dr.sto.sourcePlant', 'dr.sto.destination', 'tableAllocation.shipment.shippingLine',
                'tableAllocation.shipment.trucker', 'tableAllocation.shipment.warehouseStatus',
                'tableAllocation.shipment.pierStatus', 'tableAllocation.shipment.shipmentMode',
            ])
            ->when($filters['sort'] !== '', fn (Builder $query) => $this->sort(
                $query,
                TableColumn::from($filters['sort']),
                $filters['direction'] === 'desc',
            ))
            ->orderByRaw('shipment_allocations.shipment_id is null')
            ->orderByDesc('shipment_allocations.shipment_id')
            ->orderBy('sto_items.sto_dr_id')
            ->orderBy('sto_items.line_number');
    }

    /**
     * @param  TableFilters  $filters
     * @return array{rows: int, trips: int, quantity: int}
     */
    public function totals(array $filters, User $user): array
    {
        $totals = $this->matching($filters, $user)
            ->toBase()
            ->selectRaw('count(*) as row_total, count(distinct shipment_allocations.shipment_id) as trip_total')
            ->selectRaw('sum(coalesce(shipment_allocations.quantity, sto_items.quantity)) as quantity_total')
            ->first();

        return [
            'rows' => (int) $totals?->row_total,
            'trips' => (int) $totals?->trip_total,
            'quantity' => (int) $totals?->quantity_total,
        ];
    }

    /**
     * The values of one row by TableColumn, with real dates and numbers.
     *
     * @param  list<TableColumn>  $columns
     * @return array<string, CarbonInterface|int|string|null>
     */
    public function values(StoItem $item, array $columns): array
    {
        $sto = $item->dr?->sto;
        $trip = $item->tableAllocation?->shipment;
        $value = fn (TableColumn $column): CarbonInterface|int|string|null => match ($column) {
            TableColumn::Item => $item->product?->item_code,
            TableColumn::Description => $item->product?->description,
            TableColumn::Sto => $sto?->sto_number,
            TableColumn::Dr => $item->dr?->dr_number,
            TableColumn::Quantity => $item->tableAllocation->quantity ?? $item->quantity,
            TableColumn::Plant => $sto?->sourcePlant?->label(),
            TableColumn::Destination => $sto?->destination?->name,
            TableColumn::Line => $trip?->shippingLine?->name,
            TableColumn::Cv => $trip?->cv_ref,
            // Once for each trip, so the column adds up to the number of trips.
            TableColumn::Trips => $item->getAttribute('trip_count') === null ? null : 1,
            TableColumn::Vessel => $trip?->vessel,
            TableColumn::Etd => $trip?->etd,
            TableColumn::Eta => $trip?->eta_port,
            TableColumn::LatestEtd => $trip?->latest_etd,
            TableColumn::LatestEta => $trip?->latest_eta_port,
            TableColumn::Atd => $trip?->atd,
            TableColumn::Ata => $trip?->ata_port,
            TableColumn::Discharged => $trip?->discharged_date,
            TableColumn::Pier => $trip?->pierStatus?->name,
            TableColumn::Trucker => $trip?->trucker?->name,
            TableColumn::Plate => $trip?->plate_number,
            TableColumn::Warehouse => $trip?->warehouseStatus?->name,
            TableColumn::CriticalRdd => $sto?->critical_rdd,
            TableColumn::Sd => $trip?->sd_ref,
            TableColumn::Schedule => $trip?->dispatch_schedule,
            TableColumn::Transmittal => $sto?->transmittal_date,
            TableColumn::StoDate => $sto?->sto_date,
            TableColumn::Booking => $trip?->booking_date,
            TableColumn::Dispatched => $trip?->date_dispatched,
            TableColumn::Mode => $trip?->shipmentMode?->name,
            TableColumn::Area => $sto?->source_area,
            TableColumn::Plan => $sto?->plan_to_dispatch_transmittal,
            TableColumn::WeeksCover => $item->weeks_cover ?? $sto?->weeks_cover,
            TableColumn::StrRef => $item->str_ref ?? $sto?->str_ref,
            TableColumn::BookingNo => $trip?->booking_no,
            TableColumn::Remarks => $trip?->remarks,
        };

        $values = [];

        foreach ($columns as $column) {
            $values[$column->value] = $value($column);
        }

        return $values;
    }

    /**
     * @param  TableFilters  $filters
     * @return Builder<StoItem>
     */
    private function matching(array $filters, User $user): Builder
    {
        $month = $filters['month'] === FilterShipmentsRequest::ALL_MONTHS ? null : $filters['month'];
        $trips = $this->trips($filters['show'], $month);

        $ofMonth = fn (): Builder => Sto::query()->select('id')
            ->where(fn (Builder $query) => $query->inMonth((string) $month)->orWhereNull('sto_date'));

        return StoItem::query()
            // Every row of a month is one of these. Without this list, the
            // database reads the items of all the months first.
            ->when($filters['show'] === '' && $month !== null, fn (Builder $query) => $query
                ->whereIn('sto_items.id', DB::query()->select('id')->fromSub(
                    ShipmentAllocation::query()->select('sto_item_id as id')
                        ->whereIn('shipment_id', Shipment::query()->inMonth((string) $month)->select('id'))
                        ->union(StoItem::query()->select('id')
                            ->whereIn('sto_dr_id', StoDr::query()->select('id')->whereIn('sto_id', $ofMonth()))
                            ->whereDoesntHave('allocations')),
                    'items_of_month',
                )))
            ->leftJoin('shipment_allocations', 'shipment_allocations.sto_item_id', '=', 'sto_items.id')
            ->whereHas('dr.sto', fn (Builder $query) => $query
                ->visibleTo($user)
                ->when($filters['plant'] !== '', fn (Builder $query) => $query->where('source_plant_id', $filters['plant']))
                ->when($filters['destination'] !== '', fn (Builder $query) => $query->where('destination_id', $filters['destination'])))
            ->where(fn (Builder $query) => $query
                ->when($trips !== null, fn (Builder $query) => $query->whereIn('shipment_allocations.shipment_id', $trips?->select('id')))
                ->when(in_array($filters['show'], ['', 'waiting'], true), fn (Builder $query) => $query
                    ->orWhere(fn (Builder $query) => $query
                        ->whereNull('shipment_allocations.id')
                        ->when($month !== null, fn (Builder $query) => $query
                            ->whereIn('sto_items.sto_dr_id', StoDr::query()->select('id')->whereIn('sto_id', $ofMonth()))))))
            ->when($filters['line'] !== '', fn (Builder $query) => $query
                ->whereIn('shipment_allocations.shipment_id', Shipment::query()->where('shipping_line_id', $filters['line'])->select('id')))
            ->when($filters['pier'] !== '', fn (Builder $query) => $query
                ->whereIn('shipment_allocations.shipment_id', Shipment::query()->where('pier_status_id', $filters['pier'])->select('id')))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->search($filters['search'])
                ->orWhereIn('shipment_allocations.shipment_id', Shipment::query()->searchDetails($filters['search'])->select('id'))));
    }

    /**
     * The trips to show, or null for only what is not on a trip yet.
     *
     * @return Builder<Shipment>|null
     */
    private function trips(string $show, ?string $month): ?Builder
    {
        return match ($show) {
            'waiting' => null,
            'carried' => Shipment::query()->carriedInto($month ?? now()->format('Y-m')),
            'month' => Shipment::query()->when($month !== null, fn (Builder $query) => $query->whereRelation('period', 'month', $month)),
            default => Shipment::query()->when($month !== null, fn (Builder $query) => $query->inMonth((string) $month)),
        };
    }

    /**
     * Sort by one column, with the blank ones last.
     *
     * @param  Builder<StoItem>  $query
     */
    private function sort(Builder $query, TableColumn $column, bool $isDescending): void
    {
        $value = $column->sortBy();

        $query
            ->join('sto_drs', 'sto_drs.id', '=', 'sto_items.sto_dr_id')
            ->join('stos', 'stos.id', '=', 'sto_drs.sto_id')
            ->join('products', 'products.id', '=', 'sto_items.product_id')
            ->join('source_plants', 'source_plants.id', '=', 'stos.source_plant_id')
            ->join('destinations', 'destinations.id', '=', 'stos.destination_id')
            ->leftJoin('shipments', 'shipments.id', '=', 'shipment_allocations.shipment_id')
            ->leftJoin('shipping_lines', 'shipping_lines.id', '=', 'shipments.shipping_line_id')
            ->leftJoin('truckers', 'truckers.id', '=', 'shipments.trucker_id')
            ->leftJoin('shipment_modes', 'shipment_modes.id', '=', 'shipments.shipment_mode_id')
            ->leftJoin('pier_statuses', 'pier_statuses.id', '=', 'shipments.pier_status_id')
            ->leftJoin('warehouse_statuses', 'warehouse_statuses.id', '=', 'shipments.warehouse_status_id')
            ->orderByRaw("{$value} is null")
            ->orderByRaw($isDescending ? "{$value} desc" : $value);
    }
}
