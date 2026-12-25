export type SapImportStatus =
    | 'QUEUED'
    | 'READING'
    | 'NEEDS_COLUMNS'
    | 'READY'
    | 'SAVING'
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
    id: number;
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
    needsDecision: boolean;
    /** What was done with the row, or null while it is open. */
    decision: { label: string; user: string | null; date: string } | null;
};
