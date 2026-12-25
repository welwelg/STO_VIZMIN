<?php

namespace App\Enums;

/**
 * How far the reading of an uploaded SAP file is.
 */
enum SapImportStatus: string
{
    case Queued = 'QUEUED';
    case Reading = 'READING';
    case NeedsColumns = 'NEEDS_COLUMNS';
    case Ready = 'READY';
    case Failed = 'FAILED';

    public function isInProgress(): bool
    {
        return $this === self::Queued || $this === self::Reading;
    }
}
