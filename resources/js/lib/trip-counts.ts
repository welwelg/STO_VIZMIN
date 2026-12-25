import type { TripCount } from '@/types';

export type TripTotals = Omit<TripCount, 'plantId' | 'destinationId'>;

export const formatNumber = (value: number) => value.toLocaleString('en-US');

export function addUpTrips(trips: TripCount[]): TripTotals {
    const sum = (key: keyof TripTotals) =>
        trips.reduce((total, trip) => total + trip[key], 0);

    return {
        dispatched: sum('dispatched'),
        dispatchedQuantity: sum('dispatchedQuantity'),
        forDispatch: sum('forDispatch'),
        forDispatchQuantity: sum('forDispatchQuantity'),
        newlyBooked: sum('newlyBooked'),
        newlyBookedQuantity: sum('newlyBookedQuantity'),
        atOriginPort: sum('atOriginPort'),
        inTransit: sum('inTransit'),
        atDestinationPort: sum('atDestinationPort'),
        delivered: sum('delivered'),
    };
}

/** Every trip with a vessel status, which is every dispatched trip. */
export const countVesselTrips = (totals: TripTotals) =>
    totals.atOriginPort +
    totals.inTransit +
    totals.atDestinationPort +
    totals.delivered;
