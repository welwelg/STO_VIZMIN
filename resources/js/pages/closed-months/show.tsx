import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronRight,
    Container,
    Download,
    LayoutGrid,
    Table2,
    Truck,
} from 'lucide-react';
import Heading from '@/components/heading';
import { MonthStatus } from '@/components/shipments/month-status';
import { Button } from '@/components/ui/button';
import { closedMonthTotals } from '@/lib/closed-month-totals';
import { dashboard } from '@/routes';
import { index } from '@/routes/closed-months';
import { exportMethod as exportReport } from '@/routes/dashboard';
import { index as dispatchIndex } from '@/routes/dispatch';
import {
    index as shipmentsIndex,
    table as shipmentsTable,
} from '@/routes/shipments';
import type { ClosedMonth, MonthPeriod } from '@/types';

type Props = {
    folder: ClosedMonth;
    period: MonthPeriod;
    canExport: boolean;
};

export default function ClosedMonthShow({ folder, period, canExport }: Props) {
    const { permissions } = usePage().props.auth;
    const { month, label, undelivered } = folder;

    const pages = [
        {
            title: 'STO monitoring',
            description: 'Containers with the STOs inside, up to delivery',
            icon: Container,
            href: shipmentsIndex({ query: { month } }),
            permission: 'shipments.view',
        },
        {
            title: 'Dispatch plan',
            description: 'Containers by the day they were dispatched',
            icon: Truck,
            href: dispatchIndex({ query: { month, tab: 'dispatched' } }),
            permission: 'shipments.view',
        },
        {
            title: 'Full table',
            description: 'All columns, one row for each item in a container',
            icon: Table2,
            href: shipmentsTable({ query: { month, show: 'month' } }),
            permission: 'reports.view',
        },
        {
            title: 'Dashboard',
            description: 'Trips and quantity by source plant and destination',
            icon: LayoutGrid,
            href: dashboard({ query: { month } }),
            permission: 'reports.view',
        },
    ].filter(({ permission }) => permissions.includes(permission));

    return (
        <>
            <Head title={`${label}, closed month`} />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4">
                <Button variant="outline" size="sm" className="w-fit" asChild>
                    <Link href={index()}>
                        <ArrowLeft />
                        All closed months
                    </Link>
                </Button>

                <div className="flex flex-wrap items-start justify-between gap-4 [&>header]:mb-0">
                    <Heading
                        title={label}
                        description={`${closedMonthTotals(folder)}. Closed ${folder.closedAt}.`}
                    />
                    <div className="flex flex-wrap items-center gap-3">
                        <MonthStatus period={period} />
                        {canExport && (
                            <Button variant="outline" asChild>
                                <a
                                    href={exportReport.url({
                                        query: { month },
                                    })}
                                >
                                    <Download />
                                    Export to Excel
                                </a>
                            </Button>
                        )}
                    </div>
                </div>

                <ul className="grid gap-3 @2xl:grid-cols-2">
                    {pages.map(({ title, description, icon: Icon, href }) => (
                        <li key={title}>
                            <Link
                                href={href}
                                className="flex h-full items-center gap-4 rounded-xl border bg-card p-4 hover:border-vessel hover:bg-vessel-soft/30"
                            >
                                <Icon
                                    aria-hidden="true"
                                    className="size-6 shrink-0 text-vessel"
                                />
                                <span className="grid min-w-0 flex-1 gap-0.5 text-sm">
                                    <span className="text-base font-semibold">
                                        {title}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {description}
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

                {undelivered > 0 && (
                    <p className="text-sm text-muted-foreground">
                        Dates can still be saved for containers that are not
                        delivered yet. Until then, {label} also stays in the
                        Month filter of STO monitoring.
                    </p>
                )}
            </div>
        </>
    );
}

ClosedMonthShow.layout = {
    breadcrumbs: [{ title: 'Closed months', href: index() }],
};
