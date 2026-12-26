import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { formatDay } from '@/lib/format-day';
import type { DispatchedDay, NamedTotal } from '@/types';

/** Such as "3 Kalawaan (DM01), 5 Marilao (NL01)". */
const listTotals = (totals: NamedTotal[]) =>
    totals
        .map(({ name, total }) => `${total.toLocaleString('en-US')} ${name}`)
        .join(', ');

/** One line for each day that containers left. Open shows those of the day. */
export function DispatchedDays({
    days,
    url,
    only,
}: {
    days: DispatchedDay[];
    url: (date: string) => string;
    /** The props to reload when a day opens. */
    only: string[];
}) {
    return (
        <ul className="divide-y rounded-xl border bg-card text-sm">
            {days.map(({ date, trips, plants, statuses }) => (
                <li
                    key={date}
                    className="flex items-center justify-between gap-3 p-4"
                >
                    <div className="min-w-0">
                        <h3 className="font-medium">{formatDay(date)}</h3>
                        <p className="text-muted-foreground tabular-nums">
                            {trips.toLocaleString('en-US')}{' '}
                            {trips === 1 ? 'container' : 'containers'}
                        </p>
                        <p className="font-bold wrap-anywhere tabular-nums">
                            {listTotals(plants)}
                        </p>
                        <p className="wrap-anywhere tabular-nums">
                            <span className="text-muted-foreground">Now:</span>{' '}
                            {listTotals(statuses)}
                        </p>
                    </div>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={url(date)} only={only} preserveState>
                            Open
                            <span className="sr-only">{formatDay(date)}</span>
                        </Link>
                    </Button>
                </li>
            ))}
        </ul>
    );
}
