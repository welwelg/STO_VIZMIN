import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { formatDay } from '@/lib/format-day';
import type { DispatchedDay } from '@/types';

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
            {days.map(({ date, trips, statuses }) => (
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
                        <p className="wrap-anywhere tabular-nums">
                            {statuses
                                .map(
                                    ({ name, total }) =>
                                        `${total.toLocaleString('en-US')} ${name}`,
                                )
                                .join(', ')}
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
