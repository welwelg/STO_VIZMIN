<?php

namespace App\Http\Controllers;

use App\Actions\Sap\StartSapConfirmation;
use App\Models\SapImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Save all clear matches of a SAP file.
 */
class SapConfirmationController extends Controller
{
    public function __invoke(Request $request, SapImport $sapImport, StartSapConfirmation $startConfirmation): RedirectResponse
    {
        Gate::authorize('confirm', $sapImport);

        if (! $startConfirmation->handle($sapImport, $request->user())) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('Nothing to confirm now. The rows are being saved, or were saved already.')]);
        }

        return to_route('sap.show', $sapImport);
    }
}
