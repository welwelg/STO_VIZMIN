<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\CountTrips;
use App\Actions\Stos\CountStos;
use App\Actions\Stos\ListStoMonths;
use App\Enums\PermissionName;
use App\Http\Requests\ShowDashboardRequest;
use App\Models\Destination;
use App\Models\MonitoringPeriod;
use App\Models\Shipment;
use App\Models\SourcePlant;
use App\Models\Sto;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Show the monthly report. Everyone lands here after logging in, so a user
     * without reports.view gets the page without the report.
     */
    public function __invoke(ShowDashboardRequest $request, CountStos $countStos, ListStoMonths $listStoMonths, CountTrips $countTrips): Response
    {
        $user = $request->user();

        if (! $user->can(PermissionName::ViewReports)) {
            return Inertia::render('dashboard', ['report' => null]);
        }

        $month = $request->month();
        $stoMonths = array_diff(array_column($listStoMonths->handle($user, $month), 'value'), [Sto::NO_DATE]);
        $trips = $countTrips->handle($user, $month);

        return Inertia::render('dashboard', [
            'report' => [
                'month' => $month,
                'months' => MonitoringPeriod::options(array_values($stoMonths)),
                'plants' => SourcePlant::query()
                    ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', array_column($trips, 'plantId')))
                    ->orderBy('id')->get()
                    ->map(fn (SourcePlant $plant): array => [
                        'id' => $plant->id,
                        'code' => $plant->code,
                        'name' => $plant->name,
                        'group' => $plant->plant_group,
                    ]),
                'destinations' => Destination::query()->visibleTo($user)
                    ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', array_column($trips, 'destinationId')))
                    ->with('branch:id,name')->orderBy('branch_id')->orderBy('name')->get()
                    ->map(fn (Destination $destination): array => [
                        'id' => $destination->id,
                        'name' => $destination->name,
                        'branch' => $destination->branch?->name,
                    ]),
                'trips' => $trips,
                'carriedOver' => Shipment::query()->visibleTo($user)->carriedInto($month)->count(),
                'stos' => $countStos->handle($user, $month),
                'canOpenLists' => $user->can(PermissionName::ViewShipments),
            ],
        ]);
    }
}
