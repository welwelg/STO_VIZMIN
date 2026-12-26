<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\UpdateTrips;
use App\Http\Requests\UpdateDispatchPlanRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Changes the selected trips of the dispatch plan together.
 */
class DispatchPlanUpdateController extends Controller
{
    public function __invoke(UpdateDispatchPlanRequest $request, UpdateTrips $updateTrips): RedirectResponse
    {
        $versions = $request->versions();
        $updateTrips->handle($versions, $request->shipmentAttributes(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('{1} 1 container updated.|[2,*] :count containers updated.', count($versions))]);

        return back();
    }
}
