import type { EditableTrip, LoadedSto, ShipmentDetails } from './shipments';

export type DispatchFilters = {
    search: string;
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

/** The number of containers, such as those of one source plant. */
export type NamedTotal = { name: string; total: number };

/** One Excel file with containers of the list. */
export type LoadingPlan = {
    /** Which plants are in it. */
    key: string;
    name: string;
    /** The number of containers. */
    trips: number;
};

export type DispatchedDay = {
    date: string;
    trips: number;
    /** A container with STOs of two plants is in both. */
    plants: NamedTotal[];
};

export type DispatchTrip = Omit<EditableTrip, 'stos'> & {
    cvRef: ShipmentDetails['cvRef'];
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
