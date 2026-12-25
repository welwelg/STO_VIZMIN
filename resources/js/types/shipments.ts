export type ShipmentSummary = {
    id: number;
    cvRef: string | null;
    stos: string[];
    status: string;
    /** What someone still has to do, or null. */
    action: string | null;
    /** Its own month, when the list shows a later one. */
    carriedFrom: string | null;
};

export type ShipmentFilters = {
    search: string;
    /** Such as 2026-12, or "all". */
    month: string;
    tab: string;
    destination: string;
    line: string;
    pier: string;
};

/** The value for the form, and the text to show. */
export type ShipmentField = { value: string; text: string | null };

export type LoadedItem = {
    /** The allocation, not the STO item. */
    id: number;
    code: string;
    description: string;
    dr: string | null;
    weeksCover: string | null;
    strRef: string | null;
    loaded: number;
    quantity: number;
    remaining: number;
};

export type LoadedSto = {
    id: number;
    number: string;
    loadType: 'PRIMARY' | 'CO_LOAD';
    sourcePlant: string;
    destination: string;
    /** The STO's own version, for changes to its details. */
    version: number;
    fields: Record<string, ShipmentField>;
    drs: { id: number; number: string | null }[];
    /** Where the rest of its split items is. */
    otherContainers: { id: number; cvRef: string | null }[];
    items: LoadedItem[];
};

export type ShipmentDetails = {
    id: number;
    version: number;
    cvRef: string | null;
    branch: string;
    status: string;
    pierStatus: string | null;
    action: string | null;
    fields: Record<string, ShipmentField>;
    /** The names of the fields this user may change now. */
    editable: string[];
    /** The same for the details of its STOs. */
    editableSto: string[];
    stos: LoadedSto[];
    events: {
        id: number;
        description: string;
        user: string | null;
        date: string;
    }[];
};

export type ShipmentChange = {
    id: number;
    date: string;
    user: string | null;
    branch: string | null;
    /** The STO or DR that changed, or null for the container itself. */
    subject: string | null;
    changes: { field: string; old?: string | null; new: string | null }[];
};

export type StoToLoad = {
    id: number;
    number: string;
    sourcePlant: string;
    destination: string;
    items: {
        id: number;
        dr: string | null;
        line: number;
        code: string;
        description: string;
        quantity: number;
        remaining: number;
    }[];
};
