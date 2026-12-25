<?php

namespace App\Actions\Sap;

use App\Enums\SapImportStatus;
use App\Jobs\ReadSapFile;
use App\Models\SapImport;
use Illuminate\Support\Facades\DB;

/**
 * Reads an upload again, unless it is being read or saved already.
 */
class QueueSapFile
{
    /**
     * @param  array<string, string>|null  $mapping  Null keeps the saved one.
     */
    public function handle(SapImport $sapImport, ?array $mapping = null): bool
    {
        return DB::transaction(function () use ($sapImport, $mapping): bool {
            $sapImport = SapImport::query()->lockForUpdate()->findOrFail($sapImport->id);

            if ($sapImport->status->isInProgress() || ($mapping !== null && $sapImport->hasDecisions())) {
                return false;
            }

            $sapImport->update([
                'status' => SapImportStatus::Queued,
                'mapping' => $mapping ?? $sapImport->mapping,
                'total_rows' => 0,
                'checked_rows' => 0,
                'rows_changed' => 0,
                'error' => null,
            ]);

            ReadSapFile::dispatch($sapImport)->afterCommit();

            return true;
        });
    }
}
