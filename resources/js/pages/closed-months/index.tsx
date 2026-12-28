import { Head, Link } from '@inertiajs/react';
import { ChevronRight, Folder } from 'lucide-react';
import type { FilterOption } from '@/components/filter-select';
import Heading from '@/components/heading';
import { MonthsToClose } from '@/components/shipments/months-to-close';
import { closedMonthTotals } from '@/lib/closed-month-totals';
import { index, show } from '@/routes/closed-months';
import type { ClosedMonth } from '@/types';

type Props = {
    /** Newest first. */
    months: ClosedMonth[];
    /** Months that are over but still open. Empty for who cannot close them. */
    monthsToClose: FilterOption[];
};

export default function ClosedMonthsIndex({ months, monthsToClose }: Props) {
    return (
        <>
            <Head title="Closed months" />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4 [&>header]:mb-0">
                <Heading
                    title="Closed months"
                    description="STO monitoring and the dispatch plan of each month that is done"
                />

                <MonthsToClose months={monthsToClose} />

                {months.length === 0 ? (
                    <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                        No closed months yet. A month comes here after it is
                        closed in STO monitoring.
                    </p>
                ) : (
                    <ul className="grid gap-3 @2xl:grid-cols-2 @5xl:grid-cols-3">
                        {months.map((folder) => (
                            <li key={folder.month}>
                                <Link
                                    href={show(folder.month)}
                                    className="flex h-full items-center gap-4 rounded-xl border bg-card p-4 hover:border-vessel hover:bg-vessel-soft/30"
                                >
                                    <Folder
                                        aria-hidden="true"
                                        className="size-8 shrink-0 text-vessel"
                                    />
                                    <span className="grid min-w-0 flex-1 gap-0.5 text-sm">
                                        <span className="text-base font-semibold">
                                            {folder.label}
                                        </span>
                                        <span className="tabular-nums">
                                            {closedMonthTotals(folder)}
                                        </span>
                                        <span className="text-muted-foreground">
                                            Closed {folder.closedAt}
                                        </span>
                                    </span>
                                    <ChevronRight
                                        aria-hidden="true"
                                        className="size-4 shrink-0 text-muted-foreground"
                                    />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

ClosedMonthsIndex.layout = {
    breadcrumbs: [{ title: 'Closed months', href: index() }],
};
