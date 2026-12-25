<?php

namespace App\Actions\MasterData;

use App\Models\Status;
use Illuminate\Support\Facades\DB;

class MoveStatus
{
    /**
     * Move a status one place up or down by trading places with its neighbour.
     *
     * @param  'up'|'down'  $direction
     */
    public function handle(Status $status, string $direction): void
    {
        DB::transaction(function () use ($status, $direction): void {
            $statuses = $status->newQuery()->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get();

            $position = $statuses->search(fn (Status $other): bool => $other->is($status));
            $neighbour = $position === false ? null : $statuses->get($direction === 'up' ? $position - 1 : $position + 1);

            if ($position === false || $neighbour === null) {
                return;
            }

            $current = $statuses[$position];
            [$from, $to] = [$current->sort_order, $neighbour->sort_order];

            $current->fill(['sort_order' => $to])->save();
            $neighbour->fill(['sort_order' => $from])->save();
        });
    }
}
