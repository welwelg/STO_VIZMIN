import type { ShipmentDetails, ShipmentSummary } from './shipments';

export type ArrivalFieldName =
    | 'ata_port'
    | 'discharged_date'
    | 'delivered_date';

export type ArrivalTrip = Pick<
    ShipmentDetails,
    'id' | 'version' | 'cvRef' | 'status' | 'branch' | 'fields'
> &
    Pick<ShipmentSummary, 'statusCode'> & {
        destinations: string[];
        stos: string[];
        /** The date the branch enters next. */
        next: ArrivalFieldName;
    };

export type ArrivalFilters = {
    search: string;
    /** The next date, or blank for every trip. */
    tab: string;
    /** Blank for all destinations. */
    destination: string;
};
