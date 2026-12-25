<?php

namespace App\Enums;

/**
 * What is happening with an uploaded SAP file.
 */
enum SapImportStatus: string
{
    case Queued = 'QUEUED';
    case Reading = 'READING';
    case NeedsColumns = 'NEEDS_COLUMNS';
    case Ready = 'READY';
    case Saving = 'SAVING';
    case Failed = 'FAILED';

    public function isInProgress(): bool
    {
        return in_array($this, [self::Queued, self::Reading, self::Saving], true);
    }
}
