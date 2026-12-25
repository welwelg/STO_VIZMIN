<?php

namespace App\Actions\MasterData;

use App\Models\Destination;
use App\Models\MasterRecord;
use App\Models\Status;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveMasterRecord
{
    /**
     * Save a new or existing record. A new status goes to the end of its list.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    public function handle(MasterRecord $record, array $attributes): MasterRecord
    {
        return DB::transaction(function () use ($record, $attributes): MasterRecord {
            $record->fill($attributes);
            $this->keepBranchOfUsedDestination($record);

            if ($record instanceof Status && ! $record->exists) {
                $record->sort_order = (int) $record->newQuery()->lockForUpdate()->max('sort_order') + 1;
            }

            $record->save();

            return $record;
        });
    }

    /**
     * The branch of a destination decides who sees its STOs, so changing it
     * would show the old ones to another branch.
     */
    private function keepBranchOfUsedDestination(MasterRecord $record): void
    {
        if (! $record instanceof Destination || ! $record->exists || ! $record->isDirty('branch_id')) {
            return;
        }

        // Hold the record, so no STO can start using it now.
        Destination::query()->whereKey($record->getKey())->lockForUpdate()->first();

        if ($record->stos()->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => __('This destination already has STOs, so its branch cannot change. Add a new destination instead.'),
            ]);
        }
    }
}
