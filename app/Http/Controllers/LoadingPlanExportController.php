<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\FilterDispatchTrips;
use App\Actions\Shipments\SplitLoadingPlans;
use App\Exports\LoadingPlanExport;
use App\Http\Requests\ExportLoadingPlanRequest;
use App\Models\ReportExport;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The list on the dispatch plan as the loading plan file of the team.
 */
class LoadingPlanExportController extends Controller
{
    /** Many more than a loading plan has, so the file is made in a few seconds. */
    public const int MAX_TRIPS = 200;

    public function __invoke(ExportLoadingPlanRequest $request, FilterDispatchTrips $filterTrips, SplitLoadingPlans $splitPlans): BinaryFileResponse|RedirectResponse
    {
        Gate::authorize('viewAny', Shipment::class);
        Gate::authorize('create', ReportExport::class);

        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();
        $listed = $filterTrips->listed($filterTrips->handle($user, $filters)['tabs'], $filters);
        $plan = $listed === null ? null : collect($splitPlans->handle($listed))->firstWhere('key', $request->validated('plan'));

        // The list can change after the page was opened.
        if ($listed === null || $plan === null || count($plan['trips']) > self::MAX_TRIPS) {
            Inertia::flash('toast', ['type' => 'info', 'message' => $plan === null
                ? __('This loading plan has no containers now. Check the list and try again.')
                : __('One file holds up to :max containers, and this has :trips. Choose a date or another filter first.', [
                    'max' => self::MAX_TRIPS,
                    'trips' => number_format(count($plan['trips'])),
                ])]);

            return to_route('dispatch.index', array_filter($filters));
        }

        $trips = $listed->whereIntegerInRaw('shipments.id', $plan['trips'])
            ->with([
                'warehouseStatus', 'shippingLine', 'trucker', 'shipmentMode', 'allocations.item.product',
                'allocations.item.dr.sto.sourcePlant', 'allocations.item.dr.sto.destination',
            ])
            ->get();

        // Without a day of its own, the list has the schedules of its trips.
        $dates = match ($filters['tab']) {
            '' => [$filters['date']],
            'dispatched' => [$filters['dispatched']],
            default => array_values($trips->pluck('dispatch_schedule')->filter()->map->toDateString()->unique()->all()),
        };

        return Excel::download(new LoadingPlanExport($trips, $user), LoadingPlanExport::fileName($dates, $plan['plant']));
    }
}
