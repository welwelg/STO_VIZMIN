<?php

namespace App\Actions\Stos;

use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteSto
{
    /**
     * Delete an STO with its DRs and items, each with its own history.
     *
     * @throws ValidationException
     */
    public function handle(Sto $sto): void
    {
        DB::transaction(function () use ($sto): void {
            Sto::query()->whereKey($sto->getKey())->lockForUpdate()->first();

            if ($sto->allocations()->exists()) {
                throw ValidationException::withMessages([
                    'sto' => __('This STO is loaded in a container. Take it off the container first.'),
                ]);
            }

            $sto->drs()->with('items')->get()->each(function (StoDr $dr) use ($sto): void {
                $dr->setRelation('sto', $sto);
                $dr->items->each(fn (StoItem $item) => $item->setRelation('dr', $dr)->delete());
                $dr->delete();
            });

            $sto->delete();
        });
    }
}
