<?php

namespace App\Actions\MasterData;

use App\Models\MasterRecord;
use App\Models\Status;
use Illuminate\Support\Facades\DB;

class SaveMasterRecord
{
    /**
     * Save a new or existing record. A new status goes to the end of its list.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function handle(MasterRecord $record, array $attributes): MasterRecord
    {
        return DB::transaction(function () use ($record, $attributes): MasterRecord {
            $record->fill($attributes);

            if ($record instanceof Status && ! $record->exists) {
                $record->sort_order = (int) $record->newQuery()->lockForUpdate()->max('sort_order') + 1;
            }

            $record->save();

            return $record;
        });
    }
}
