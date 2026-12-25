<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\ListTableRows;
use App\Actions\Shipments\QueueTableExport;
use App\Exports\ShipmentTableExport;
use App\Http\Requests\FilterTableRequest;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The full table as an Excel file, with the filters of the page. A small file
 * downloads right away, and a large one is made in the background.
 */
class TableExportController extends Controller
{
    /** About three seconds of work. */
    public const int MAX_ROWS_NOW = 1000;

    /** Needs about 450 MB of memory, and a minute. */
    public const int MAX_ROWS = 20000;

    public function show(FilterTableRequest $request, ListTableRows $listRows): BinaryFileResponse|RedirectResponse
    {
        Gate::authorize('create', ReportExport::class);

        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();

        // The page asks for a large file with store(). It can grow in between.
        if ($listRows->totals($filters, $user)['rows'] > self::MAX_ROWS_NOW) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('This is now a large file. Press Export to Excel again to prepare it.')]);

            return to_route('shipments.table', array_filter($filters));
        }

        return Excel::download(new ShipmentTableExport($listRows, $filters, $user), ShipmentTableExport::fileName($filters));
    }

    public function store(FilterTableRequest $request, ListTableRows $listRows, QueueTableExport $queueExport): RedirectResponse
    {
        Gate::authorize('create', ReportExport::class);

        /** @var User $user */
        $user = $request->user();
        $rows = $listRows->totals($request->filters(), $user)['rows'];

        if ($rows > self::MAX_ROWS) {
            throw ValidationException::withMessages([
                'export' => __('One file holds up to :max rows, and this has :rows. Choose a month or another filter first.', [
                    'max' => number_format(self::MAX_ROWS),
                    'rows' => number_format($rows),
                ]),
            ]);
        }

        $queueExport->handle($request->filters(), $rows, $user);

        return back();
    }

    public function download(ReportExport $reportExport): StreamedResponse
    {
        Gate::authorize('download', $reportExport);

        abort_unless(Storage::disk('local')->exists($reportExport->path), 404);

        return Storage::disk('local')->download($reportExport->path, $reportExport->file_name);
    }
}
