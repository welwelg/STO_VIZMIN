<?php

namespace App\Enums;

/**
 * The built-in pier statuses, in their starting order.
 */
enum PierStatusCode: string
{
    case AtPortOfOrigin = 'AT_PORT_OF_ORIGIN';
    case InTransit = 'IN_TRANSIT';
    case AtDestinationPort = 'AT_DESTINATION_PORT';
    case Discharged = 'DISCHARGED';
    case Delivered = 'DELIVERED';
}
