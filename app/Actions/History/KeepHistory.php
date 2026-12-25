<?php

namespace App\Actions\History;

use RuntimeException;
use Spatie\Activitylog\Actions\CleanActivityLogAction;

/**
 * Stops activitylog:clean, which would delete the change history. Registered
 * in config/activitylog.php.
 */
class KeepHistory extends CleanActivityLogAction
{
    public function execute(int $maxAgeInDays, ?string $logName = null): int
    {
        throw new RuntimeException('The change history is kept forever, so nothing was deleted.');
    }
}
