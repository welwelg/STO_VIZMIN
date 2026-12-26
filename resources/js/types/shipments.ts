export type ShipmentSummary = {
    id: number;
    cvRef: string | null;
    vessel: string | null;
    /** The STOs inside, with the DRs on this container. Null is to follow. */
    stos: {
        number: string;
        plant: string;
        destination: string;
        drs: (string | null)[];
    }[];
    status: string;
    /** The status, also after the admin renamed it. */
    statusCode: string | null;
    /** What someone still has to do, or null. */
    action: string | null;
    /** Another container of its month has the same CV. */
    cvToReview: boolean;
    /** Its own month, when the list shows a later one. */
    carriedFrom: string | null;
};

/** One month, and whether its trips and quantities can still change. */
export type MonthPeriod = {
    /** Such as 2026-12. */
    month: string;
    label: string;
    status: string;
    isClosed: boolean;
    /** Whether this user may close or reopen it. */
    canClose: boolean;
};

/** The other containers of the month with the same CV. */
export type SameCv = {
    /** False after someone approved it. */
    toReview: boolean;
    month: string;
    containers: { id: number; status: string; stos: string[] }[];
};

export type ShipmentFilters = {
    search: string;
    /** Such as 2026-12, or "all". */
    month: string;
    tab: string;
    plant: string;
    destination: string;
    line: string;
    pier: string;
};

export type TableFilters = ShipmentFilters & {
    /** Which rows: month, carried, waiting, or blank for all. */
    show: string;
    /** The key of the sorted column, or blank for the normal order. */
    sort: string;
    direction: 'asc' | 'desc';
};

/** One row of the full table. */
export type MonitoringRow = {
    key: string;
    /** Null for an item that is not on a trip yet. */
    shipmentId: number | null;
    stoId: number;
    /** By the keys of TableColumn on the server. */
    values: Record<string, string | null>;
};

/** One number of the dashboard. Blank lists mean all. */
export type ReportFigure = {
    figure: string;
    plants: number[];
    destinations: number[];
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

/** What the details of a trip and its STOs need, to show and change them. */
export type EditableTrip = Pick<
    ShipmentDetails,
    'id' | 'version' | 'fields' | 'editable' | 'editableSto'
> & {
    stos: Pick<LoadedSto, 'id' | 'number' | 'version' | 'fields'>[];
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
