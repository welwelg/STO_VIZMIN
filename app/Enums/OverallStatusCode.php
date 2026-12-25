<?php

namespace App\Enums;

/**
 * The built-in overall statuses, in their starting order.
 */
enum OverallStatusCode: string
{
    case New = 'NEW';
    case ForBooking = 'FOR_BOOKING';
    case Booked = 'BOOKED';
    case ForDispatch = 'FOR_DISPATCH';
    case Dispatched = 'DISPATCHED';
    case AtOriginPort = 'AT_ORIGIN_PORT';
    case InTransit = 'IN_TRANSIT';
    case AtDestinationPort = 'AT_DESTINATION_PORT';
    case Discharged = 'DISCHARGED';
    case Completed = 'COMPLETED';
}
