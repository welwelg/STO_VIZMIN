<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\BuildMonthlyReport;
use App\Exports\MonthlyReportExport;
use App\Http\Requests\ShowDashboardRequest;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The monthly report of the dashboard as an Excel file.
 */
class DashboardExportController extends Controller
{
    public function __invoke(ShowDashboardRequest $request, BuildMonthlyReport $buildReport): BinaryFileResponse
    {
        Gate::authorize('create', ReportExport::class);

        /** @var User $user */
        $user = $request->user();
        $month = $request->month();

        return Excel::download(new MonthlyReportExport($buildReport->handle($user, $month), $month), "Monthly report {$month}.xlsx");
    }
}
