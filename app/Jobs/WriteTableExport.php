<?php

namespace App\Jobs;

use App\Actions\Shipments\ListTableRows;
use App\Enums\ExportStatus;
use App\Exports\ShipmentTableExport;
use App\Models\ReportExport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Throwable;

/**
 * Writes the Excel file that a user asked for. The user's branch is checked
 * now, and not when it was asked for.
 */
class WriteTableExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Must stay below retry_after in config/queue.php. */
    public int $timeout = 300;

    public bool $failOnTimeout = true;

    /** The user can ask for another file while this one waits. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public ReportExport $reportExport) {}

    public function handle(ListTableRows $listRows): void
    {
        $reportExport = $this->reportExport;
        $user = $reportExport->user()->firstOrFail();

        if (Excel::store(new ShipmentTableExport($listRows, $reportExport->filters, $user), $reportExport->path) === false) {
            throw new RuntimeException('The Excel file could not be saved in the file storage.');
        }

        $isStillWanted = ReportExport::query()->whereKey($reportExport->id)->update(['status' => ExportStatus::Ready]) === 1;

        if (! $isStillWanted) {
            Storage::disk()->delete($reportExport->path);
        }
    }

    public function failed(?Throwable $exception): void
    {
        ReportExport::query()->whereKey($this->reportExport->id)->update(['status' => ExportStatus::Failed]);
        Storage::disk()->delete($this->reportExport->path);
    }
}
