<?php

namespace App\Enums;

/**
 * The built-in overall statuses, in their starting order. New is for an STO that
 * is not in a container yet. A container starts at Booked, and is at the port of
 * origin once it is dispatched, so nothing sets ForBooking and Dispatched.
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
