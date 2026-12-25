<?php

namespace App\Actions\Stos;

use App\Models\Destination;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type ItemInput array{id?: int|null, product_id: int, quantity: int, weeks_cover?: string|null, str_ref?: string|null}
 * @phpstan-type DrInput array{id?: int|null, dr_number?: string|null, items: list<ItemInput>}
 */
class SaveSto
{
    /**
     * Create or update an STO with exactly these DRs and items.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<DrInput>|null  $drs  Null leaves the DRs and items as they are.
     * @param  int|null  $version  The version the user was editing.
     *
     * @throws ValidationException
     */
    public function handle(Sto $sto, array $attributes, ?array $drs, ?int $version = null): Sto
    {
        return DB::transaction(function () use ($sto, $attributes, $drs, $version): Sto {
            if ($sto->exists) {
                $this->stopStaleSave($sto, $version);
                $sto->version = $version + 1;
            }

            $sto->fill($attributes);
            $this->keepBranchOfLoadedSto($sto);
            $sto->save();

            if ($drs !== null) {
                $this->saveDrs($sto, $drs);
            }

            return $sto;
        });
    }

    /**
     * Saving replaces every line, so an old form would undo someone's work.
     */
    private function stopStaleSave(Sto $sto, ?int $version): void
    {
        $current = Sto::query()->whereKey($sto->getKey())->lockForUpdate()->value('version');

        if ($current !== $version) {
            throw ValidationException::withMessages([
                'version' => __('Someone else changed this STO while you were editing it, so your changes were not saved.'),
            ]);
        }
    }

    /**
     * A container only holds STOs of one branch, so a loaded STO stays there.
     */
    private function keepBranchOfLoadedSto(Sto $sto): void
    {
        if (! $sto->exists || ! $sto->isDirty('destination_id') || $sto->allocations()->doesntExist()) {
            return;
        }

        $branches = Destination::query()
            ->whereKey([$sto->destination_id, $sto->getOriginal('destination_id')])
            ->distinct()
            ->count('branch_id');

        if ($branches > 1) {
            throw ValidationException::withMessages([
                'destination_id' => __('This STO is already in a container of another branch. Take it off the container first.'),
            ]);
        }
    }

    /**
     * @param  list<DrInput>  $drs
     */
    private function saveDrs(Sto $sto, array $drs): void
    {
        $existing = $sto->drs()->with(['items' => fn ($query) => $query->withSum('allocations', 'quantity')])->get()->each(fn (StoDr $dr) => $dr->setRelation('sto', $sto));

        $existing->except(array_filter(array_column($drs, 'id')))->each(function (StoDr $dr): void {
            $this->deleteItems($dr, $dr->items->modelKeys());
            $dr->delete();
        });

        // Free the numbers first, so two DRs of one STO can trade theirs.
        StoDr::query()->whereBelongsTo($sto)->update(['dr_number' => null]);

        foreach ($drs as $index => $input) {
            $dr = isset($input['id'])
                ? $existing->findOrFail($input['id'])
                : $sto->drs()->make()->setRelation('sto', $sto);

            $this->saveDrNumber($dr, $input['dr_number'] ?? null);
            $this->saveItems($dr, $input['items'], "drs.{$index}.items");
        }
    }

    private function saveDrNumber(StoDr $dr, ?string $number): void
    {
        $dr->dr_number = $number;

        if ($dr->isDirty() || ! $dr->exists) {
            $dr->save();
        } elseif ($number !== null) {
            // Unchanged for the user, so put it back without a history entry.
            StoDr::query()->whereKey($dr->getKey())->toBase()->update(['dr_number' => $number]);
        }
    }

    /**
     * @param  list<ItemInput>  $items
     */
    private function saveItems(StoDr $dr, array $items, string $errorPath): void
    {
        $existing = $dr->items->keyBy('id');
        $kept = array_filter(array_column($items, 'id'));
        $nextLine = (int) $existing->max('line_number') + 1;

        $this->deleteItems($dr, array_values(array_diff($existing->modelKeys(), $kept)));

        foreach ($items as $index => $input) {
            $item = isset($input['id'])
                ? $existing->findOrFail($input['id'])
                : $dr->items()->make(['line_number' => $nextLine++]);

            $loaded = (int) $item->getAttribute('allocations_sum_quantity');

            if ($input['quantity'] < $loaded) {
                throw ValidationException::withMessages([
                    "{$errorPath}.{$index}.quantity" => __(':loaded is already loaded in containers.', ['loaded' => number_format($loaded)]),
                ]);
            }

            $item->setRelation('dr', $dr)
                ->fill(Arr::only($input, ['product_id', 'quantity', 'weeks_cover', 'str_ref']))
                ->save();
        }
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function deleteItems(StoDr $dr, array $ids): void
    {
        $items = $dr->items->only($ids);

        if ($items->sum('allocations_sum_quantity') > 0) {
            throw ValidationException::withMessages([
                'drs' => __('An item you removed is already loaded in a container. Take it off the container first.'),
            ]);
        }

        $items->each(fn (StoItem $item) => $item->setRelation('dr', $dr)->delete());
    }
}
