import { addUpTrips, formatNumber } from '@/lib/trip-counts';
import { cn } from '@/lib/utils';
import type { TripCount } from '@/types';

export function TripSummary({ trips }: { trips: TripCount[] }) {
    const totals = addUpTrips(trips);
    const quantity = (value: number) => `qty ${formatNumber(value)}`;
    const ofDispatched = `of ${formatNumber(totals.dispatched)} dispatched`;

    const warehouse = 'col-span-4 bg-card';
    const vessel = 'col-span-6 @xl:col-span-3';

    const figures = [
        {
            label: 'newly booked',
            value: totals.newlyBooked,
            note: quantity(totals.newlyBookedQuantity),
            className: warehouse,
        },
        {
            label: 'for dispatch',
            value: totals.forDispatch,
            note: quantity(totals.forDispatchQuantity),
            className: warehouse,
        },
        {
            label: 'dispatched',
            value: totals.dispatched,
            note: quantity(totals.dispatchedQuantity),
            className: warehouse,
        },
        {
            label: 'at port of origin',
            value: totals.atOriginPort,
            note: ofDispatched,
            className: cn(vessel, 'bg-muted'),
        },
        {
            label: 'in transit',
            value: totals.inTransit,
            note: ofDispatched,
            className: cn(vessel, 'bg-vessel text-report-foreground'),
        },
        {
            label: 'at destination port',
            value: totals.atDestinationPort,
            note: ofDispatched,
            className: cn(vessel, 'bg-vessel-soft'),
        },
        {
            label: 'delivered',
            value: totals.delivered,
            note: ofDispatched,
            className: cn(vessel, 'bg-vessel-soft'),
        },
    ];

    return (
        <dl className="grid grid-cols-12 gap-px overflow-hidden rounded-lg border bg-border @4xl:grid-cols-7">
            {figures.map((figure) => (
                <div
                    key={figure.label}
                    className={cn(
                        'flex min-w-0 flex-col px-2 py-3 text-sm wrap-anywhere @xl:p-4 @4xl:col-span-1',
                        figure.className,
                    )}
                >
                    <dt>{figure.label}</dt>
                    <dd className="order-first text-2xl font-semibold">
                        {formatNumber(figure.value)}
                    </dd>
                    <dd className="text-xs">{figure.note}</dd>
                </div>
            ))}
        </dl>
    );
}
