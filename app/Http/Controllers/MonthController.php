<?php

namespace App\Http\Controllers;

use App\Actions\Shipments\CloseMonth;
use App\Http\Requests\UpdateMonthRequest;
use App\Models\MonitoringPeriod;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Close or reopen a month of monitoring.
 */
class MonthController extends Controller
{
    public function __invoke(UpdateMonthRequest $request, string $month, CloseMonth $closeMonth): RedirectResponse
    {
        $closed = $request->boolean('closed');
        $closeMonth->handle($month, $closed);

        Inertia::flash('toast', ['type' => 'success', 'message' => $closed
            ? __(':month is closed, and is now in Closed months.', ['month' => MonitoringPeriod::label($month)])
            : __(':month is open again.', ['month' => MonitoringPeriod::label($month)])]);

        // The list opens with another month now, so stay on the one just changed.
        return to_route('shipments.index', ['month' => $month]);
    }
}
