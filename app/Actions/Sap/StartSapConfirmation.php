<?php

namespace App\Actions\Sap;

use App\Enums\SapImportStatus;
use App\Jobs\SaveSapMatches;
use App\Models\SapImport;
use App\Models\SapImportRow;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Starts saving all clear matches of an upload. Only one of two people who
 * confirm together starts it.
 */
class StartSapConfirmation
{
    public function handle(SapImport $sapImport, User $user): bool
    {
        return DB::transaction(function () use ($sapImport, $user): bool {
            $sapImport = SapImport::query()->lockForUpdate()->findOrFail($sapImport->id);
            $rows = SapImportRow::query()->whereBelongsTo($sapImport, 'import')->clear()->count();

            if ($sapImport->status !== SapImportStatus::Ready || $rows === 0) {
                return false;
            }

            $sapImport->update([
                'status' => SapImportStatus::Saving,
                'rows_to_save' => $rows,
                'rows_done' => 0,
                'rows_changed' => 0,
                'error' => null,
            ]);

            SaveSapMatches::dispatch($sapImport, $user)->afterCommit();

            return true;
        });
    }
}
