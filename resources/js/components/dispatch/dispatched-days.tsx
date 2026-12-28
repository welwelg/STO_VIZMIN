import { Link } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { useRef, useState } from 'react';
import { RowsShape } from '@/components/page-skeleton';
import { formatDay } from '@/lib/format-day';
import { cn } from '@/lib/utils';
import type { DispatchedDay, NamedTotal } from '@/types';

/** Such as "3 Kalawaan (DM01), 5 Marilao (NL01)". */
const listTotals = (totals: NamedTotal[]) =>
    totals
        .map(({ name, total }) => `${total.toLocaleString('en-US')} ${name}`)
        .join(', ');

/**
 * One line for each day that containers left. Click it to open or close its
 * containers. The other days stay in the list.
 */
export function DispatchedDays({
    days,
    openDay,
    url,
    only,
    children,
}: {
    days: DispatchedDay[];
    /** Blank when every day is closed. */
    openDay: string;
    /** The page with this day open, or with every day closed when it is blank. */
    url: (date: string) => string;
    /** The props to reload when a day opens. */
    only: string[];
    /** The containers of the open day. */
    children: ReactNode;
}) {
    return (
        <ul className="grid gap-3">
            {days.map((day) => {
                const isOpen = day.date === openDay;

                return (
                    <Day
                        key={day.date}
                        day={day}
                        isOpen={isOpen}
                        href={url(isOpen ? '' : day.date)}
                        only={only}
                    >
                        {isOpen && children}
                    </Day>
                );
            })}
        </ul>
    );
}

function Day({
    day: { date, trips, plants },
    isOpen,
    href,
    only,
    children,
}: {
    day: DispatchedDay;
    isOpen: boolean;
    href: string;
    only: string[];
    children: ReactNode;
}) {
    const item = useRef<HTMLLIElement>(null);
    const [isLoading, setIsLoading] = useState(false);

    return (
        <li ref={item} className="grid min-w-0 gap-3">
            <Link
                href={href}
                only={only}
                preserveState
                preserveScroll
                // A longer day above it can close at the same time.
                onSuccess={() =>
                    item.current?.firstElementChild?.scrollIntoView({
                        block: 'nearest',
                    })
                }
                onStart={() => setIsLoading(true)}
                onFinish={() => setIsLoading(false)}
                aria-expanded={isOpen}
                className={cn(
                    'flex items-center justify-between gap-3 rounded-xl border bg-card p-4 text-sm hover:border-vessel hover:bg-vessel-soft/30',
                    isOpen && 'border-vessel bg-vessel-soft/30',
                )}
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
                </div>
                <ChevronDown
                    aria-hidden="true"
                    className={cn(
                        'size-4 shrink-0 text-muted-foreground',
                        isOpen && 'rotate-180',
                    )}
                />
            </Link>
            {isLoading && !isOpen && (
                <div
                    aria-hidden="true"
                    className="motion-reduce:**:animate-none"
                >
                    <RowsShape count={Math.min(trips, 5)} />
                </div>
            )}
            {children}
        </li>
    );
}
