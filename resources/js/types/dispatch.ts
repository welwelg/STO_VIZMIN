import type { EditableTrip, ShipmentDetails } from './shipments';

export type DispatchFilters = {
    /** Such as 2026-12-24. */
    date: string;
    tab: string;
    plant: string;
    destination: string;
    status: string;
};

export type DispatchTrip = EditableTrip & {
    cvRef: ShipmentDetails['cvRef'];
    status: ShipmentDetails['status'];
    plants: string[];
    destinations: string[];
    quantity: number;
    items: {
        /** The allocation, not the STO item. */
        id: number;
        code: string;
        description: string;
        sto: string;
        dr: string | null;
        quantity: number;
    }[];
};
