import { formatNumber } from '@/lib/trip-counts';
import type { ClosedMonth } from '@/types';

/** Such as "21 trips, qty 20,055, 3 not delivered yet". */
export const closedMonthTotals = ({
    trips,
    quantity,
    undelivered,
}: ClosedMonth) =>
    [
        `${formatNumber(trips)} ${trips === 1 ? 'trip' : 'trips'}`,
        `qty ${formatNumber(quantity)}`,
        undelivered > 0 && `${formatNumber(undelivered)} not delivered yet`,
    ]
        .filter(Boolean)
        .join(', ');
