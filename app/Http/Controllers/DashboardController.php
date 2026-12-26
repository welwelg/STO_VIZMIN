<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\BuildMonthlyReport;
use App\Actions\Stos\CountStos;
use App\Actions\Stos\ListStoMonths;
use App\Enums\MonthStatus;
use App\Enums\PermissionName;
use App\Http\Requests\ShowDashboardRequest;
use App\Models\MonitoringPeriod;
use App\Models\ReportExport;
use App\Models\Sto;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Show the monthly report. Everyone lands here after logging in, so a user
     * without reports.view gets the page without the report.
     */
    public function __invoke(ShowDashboardRequest $request, CountStos $countStos, ListStoMonths $listStoMonths, BuildMonthlyReport $buildReport): Response
    {
        $user = $request->user();

        if (! $user->can(PermissionName::ViewReports)) {
            return Inertia::render('dashboard', ['report' => null]);
        }

        $month = $request->month();
        $stoMonths = array_diff(array_column($listStoMonths->handle($user, $month), 'value'), [Sto::NO_DATE]);

        return Inertia::render('dashboard', [
            'report' => [
                'month' => $month,
                'isClosed' => MonitoringPeriod::statusOf($month) === MonthStatus::Closed,
                'months' => MonitoringPeriod::options(array_values($stoMonths)),
                ...$buildReport->handle($user, $month),
                'stos' => $countStos->handle($user, $month),
                'canOpenLists' => $user->can(PermissionName::ViewShipments),
                'canExport' => $user->can('create', ReportExport::class),
            ],
        ]);
    }
}
