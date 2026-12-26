<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\SaveDispatchPlan;
use App\Http\Requests\SaveDispatchPlanRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Saves what the user typed on the lines of the dispatch plan.
 */
class DispatchPlanSaveController extends Controller
{
    public function __invoke(SaveDispatchPlanRequest $request, SaveDispatchPlan $saveDispatchPlan): RedirectResponse
    {
        $saveDispatchPlan->handle($request->trips(), $request->changes('trips'), $request->stos(), $request->changes('stos'), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Changes saved.')]);

        return back();
    }
}
