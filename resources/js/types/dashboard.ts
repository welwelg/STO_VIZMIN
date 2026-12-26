/** The trips of one month from one plant to one destination. */
export type TripCount = {
    plantId: number;
    destinationId: number;
    dispatched: number;
    dispatchedQuantity: number;
    forDispatch: number;
    forDispatchQuantity: number;
    newlyBooked: number;
    newlyBookedQuantity: number;
    atOriginPort: number;
    inTransit: number;
    /** Includes discharged trips, until they are delivered. */
    atDestinationPort: number;
    delivered: number;
};

export type MonthlyReport = {
    /** Such as 2026-12. */
    month: string;
    /** Its number of trips and quantity stay the same. */
    isClosed: boolean;
    months: { value: string; label: string }[];
    plants: {
        id: number;
        code: string | null;
        name: string;
        group: 'kalawaan_marilao' | 'toller';
    }[];
    destinations: { id: number; name: string; branch: string }[];
    trips: TripCount[];
    /** Unfinished trips of earlier months. They are not in the counts. */
    carriedOver: number;
    /** The STOs dated in this month. */
    stos: { count: number; quantity: number };
    /** Whether the numbers open the STOs and containers behind them. */
    canOpenLists: boolean;
    canExport: boolean;
};
