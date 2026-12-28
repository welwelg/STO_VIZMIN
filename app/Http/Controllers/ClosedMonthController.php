<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\ListClosedMonths;
use App\Models\MonitoringPeriod;
use App\Models\ReportExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The closed months as folders, so STO monitoring and the dispatch plan only
 * have the open ones. Nothing is copied: a folder opens the normal pages with
 * its month.
 */
class ClosedMonthController extends Controller
{
    public function index(Request $request, ListClosedMonths $listMonths): Response
    {
        Gate::authorize('viewAny', MonitoringPeriod::class);

        return Inertia::render('closed-months/index', [
            'months' => $listMonths->handle($request->user()),
            'monthsToClose' => MonitoringPeriod::toClose($request->user()),
        ]);
    }

    public function show(Request $request, string $month, ListClosedMonths $listMonths): Response
    {
        Gate::authorize('viewAny', MonitoringPeriod::class);

        $user = $request->user();
        $folder = $listMonths->handle($user, $month)[0] ?? abort(404);

        return Inertia::render('closed-months/show', [
            'folder' => $folder,
            'period' => MonitoringPeriod::describe($month, $user),
            'canExport' => $user->can('create', ReportExport::class),
        ]);
    }
}
