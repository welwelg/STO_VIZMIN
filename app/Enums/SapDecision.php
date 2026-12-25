<?php

namespace App\Enums;

/**
 * What was done with a SAP row. A row without a decision is still open.
 */
enum SapDecision: string
{
    case Saved = 'SAVED';
    case Kept = 'KEPT';

    public function label(): string
    {
        return match ($this) {
            self::Saved => 'Saved',
            self::Kept => 'Kept the saved value',
        };
    }
}
