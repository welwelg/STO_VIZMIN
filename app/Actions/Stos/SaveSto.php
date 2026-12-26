<?php

namespace App\Actions\Stos;

use App\Models\Destination;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use Illuminate\Database\Eloquent\Collection;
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
     * An item can be sent under another DR than its own, which moves it there
     * with everything that is loaded from it.
     *
     * @param  list<DrInput>  $drs
     */
    private function saveDrs(Sto $sto, array $drs): void
    {
        $existing = $sto->drs()->get()->each(fn (StoDr $dr) => $dr->setRelation('sto', $sto));
        $items = StoItem::query()
            ->whereIn('sto_dr_id', $existing->modelKeys())
            ->withSum('allocations', 'quantity')
            ->get()
            ->each(fn (StoItem $item) => $item->setRelation('dr', $existing->find($item->sto_dr_id)));

        $this->deleteItems($items->except(array_filter(array_column(array_merge(...array_column($drs, 'items')), 'id'))));

        // Free the numbers first, so two DRs of one STO can trade theirs.
        StoDr::query()
            ->whereBelongsTo($sto)
            ->whereIn('dr_number', array_filter(array_column($drs, 'dr_number')))
            ->update(['dr_number' => null]);

        // All DRs before the items, so the history of a moved item has their numbers.
        $saved = array_map(fn (array $input): StoDr => $this->saveDr($sto, $existing, $input), $drs);

        foreach ($drs as $index => $input) {
            $this->saveItems($saved[$index], $items, $input['items'], "drs.{$index}.items");
        }

        // Last, because their items can have moved to another DR.
        $existing->except(array_filter(array_column($drs, 'id')))->each(fn (StoDr $dr) => $dr->delete());
    }

    /**
     * @param  Collection<int, StoDr>  $existing
     * @param  DrInput  $input
     */
    private function saveDr(Sto $sto, Collection $existing, array $input): StoDr
    {
        $dr = isset($input['id'])
            ? $existing->findOrFail($input['id'])
            : $sto->drs()->make()->setRelation('sto', $sto);

        $this->saveDrNumber($dr, $input['dr_number'] ?? null);

        return $dr;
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
     * @param  Collection<int, StoItem>  $existing  Those of every DR of the STO.
     * @param  list<ItemInput>  $items
     */
    private function saveItems(StoDr $dr, Collection $existing, array $items, string $errorPath): void
    {
        $nextLine = (int) $existing->where('sto_dr_id', $dr->id)->max('line_number') + 1;

        foreach ($items as $index => $input) {
            $item = isset($input['id']) ? $existing->findOrFail($input['id']) : new StoItem;
            $loaded = (int) $item->getAttribute('allocations_sum_quantity');

            if ($input['quantity'] < $loaded) {
                throw ValidationException::withMessages([
                    "{$errorPath}.{$index}.quantity" => __(':loaded is already loaded in containers.', ['loaded' => number_format($loaded)]),
                ]);
            }

            // A new item, or one that comes from another DR.
            if ($item->sto_dr_id !== $dr->id) {
                $item->line_number = $nextLine++;
            }

            $item->dr()->associate($dr)
                ->fill(Arr::only($input, ['product_id', 'quantity', 'weeks_cover', 'str_ref']))
                ->save();
        }
    }

    /**
     * @param  Collection<int, StoItem>  $items
     */
    private function deleteItems(Collection $items): void
    {
        if ($items->sum('allocations_sum_quantity') > 0) {
            throw ValidationException::withMessages([
                'drs' => __('An item you removed is already loaded in a container. Take it off the container first.'),
            ]);
        }

        $items->each(fn (StoItem $item) => $item->delete());
    }
}
