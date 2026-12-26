<?php

namespace App\Actions\Shipments;

use App\Enums\LoadType;
use App\Enums\WarehouseStatusCode;
use App\Events\ShipmentChanged;
use App\Models\MonitoringPeriod;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\Sto;
use App\Models\StoItem;
use App\Models\User;
use App\Models\WarehouseStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type LoadInput array{item_id: int, quantity: int}
 */
class LoadShipment
{
    public function __construct(
        private LockShipment $lockShipment,
        private HoldOpenMonth $holdOpenMonth,
        private SetShipmentStatus $setStatus,
        private RecordShipmentEvent $recordEvent,
    ) {}

    /**
     * Start a new trip with these items. A file can add many at once, so the
     * caller tells the open screens, with UpdateShipment::announce().
     *
     * @param  array<string, mixed>  $attributes  Includes the month, such as "2026-12".
     * @param  list<LoadInput>  $loads
     *
     * @throws ValidationException
     */
    public function create(array $attributes, array $loads, User $user): Shipment
    {
        $stoIds = $this->stoIds($loads);

        return DB::transaction(function () use ($attributes, $loads, $stoIds, $user): Shipment {
            $stos = $this->lockStos($stoIds);

            $shipment = new Shipment(Arr::except($attributes, 'month'));
            $shipment->monitoring_period_id = MonitoringPeriod::forMonth($attributes['month'])->id;
            $this->holdOpenMonth->handle($shipment->monitoring_period_id, 'month');
            $shipment->branch_id = $this->branchOf($stos);
            $shipment->warehouse_status_id = $attributes['warehouse_status_id'] ?? WarehouseStatus::query()
                ->where('code', WarehouseStatusCode::NewlyBooked)
                ->valueOrFail('id');
            $this->setStatus->handle($shipment);
            $shipment->save();

            $this->load($shipment, $loads, $stos, $user);

            return $shipment;
        });
    }

    /**
     * Load more items on an existing trip.
     *
     * @param  list<LoadInput>  $loads
     *
     * @throws ValidationException
     */
    public function add(Shipment $shipment, int $version, array $loads, User $user): void
    {
        $stoIds = $this->stoIds($loads);

        DB::transaction(function () use ($shipment, $version, $loads, $stoIds, $user): void {
            $shipment = $this->lockShipment->handle($shipment, $version);
            $this->holdOpenMonth->handle($shipment->monitoring_period_id, 'loads');
            $stos = $this->lockStos($stoIds);

            if ($this->branchOf($stos) !== $shipment->branch_id) {
                $this->rejectOtherBranch();
            }

            $shipment->save();
            $this->load($shipment, $loads, $stos, $user);

            broadcast(new ShipmentChanged($shipment))->toOthers();
        });
    }

    /**
     * Read before the transaction starts, so the first thing the transaction
     * sees is the locked, latest state.
     *
     * @param  list<LoadInput>  $loads
     * @return list<int>
     */
    private function stoIds(array $loads): array
    {
        return array_values(StoItem::query()
            ->join('sto_drs', 'sto_drs.id', '=', 'sto_items.sto_dr_id')
            ->whereIn('sto_items.id', array_column($loads, 'item_id'))
            ->distinct()
            ->pluck('sto_drs.sto_id')
            ->all());
    }

    /**
     * Every change to an STO or to what is loaded from it holds the STO first,
     * so two people cannot load the same quantity.
     *
     * @param  list<int>  $stoIds
     * @return Collection<int, Sto>
     */
    private function lockStos(array $stoIds): Collection
    {
        return Sto::query()->whereKey($stoIds)->orderBy('id')->lockForUpdate()->get()->load('destination');
    }

    /**
     * @param  Collection<int, Sto>  $stos
     */
    private function branchOf(Collection $stos): int
    {
        $branchIds = $stos->pluck('destination.branch_id')->unique();

        if ($branchIds->count() !== 1) {
            $this->rejectOtherBranch();
        }

        return $branchIds->sole();
    }

    private function rejectOtherBranch(): never
    {
        throw ValidationException::withMessages([
            'loads' => __('All STOs in one container must go to the same branch.'),
        ]);
    }

    /**
     * @param  list<LoadInput>  $loads
     * @param  Collection<int, Sto>  $stos
     */
    private function load(Shipment $shipment, array $loads, Collection $stos, User $user): void
    {
        $items = StoItem::query()
            ->whereKey(array_column($loads, 'item_id'))
            ->with('dr')
            ->withSum('allocations', 'quantity')
            ->get()
            ->keyBy('id');
        $existing = $shipment->allocations()->with('item.dr')->get()->keyBy('sto_item_id');

        $loadTypes = [];

        foreach ($existing as $allocation) {
            $loadTypes[$allocation->item->dr->sto_id] = $allocation->load_type;
        }

        $loaded = [];

        foreach ($loads as $index => ['item_id' => $itemId, 'quantity' => $quantity]) {
            $item = $items->get($itemId);
            $remaining = $item === null ? 0 : $item->quantity - (int) $item->getAttribute('allocations_sum_quantity');

            if ($quantity > $remaining) {
                throw ValidationException::withMessages([
                    "loads.{$index}.quantity" => __('Only :remaining is left to load.', ['remaining' => number_format($remaining)]),
                ]);
            }

            $sto = $stos->findOrFail($item->dr->sto_id);
            $loadTypes[$sto->id] ??= $loadTypes === [] ? LoadType::Primary : LoadType::CoLoad;

            $allocation = $existing->get($itemId) ?? new ShipmentAllocation([
                'shipment_id' => $shipment->id,
                'sto_item_id' => $itemId,
                'quantity' => 0,
                'load_type' => $loadTypes[$sto->id],
            ]);
            $allocation->quantity += $quantity;
            $allocation->save();

            $loaded[$sto->sto_number] = ($loaded[$sto->sto_number] ?? 0) + $quantity;
        }

        foreach ($loaded as $number => $quantity) {
            $this->recordEvent->handle($shipment, $user, __('Loaded STO :number, quantity :quantity', [
                'number' => $number,
                'quantity' => number_format($quantity),
            ]));
        }
    }
}
