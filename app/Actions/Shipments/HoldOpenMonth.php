<?php

namespace App\Actions\Shipments;

use App\Models\MonitoringPeriod;
use Illuminate\Validation\ValidationException;

class HoldOpenMonth
{
    /**
     * Stop when the month is closed, so its trips and quantities stay as they
     * are. An open one cannot be closed until the transaction ends.
     *
     * @param  string  $field  The form field that shows the message.
     *
     * @throws ValidationException
     */
    public function handle(int $periodId, string $field): void
    {
        $period = MonitoringPeriod::query()->sharedLock()->findOrFail($periodId);

        if ($period->closed_at !== null) {
            throw ValidationException::withMessages([
                $field => __(':month is closed. Reopen it in STO monitoring, or choose another month.', [
                    'month' => MonitoringPeriod::label($period->month),
                ]),
            ]);
        }
    }
}
