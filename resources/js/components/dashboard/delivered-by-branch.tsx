import { FigureLink } from '@/components/dashboard/figure-link';
import { addUpTrips, countVesselTrips, formatNumber } from '@/lib/trip-counts';
import type { MonthlyReport } from '@/types';

export function DeliveredByBranch({
    destinations,
    trips,
    month,
    canOpen,
}: Pick<MonthlyReport, 'destinations' | 'trips' | 'month'> & {
    canOpen: boolean;
}) {
    const branches = [
        ...new Set(destinations.map((destination) => destination.branch)),
    ].map((branch) => {
        const ids = destinations
            .filter((destination) => destination.branch === branch)
            .map((destination) => destination.id);
        const totals = addUpTrips(
            trips.filter((trip) => ids.includes(trip.destinationId)),
        );
        const all = countVesselTrips(totals);

        return {
            name: branch,
            ids,
            delivered: totals.delivered,
            all,
            percent: all === 0 ? 0 : Math.round((totals.delivered / all) * 100),
        };
    });

    return (
        <div className="min-w-0 rounded-lg border bg-card">
            <h4 className="border-b px-4 py-3 text-sm font-medium">
                Delivered by destination
            </h4>
            <ul className="grid gap-5 p-4">
                {branches.map((branch) => (
                    <li key={branch.name} className="grid gap-2 text-sm">
                        <div className="flex flex-wrap justify-between gap-x-4">
                            <span className="font-medium">{branch.name}</span>
                            <span className="text-muted-foreground">
                                {branch.all === 0 ? (
                                    'No trips yet'
                                ) : (
                                    <>
                                        <FigureLink
                                            figure="delivered"
                                            destinations={branch.ids}
                                            value={branch.delivered}
                                            label={`trips delivered, ${branch.name}`}
                                            month={month}
                                            canOpen={canOpen}
                                        />
                                        {` of ${formatNumber(branch.all)} trips delivered (${branch.percent}%)`}
                                    </>
                                )}
                            </span>
                        </div>
                        <div
                            aria-hidden="true"
                            className="h-2 overflow-hidden rounded-full bg-vessel-soft"
                        >
                            <div
                                className="h-full rounded-full bg-vessel"
                                style={{ width: `${branch.percent}%` }}
                            />
                        </div>
                    </li>
                ))}
            </ul>
        </div>
    );
}
