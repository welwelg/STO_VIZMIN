export type SapImportStatus =
    | 'QUEUED'
    | 'READING'
    | 'NEEDS_COLUMNS'
    | 'READY'
    | 'FAILED';

export type SapMatchResult =
    | 'MATCHED'
    | 'TO_FOLLOW_RESOLVED'
    | 'MULTIPLE_MATCH'
    | 'CONFLICT'
    | 'NO_CHANGE'
    | 'UNMATCHED';

export type SapValues = {
    cv_ref: string | null;
    sd_ref: string | null;
    dr_number: string | null;
};

export type SapTrip = { id: number; month: string | null };

export type SapRow = {
    /** The Excel row. */
    line: number;
    sto: string | null;
    dr: string | null;
    item: string | null;
    quantity: string | null;
    result: SapMatchResult;
    label: string;
    reason: string | null;
    /** The user must say if it is the same trip or a new one. */
    asksTrip: boolean;
    old: SapValues;
    new: SapValues;
    trip: SapTrip | null;
    otherTrip: SapTrip | null;
};
