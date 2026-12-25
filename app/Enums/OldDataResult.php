<?php

namespace App\Enums;

/**
 * What the import of old data does with a row.
 */
enum OldDataResult: string
{
    case Add = 'add';
    case Skip = 'skip';
    case Unclear = 'unclear';
    case Reject = 'reject';

    public function label(): string
    {
        return match ($this) {
            self::Add => 'Add',
            self::Skip => 'Skipped',
            self::Unclear => 'Unclear',
            self::Reject => 'Rejected',
        };
    }

    /**
     * Why a row without a problem of its own has this result.
     */
    public function reason(): ?string
    {
        return match ($this) {
            self::Add => null,
            self::Skip => 'Already in the system.',
            self::Unclear, self::Reject => 'Another row of the same STO or container has a problem.',
        };
    }
}
