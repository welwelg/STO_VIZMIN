/** A closed month, with what this user may see in it. */
export type ClosedMonth = {
    /** Such as 2026-12. */
    month: string;
    label: string;
    closedAt: string;
    trips: number;
    quantity: number;
    /** While there are any, the month stays in the filter of STO monitoring. */
    undelivered: number;
};
