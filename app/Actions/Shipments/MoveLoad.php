<?php

namespace App\Actions\Shipments;

use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\StoItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sets how much of some items is on one trip, and takes what is missing from
 * where it is now. The rules for quantities and branches are those of
 * LoadShipment and ChangeLoad.
 *
 * The caller holds the trips and STOs, so their versions are the latest.
 */
class MoveLoad
{
    public function __construct(
        private LoadShipment $loadShipment,
        private ChangeLoad $changeLoad,
        private DeleteShipment $deleteShipment,
    ) {}

    /**
     * @param  Shipment|null  $target  Null starts a new trip.
     * @param  array<int, int>  $quantities  How much of each item is on the trip in the end, by item ID.
     * @param  int|null  $source  The only trip with a CV that this may take items from.
     * @param  string  $month  Of a new trip, such as "2026-12".
     *
     * @throws ValidationException
     */
    public function handle(?Shipment $target, array $quantities, ?int $source, string $month, User $user): Shipment
    {
        return DB::transaction(function () use ($target, $quantities, $source, $month, $user): Shipment {
            if (array_sum($quantities) === 0) {
                $this->stop(__('Enter the quantity of at least one item.'));
            }

            $items = StoItem::query()->whereKey(array_keys($quantities))->with('allocations.shipment')->get();
            $loads = [];
            $lower = [];
            $taken = [];

            foreach ($items as $item) {
                $here = $item->allocations->firstWhere('shipment_id', $target?->id);
                $missing = $quantities[$item->id] - ($here->quantity ?? 0);

                if ($missing > 0) {
                    $loads[] = ['item_id' => $item->id, 'quantity' => $missing];
                    $taken += $this->takeFromOthers($item, $target, $source, $missing);
                } elseif ($missing < 0 && $here !== null) {
                    $lower[$here->id] = $quantities[$item->id];
                }
            }

            if ($target !== null && $loads + $lower !== []) {
                $this->keepDelivered($target, $user);
            }

            $this->lowerOthers($taken, $user);

            if ($target === null) {
                return $this->withItemErrors($loads, fn (): Shipment => $this->loadShipment->create(['month' => $month], $loads, $user));
            }

            if ($loads !== []) {
                $this->withItemErrors($loads, fn () => $this->loadShipment->add($target, $this->versionOf($target), $loads, $user));
            }

            if ($lower !== []) {
                $this->changeLoad->handle($target, $this->versionOf($target), $lower, $user);
            }

            return $target->refresh();
        });
    }

    /**
     * What is not loaded yet comes first. Then a container without a CV,
     * because it is the one being divided. A container with a CV has its final
     * load, so it only gives something up when it is the source. With two
     * containers to take from, the user must lower one of them first.
     *
     * @return array<int, int> The new quantity of each allocation.
     */
    private function takeFromOthers(StoItem $item, ?Shipment $target, ?int $source, int $missing): array
    {
        $others = $item->allocations->reject(fn (ShipmentAllocation $load): bool => $load->shipment_id === $target?->id);
        $missing -= $item->quantity - $item->allocations->sum('quantity');
        $taken = [];

        $take = function (Collection $loads) use (&$missing, &$taken): void {
            $load = $loads->count() === 1 ? $loads->first() : null;

            if ($load instanceof ShipmentAllocation && $missing > 0) {
                $quantity = min($missing, $load->quantity);
                $taken[$load->id] = $load->quantity - $quantity;
                $missing -= $quantity;
            }
        };

        $take($others->filter(fn (ShipmentAllocation $load): bool => $load->shipment?->cv_ref_clean === null));
        $take($others->filter(fn (ShipmentAllocation $load): bool => $load->shipment?->cv_ref_clean !== null && $load->shipment_id === $source));

        return $taken;
    }

    /**
     * @param  array<int, int>  $quantities  By allocation ID.
     */
    private function lowerOthers(array $quantities, User $user): void
    {
        $sources = Shipment::query()
            ->whereHas('allocations', fn ($query) => $query->whereKey(array_keys($quantities)))
            ->with('allocations')
            ->orderBy('id')
            ->get();

        foreach ($sources as $source) {
            $this->keepDelivered($source, $user);
            $lower = array_intersect_key($quantities, array_flip($source->allocations->modelKeys()));

            if (array_sum($lower) > 0 || count($lower) < $source->allocations->count()) {
                $this->changeLoad->handle($source, $source->version, $lower, $user);

                continue;
            }

            if ($source->date_dispatched !== null) {
                $this->stop(__('Container :trip already left the warehouse, so not everything can be taken off it.', ['trip' => $source->id]));
            }

            // A container needs at least one item, so an empty one goes away.
            $this->deleteShipment->handle($source);
        }
    }

    /**
     * The pages do not let this user change the load of a delivered trip, so
     * the answer to a SAP row does not either.
     */
    private function keepDelivered(Shipment $shipment, User $user): void
    {
        if ($shipment->isLockedFor($user)) {
            $this->stop(__('Container :trip is already delivered, so you cannot change what is loaded on it.', ['trip' => $shipment->id]));
        }
    }

    private function versionOf(Shipment $shipment): int
    {
        return (int) Shipment::query()->whereKey($shipment->id)->value('version');
    }

    /**
     * Show the message at the item, and not at its position in the list.
     *
     * @template T
     *
     * @param  list<array{item_id: int, quantity: int}>  $loads
     * @param  callable(): T  $callback
     * @return T
     */
    private function withItemErrors(array $loads, callable $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            $errors = [];

            foreach ($exception->errors() as $key => $messages) {
                $isItem = preg_match('/^loads\.(\d+)\.quantity$/', $key, $found) === 1;
                $errors[match (true) {
                    $isItem => "quantities.{$loads[(int) $found[1]]['item_id']}",
                    $key === 'month' => 'month',
                    default => 'quantities',
                }] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }
    }

    private function stop(string $message): never
    {
        throw ValidationException::withMessages(['quantities' => $message]);
    }
}
