<?php

namespace App\Enums;

use App\Models\User;

/**
 * The 35 columns of the monitoring Excel file, in the same order, then the
 * remarks. The full table and its Excel export both use this list.
 */
enum TableColumn: string
{
    case Item = 'item';
    case Description = 'description';
    case Sto = 'sto';
    case Dr = 'dr';
    case Quantity = 'quantity';
    case Plant = 'plant';
    case Destination = 'destination';
    case Line = 'line';
    case Cv = 'cv';
    case Trips = 'trips';
    case Vessel = 'vessel';
    case Etd = 'etd';
    case Eta = 'eta';
    case LatestEtd = 'latestEtd';
    case LatestEta = 'latestEta';
    case Atd = 'atd';
    case Ata = 'ata';
    case Discharged = 'discharged';
    case Pier = 'pier';
    case Trucker = 'trucker';
    case Plate = 'plate';
    case Warehouse = 'warehouse';
    case CriticalRdd = 'rdd';
    case Sd = 'sd';
    case Schedule = 'schedule';
    case Transmittal = 'transmittal';
    case StoDate = 'stoDate';
    case Booking = 'booking';
    case Dispatched = 'dispatched';
    case Mode = 'mode';
    case Area = 'area';
    case Plan = 'plan';
    case WeeksCover = 'weeks';
    case StrRef = 'str';
    case BookingNo = 'bookingNo';
    case Remarks = 'remarks';

    /**
     * The columns this user may see.
     *
     * @return list<self>
     */
    public static function visibleTo(User $user): array
    {
        return array_filter(
            self::cases(),
            fn (self $column): bool => $column !== self::Remarks || $user->can(PermissionName::ViewRemarks),
        );
    }

    /**
     * The title, written as in the Excel file.
     */
    public function label(): string
    {
        return match ($this) {
            self::Item => 'Item Code',
            self::Description => 'Product Description',
            self::Sto => 'STO #',
            self::Dr => 'DR #',
            self::Quantity => 'STO Qty',
            self::Plant => 'Source Plant',
            self::Destination => 'Destination',
            self::Line => 'Shipping Line',
            self::Cv => 'CV Ref.',
            self::Trips => '# of Trips',
            self::Vessel => 'Vessel',
            self::Etd => 'ETD',
            self::Eta => 'ETA Port',
            self::LatestEtd => 'Latest ETD',
            self::LatestEta => 'Latest ETA Port',
            self::Atd => 'ATD',
            self::Ata => 'ATA Port',
            self::Discharged => 'Discharged Date',
            self::Pier => 'Status at Pier',
            self::Trucker => 'Trucker',
            self::Plate => 'Plate #',
            self::Warehouse => 'Status at Warehouse',
            self::CriticalRdd => 'CRITICAL-RDD',
            self::Sd => 'SD Ref. (2nd Leg)',
            self::Schedule => 'Dispatch Schedule',
            self::Transmittal => 'Transmittal Date',
            self::StoDate => 'STO Date',
            self::Booking => 'Booking Date',
            self::Dispatched => 'Date Dispatched',
            self::Mode => 'Shipment Mode',
            self::Area => 'Source Area',
            self::Plan => 'Plan to Dispatch Transmittal',
            self::WeeksCover => 'Weeks Cover',
            self::StrRef => 'STR Ref.',
            self::BookingNo => 'Booking No.',
            self::Remarks => 'Remarks',
        };
    }

    /**
     * What to sort by, as fixed SQL on the tables that ListTableRows joins.
     * Statuses follow their order on the Master data page.
     *
     * @return literal-string
     */
    public function sortBy(): string
    {
        return match ($this) {
            self::Item => 'products.item_code',
            self::Description => 'products.description',
            self::Sto => 'stos.sto_number',
            self::Dr => 'sto_drs.dr_number',
            self::Quantity => 'coalesce(shipment_allocations.quantity, sto_items.quantity)',
            self::Plant => 'source_plants.name',
            self::Destination => 'destinations.name',
            self::Line => 'shipping_lines.name',
            self::Cv => 'shipments.cv_ref_clean',
            self::Trips => 'shipments.id',
            self::Vessel => 'shipments.vessel',
            self::Etd => 'shipments.etd',
            self::Eta => 'shipments.eta_port',
            self::LatestEtd => 'shipments.latest_etd',
            self::LatestEta => 'shipments.latest_eta_port',
            self::Atd => 'shipments.atd',
            self::Ata => 'shipments.ata_port',
            self::Discharged => 'shipments.discharged_date',
            self::Pier => 'pier_statuses.sort_order',
            self::Trucker => 'truckers.name',
            self::Plate => 'shipments.plate_number',
            self::Warehouse => 'warehouse_statuses.sort_order',
            self::CriticalRdd => 'stos.critical_rdd',
            self::Sd => 'shipments.sd_ref',
            self::Schedule => 'shipments.dispatch_schedule',
            self::Transmittal => 'stos.transmittal_date',
            self::StoDate => 'stos.sto_date',
            self::Booking => 'shipments.booking_date',
            self::Dispatched => 'shipments.date_dispatched',
            self::Mode => 'shipment_modes.name',
            self::Area => 'stos.source_area',
            self::Plan => 'stos.plan_to_dispatch_transmittal',
            self::WeeksCover => 'coalesce(sto_items.weeks_cover, stos.weeks_cover)',
            self::StrRef => 'coalesce(sto_items.str_ref, stos.str_ref)',
            self::BookingNo => 'shipments.booking_no',
            self::Remarks => 'shipments.remarks',
        };
    }

    public function isDate(): bool
    {
        return in_array($this, [
            self::Etd, self::Eta, self::LatestEtd, self::LatestEta, self::Atd, self::Ata, self::Discharged,
            self::Schedule, self::Transmittal, self::StoDate, self::Booking, self::Dispatched,
        ], true);
    }

    /**
     * The width in the Excel file, in characters.
     */
    public function excelWidth(): int
    {
        return match ($this) {
            self::Item => 16,
            self::Description => 38,
            self::Sto => 14,
            self::Dr => 13,
            self::Quantity => 10,
            self::Plant => 14,
            self::Destination => 14,
            self::Line => 14,
            self::Cv => 18,
            self::Trips => 10,
            self::Vessel => 20,
            self::Etd => 13,
            self::Eta => 13,
            self::LatestEtd => 13,
            self::LatestEta => 15,
            self::Atd => 13,
            self::Ata => 13,
            self::Discharged => 15,
            self::Pier => 22,
            self::Trucker => 16,
            self::Plate => 12,
            self::Warehouse => 20,
            self::CriticalRdd => 26,
            self::Sd => 18,
            self::Schedule => 17,
            self::Transmittal => 16,
            self::StoDate => 13,
            self::Booking => 13,
            self::Dispatched => 15,
            self::Mode => 15,
            self::Area => 14,
            self::Plan => 28,
            self::WeeksCover => 12,
            self::StrRef => 14,
            self::BookingNo => 16,
            self::Remarks => 40,
        };
    }
}
