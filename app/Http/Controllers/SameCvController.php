<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\ApproveSameCv;
use App\Http\Requests\ApproveSameCvRequest;
use App\Models\Shipment;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Approve that containers of one month have the same CV Ref.
 */
class SameCvController extends Controller
{
    public function __invoke(ApproveSameCvRequest $request, Shipment $shipment, ApproveSameCv $approveSameCv): RedirectResponse
    {
        $approveSameCv->handle($shipment, $request->reviewedIds(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Same CV approved.')]);

        return back();
    }
}
