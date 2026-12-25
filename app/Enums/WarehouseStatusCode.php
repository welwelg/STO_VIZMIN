<?php

namespace App\Enums;

/**
 * The built-in warehouse statuses, in their starting order.
 */
enum WarehouseStatusCode: string
{
    case NewlyBooked = 'NEWLY_BOOKED';
    case Onsite = 'ONSITE';
    case Dispatched = 'DISPATCHED';
}
