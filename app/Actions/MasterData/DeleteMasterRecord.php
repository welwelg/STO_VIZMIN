<?php

namespace App\Actions\MasterData;

use App\Models\MasterRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteMasterRecord
{
    /**
     * Delete a record that nothing uses.
     *
     * @throws ValidationException
     */
    public function handle(MasterRecord $record): void
    {
        DB::transaction(function () use ($record): void {
            // Hold the record, so nothing can start using it while it is deleted.
            $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->first();

            if ($record->isBuiltIn()) {
                throw ValidationException::withMessages([
                    'record' => __('This is a built-in status, so it cannot be deleted. You can rename it.'),
                ]);
            }

            $usage = $record->usage();

            if ($usage !== null) {
                throw ValidationException::withMessages([
                    'record' => __('This is still used by :usage. Deactivate it instead.', ['usage' => $usage]),
                ]);
            }

            $record->delete();
        });
    }
}
