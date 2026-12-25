<?php

namespace App\Actions\Shipments;

use App\Enums\ExportStatus;
use App\Exports\ShipmentTableExport;
use App\Jobs\WriteTableExport;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Makes a large Excel file in the background. It replaces the earlier file of
 * this user, so old files do not pile up.
 *
 * @phpstan-import-type TableFilters from ListTableRows
 */
class QueueTableExport
{
    /**
     * @param  TableFilters  $filters
     */
    public function handle(array $filters, int $rows, User $user): void
    {
        DB::transaction(function () use ($filters, $rows, $user): void {
            $earlier = ReportExport::query()->whereBelongsTo($user)->lockForUpdate()->get();

            $reportExport = ReportExport::create([
                'user_id' => $user->id,
                'file_name' => ShipmentTableExport::fileName($filters),
                'path' => 'exports/'.Str::uuid().'.xlsx',
                'filters' => $filters,
                'total_rows' => $rows,
                'status' => ExportStatus::Queued,
            ]);

            ReportExport::query()->whereKey($earlier->modelKeys())->delete();
            DB::afterCommit(fn () => Storage::disk('local')->delete($earlier->pluck('path')->all()));

            WriteTableExport::dispatch($reportExport)->afterCommit();
        });
    }
}
