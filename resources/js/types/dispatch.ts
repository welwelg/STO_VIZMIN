import type { EditableTrip, LoadedSto, ShipmentDetails } from './shipments';

export type DispatchFilters = {
    /** Such as 2026-12, or "all". */
    month: string;
    /** Such as 2026-12-24. */
    date: string;
    tab: string;
    /** The day of the dispatched tab. Blank shows the list of days. */
    dispatched: string;
    plant: string;
    destination: string;
    status: string;
};

type DispatchTotals = {
    /** The number of containers. */
    total: number;
    quantity: number;
    plants: {
        id: number;
        name: string;
        group: 'kalawaan_marilao' | 'toller';
        quantity: number;
    }[];
};

/** All containers, and those at each status at warehouse. */
export type DispatchSummary = DispatchTotals & {
    statuses: (DispatchTotals & { name: string })[];
};

export type DispatchedDay = {
    date: string;
    trips: number;
    /** Where those containers are now. */
    statuses: { name: string; total: number }[];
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
        weeksCover: string | null;
        quantity: number;
    }[];
};
