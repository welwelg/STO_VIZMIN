<?php

namespace App\Actions\Shipments;

use App\Enums\LoadType;
use App\Events\ShipmentChanged;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\Sto;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeLoad
{
    public function __construct(
        private LockShipment $lockShipment,
        private HoldOpenMonth $holdOpenMonth,
        private RecordShipmentEvent $recordEvent,
    ) {}

    /**
     * Change how much of the loaded items is on this trip. Zero takes an item
     * off the trip, so it can be loaded on another one.
     *
     * @param  array<int, int>  $quantities  By allocation ID.
     *
     * @throws ValidationException
     */
    public function handle(Shipment $shipment, int $version, array $quantities, User $user): void
    {
        $stoIds = $shipment->allocations()->with('item.dr')->get()->pluck('item.dr.sto_id')->unique();

        DB::transaction(function () use ($shipment, $version, $quantities, $stoIds, $user): void {
            $shipment = $this->lockShipment->handle($shipment, $version);
            $this->holdOpenMonth->handle($shipment->monitoring_period_id, 'quantities');
            Sto::query()->whereKey($stoIds)->orderBy('id')->lockForUpdate()->get();

            $allocations = $shipment->allocations()
                ->with(['item' => fn ($query) => $query->withSum('allocations', 'quantity'), 'item.dr.sto', 'item.product'])
                ->get()
                ->each(fn (ShipmentAllocation $allocation) => $allocation->setRelation('shipment', $shipment));

            foreach ($quantities as $id => $quantity) {
                $this->change($allocations->findOrFail($id), $quantity, $user);
            }

            $this->keepOnePrimary($allocations->filter(fn (ShipmentAllocation $allocation): bool => $allocation->exists));
            $shipment->save();

            broadcast(new ShipmentChanged($shipment))->toOthers();
        });
    }

    private function change(ShipmentAllocation $allocation, int $quantity, User $user): void
    {
        $item = $allocation->item;
        $most = $item->quantity - (int) $item->getAttribute('allocations_sum_quantity') + $allocation->quantity;

        if ($quantity > $most) {
            throw ValidationException::withMessages([
                "quantities.{$allocation->id}" => __('At most :most can be loaded here.', ['most' => number_format($most)]),
            ]);
        }

        if ($quantity === $allocation->quantity) {
            return;
        }

        $values = [
            'item' => $item->product->item_code,
            'number' => $item->dr->sto->sto_number,
            'old' => number_format($allocation->quantity),
            'new' => number_format($quantity),
        ];

        if ($quantity === 0) {
            $allocation->delete();
            $this->recordEvent->handle($allocation->shipment, $user, __('Removed item :item of STO :number, quantity :old', $values));

            return;
        }

        $allocation->update(['quantity' => $quantity]);
        $this->recordEvent->handle($allocation->shipment, $user, __('Item :item of STO :number changed from :old to :new', $values));
    }

    /**
     * When the primary STO is taken off, the one loaded next becomes primary.
     *
     * @param  Collection<int, ShipmentAllocation>  $allocations
     */
    private function keepOnePrimary(Collection $allocations): void
    {
        if ($allocations->isEmpty()) {
            throw ValidationException::withMessages([
                'quantities' => __('A container needs at least one item. Delete the container instead.'),
            ]);
        }

        if ($allocations->contains('load_type', LoadType::Primary)) {
            return;
        }

        $next = $allocations->first()->item->dr->sto_id;

        $allocations
            ->filter(fn (ShipmentAllocation $allocation): bool => $allocation->item->dr->sto_id === $next)
            ->each(fn (ShipmentAllocation $allocation) => $allocation->update(['load_type' => LoadType::Primary]));
    }
}
