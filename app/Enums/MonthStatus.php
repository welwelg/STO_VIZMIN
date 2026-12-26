<?php

namespace App\Enums;

/**
 * Only closing is saved, because someone chooses it. The rest follows from the
 * calendar.
 */
enum MonthStatus: string
{
    case Upcoming = 'UPCOMING';
    case Active = 'ACTIVE';
    case Closed = 'CLOSED';

    public function label(): string
    {
        return match ($this) {
            self::Upcoming => 'Upcoming',
            self::Active => 'Active',
            self::Closed => 'Closed',
        };
    }
}
