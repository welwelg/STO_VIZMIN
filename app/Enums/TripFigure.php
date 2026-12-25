<?php

namespace App\Enums;

/**
 * The numbers of the monthly report. The dashboard counts with these conditions
 * and the containers list filters with them, so a number always opens exactly
 * the trips behind it.
 */
enum TripFigure: string
{
    case Dispatched = 'dispatched';
    case ForDispatch = 'for_dispatch';
    case NewlyBooked = 'newly_booked';
    case AtOriginPort = 'at_origin_port';
    case InTransit = 'in_transit';
    case AtDestinationPort = 'at_destination_port';
    case Delivered = 'delivered';

    public function label(): string
    {
        return match ($this) {
            self::Dispatched => 'Dispatched',
            self::ForDispatch => 'For dispatch',
            self::NewlyBooked => 'Newly booked',
            self::AtOriginPort => 'At port of origin',
            self::InTransit => 'In transit',
            self::AtDestinationPort => 'At destination port',
            self::Delivered => 'Delivered',
        };
    }

    /**
     * The condition on a row of the shipments table, as fixed SQL without any
     * user input. Discharged trips are at the destination port until delivered.
     *
     * @return literal-string
     */
    public function condition(): string
    {
        $onsite = "(select id from warehouse_statuses where code = '".WarehouseStatusCode::Onsite->value."')";

        return match ($this) {
            self::Dispatched => 'shipments.date_dispatched is not null',
            self::ForDispatch => "shipments.date_dispatched is null and shipments.warehouse_status_id = {$onsite}",
            self::NewlyBooked => "shipments.date_dispatched is null and shipments.warehouse_status_id <> {$onsite}",
            self::AtOriginPort => 'shipments.date_dispatched is not null and shipments.atd is null',
            self::InTransit => 'shipments.atd is not null and shipments.ata_port is null',
            self::AtDestinationPort => 'shipments.ata_port is not null and shipments.delivered_date is null',
            self::Delivered => 'shipments.delivered_date is not null',
        };
    }
}
