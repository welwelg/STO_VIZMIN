export type StoSummary = {
    id: number;
    number: string;
    sourcePlant: string;
    destination: string;
    date: string | null;
    /** The DR numbers. Null for a DR that is still to follow. */
    drs: (string | null)[];
    /** Of each container it is in, or NEW when nothing is loaded yet. */
    statuses: string[];
    itemsCount: number;
    quantity: number;
};

export type StoProduct = {
    id: number;
    code: string;
    description: string;
};

export type StoItem = {
    id: number;
    line: number;
    product: StoProduct;
    quantity: number;
    weeksCover: string | null;
};

export type StoDr = {
    id: number;
    number: string | null;
    status: 'TO_FOLLOW' | 'AVAILABLE';
    items: StoItem[];
};

type StoFields = {
    id: number;
    number: string;
    sourceArea: string | null;
    planToDispatchTransmittal: string | null;
    weeksCover: string | null;
    strRef: string | null;
    criticalRdd: string | null;
    notes: string | null;
    stoDate: string | null;
    transmittalDate: string | null;
    drs: StoDr[];
};

/** An STO as the details page shows it, with names and readable dates. */
export type StoDetails = StoFields & {
    sourcePlant: string;
    destination: string;
    branch: string;
    statuses: string[];
};

/** An STO as the form needs it, with IDs and dates like 2026-12-24. */
export type EditableSto = StoFields & {
    version: number;
    sourcePlantId: string;
    destinationId: string;
    /** Items on a delivered trip, whose product this user may not change. */
    lockedItems: number[];
};
