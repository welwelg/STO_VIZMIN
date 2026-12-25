<?php

namespace App\Enums;

/**
 * What comparing one SAP row with the system gives. Section 4 of the workflow
 * has the table with all the cases.
 */
enum SapMatchResult: string
{
    case Matched = 'MATCHED';
    case ToFollowResolved = 'TO_FOLLOW_RESOLVED';
    case MultipleMatch = 'MULTIPLE_MATCH';
    case Conflict = 'CONFLICT';
    case NoChange = 'NO_CHANGE';
    case Unmatched = 'UNMATCHED';

    public function label(): string
    {
        return match ($this) {
            self::Matched => 'Matched',
            self::ToFollowResolved => 'DR found',
            self::MultipleMatch => 'Several matches',
            self::Conflict => 'Conflict',
            self::NoChange => 'No change',
            self::Unmatched => 'Not matched',
        };
    }

    /**
     * The results with one possible answer. In a conflict, SAP wins.
     *
     * @return list<self>
     */
    public static function clear(): array
    {
        return [self::Matched, self::ToFollowResolved, self::Conflict];
    }

    /**
     * Whether the row has something to save in the system.
     */
    public function hasChange(): bool
    {
        return $this !== self::NoChange && $this !== self::Unmatched;
    }
}
