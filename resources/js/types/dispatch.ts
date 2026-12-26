import type { EditableTrip, LoadedSto, ShipmentDetails } from './shipments';

export type DispatchFilters = {
    /** Such as 2026-12-24. */
    date: string;
    tab: string;
    plant: string;
    destination: string;
    status: string;
};

export type DispatchTrip = Omit<EditableTrip, 'stos'> & {
    cvRef: ShipmentDetails['cvRef'];
    status: ShipmentDetails['status'];
    /** The DRs are only those in this container. */
    stos: (EditableTrip['stos'][number] & Pick<LoadedSto, 'drs'>)[];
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
