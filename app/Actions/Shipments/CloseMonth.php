<?php

namespace App\Actions\Shipments;

use App\Models\MonitoringPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes or reopens a month. Nothing does this by itself: the user chooses when
 * the month is done.
 */
class CloseMonth
{
    /**
     * @param  string  $month  Such as "2026-12".
     *
     * @throws ValidationException
     */
    public function handle(string $month, bool $closed): void
    {
        if ($closed && $month > now()->format('Y-m')) {
            throw ValidationException::withMessages([
                'closed' => __('This month did not start yet, so it cannot be closed.'),
            ]);
        }

        // The current month can be closed before it has a container.
        if ($month === now()->format('Y-m')) {
            MonitoringPeriod::forMonth($month);
        }

        DB::transaction(function () use ($month, $closed): void {
            $period = MonitoringPeriod::query()->where('month', $month)->lockForUpdate()->firstOrFail();

            if (($period->closed_at !== null) !== $closed) {
                $period->forceFill(['closed_at' => $closed ? now() : null])->save();
            }
        });
    }
}
