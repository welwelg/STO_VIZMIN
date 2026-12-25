<?php

namespace App\Enums;

/**
 * What is happening with an Excel file that is made in the background.
 */
enum ExportStatus: string
{
    case Queued = 'QUEUED';
    case Ready = 'READY';
    case Failed = 'FAILED';
}
