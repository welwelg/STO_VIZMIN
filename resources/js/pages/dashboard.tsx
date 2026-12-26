import { Head, Link, router } from '@inertiajs/react';
import { CalendarDays, Download, Lock } from 'lucide-react';
import type { ReactNode } from 'react';
import { DeliveredByBranch } from '@/components/dashboard/delivered-by-branch';
import type { Source } from '@/components/dashboard/report-table';
import {
    VesselTable,
    WarehouseTable,
} from '@/components/dashboard/report-table';
import { TripSummary } from '@/components/dashboard/trip-summary';
import { LiveUpdates } from '@/components/shipments/live-updates';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatNumber } from '@/lib/trip-counts';
import { dashboard } from '@/routes';
import { exportMethod as exportReport } from '@/routes/dashboard';
import { index as shipmentsIndex } from '@/routes/shipments';
import { index as stosIndex } from '@/routes/stos';
import type { MonthlyReport } from '@/types';

const reloaded = ['report'];

export default function Dashboard({
    report,
}: {
    report: MonthlyReport | null;
}) {
    return (
        <>
            <Head title="Dashboard" />

            <div className="@container flex min-w-0 flex-1 flex-col gap-6 p-4">
                {report ? (
                    <>
                        <LiveUpdates only={reloaded} />
                        <Report report={report} />
                    </>
                ) : (
                    <>
                        <Heading title="Dashboard" />
                        <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                            Your account cannot view reports. Ask an admin if
                            you need them.
                        </p>
                    </>
                )}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};

function Report({ report }: { report: MonthlyReport }) {
    const { month, months, plants, destinations, trips, canOpenLists } = report;

    const sourcesOf = (group: string): Source[] =>
        plants
            .filter((plant) => plant.group === group)
            .map((plant) => ({
                key: String(plant.id),
                title: plant.code ?? plant.name,
                subtitle: plant.code ? plant.name : undefined,
                plantIds: [plant.id],
            }));

    const ownPlants = sourcesOf('kalawaan_marilao');
    const tollers = sourcesOf('toller');
    const allSources: Source[] = [
        ...ownPlants,
        {
            key: 'tollers',
            title: 'Tollers',
            plantIds: tollers.flatMap((toller) => toller.plantIds),
        },
    ];

    return (
        <>
            <div className="flex flex-wrap items-center justify-between gap-4 [&>header]:mb-0">
                <Heading
                    title={
                        months.find((option) => option.value === month)
                            ?.label ?? month
                    }
                    description="Trips and STO quantity by source plant and destination"
                />
                <div className="flex flex-wrap items-center gap-3">
                    {report.isClosed && (
                        <Badge variant="secondary">
                            <Lock aria-hidden="true" />
                            Closed month
                        </Badge>
                    )}
                    <MonthMenu month={month} months={months} />
                    {report.canExport && (
                        <Button variant="outline" asChild>
                            <a href={exportReport.url({ query: { month } })}>
                                <Download />
                                Export to Excel
                            </a>
                        </Button>
                    )}
                </div>
            </div>

            <TripSummary trips={trips} month={month} canOpen={canOpenLists} />

            {trips.length === 0 && <NoTrips report={report} />}
            {report.carriedOver > 0 && <CarriedOver report={report} />}

            <ReportSection title="Kalawaan and Marilao to VisMin">
                <WarehouseTable
                    sources={ownPlants}
                    destinations={destinations}
                    trips={trips}
                    month={month}
                    canOpen={canOpenLists}
                />
                <VesselTable
                    sources={ownPlants}
                    destinations={destinations}
                    trips={trips}
                    month={month}
                    canOpen={canOpenLists}
                />
            </ReportSection>

            <ReportSection title="Tollers to VisMin">
                <WarehouseTable
                    sources={tollers}
                    destinations={destinations}
                    trips={trips}
                    month={month}
                    canOpen={canOpenLists}
                />
                <VesselTable
                    sources={tollers}
                    destinations={destinations}
                    trips={trips}
                    month={month}
                    canOpen={canOpenLists}
                />
            </ReportSection>

            <ReportSection title="All shipments to VisMin">
                <VesselTable
                    sources={allSources}
                    destinations={destinations}
                    trips={trips}
                    month={month}
                    canOpen={canOpenLists}
                />
                <DeliveredByBranch
                    destinations={destinations}
                    trips={trips}
                    month={month}
                    canOpen={canOpenLists}
                />
            </ReportSection>
        </>
    );
}

function MonthMenu({ month, months }: Pick<MonthlyReport, 'month' | 'months'>) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline">
                    <CalendarDays />
                    Change month
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuRadioGroup
                    value={month}
                    onValueChange={(next) =>
                        router.get(
                            dashboard.url({ query: { month: next } }),
                            {},
                            {
                                only: ['report'],
                                preserveState: true,
                                preserveScroll: true,
                            },
                        )
                    }
                >
                    {months.map((option) => (
                        <DropdownMenuRadioItem
                            key={option.value}
                            value={option.value}
                        >
                            {option.label}
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/** Says why the report is blank, and what is already encoded for the month. */
function NoTrips({ report }: { report: MonthlyReport }) {
    const { month, stos, canOpenLists } = report;
    const count = `${formatNumber(stos.count)} ${stos.count === 1 ? 'STO' : 'STOs'}`;

    return (
        <p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
            No trips are recorded for this month yet.
            {stos.count > 0 && (
                <>
                    {' '}
                    It has{' '}
                    {canOpenLists ? (
                        <Link
                            href={stosIndex.url({ query: { month } })}
                            className="font-medium text-foreground underline underline-offset-4"
                        >
                            {count}
                        </Link>
                    ) : (
                        count
                    )}{' '}
                    with a total quantity of {formatNumber(stos.quantity)}.
                </>
            )}
        </p>
    );
}

/** Kept out of the counts, because each trip belongs to its own month. */
function CarriedOver({ report }: { report: MonthlyReport }) {
    const { month, carriedOver, canOpenLists } = report;
    const count = `${formatNumber(carriedOver)} ${carriedOver === 1 ? 'trip' : 'trips'}`;

    return (
        <p className="text-sm text-muted-foreground">
            Not counted here:{' '}
            {canOpenLists ? (
                <Link
                    href={shipmentsIndex.url({
                        query: { month, figure: 'carried_over' },
                    })}
                    className="font-medium text-foreground underline underline-offset-4"
                >
                    {count}
                </Link>
            ) : (
                count
            )}{' '}
            carried over from earlier months.
        </p>
    );
}

function ReportSection({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="grid min-w-0 gap-3">
            <h3 className="font-semibold">{title}</h3>
            <div className="grid min-w-0 items-start gap-4 @min-[68rem]:grid-cols-2">
                {children}
            </div>
        </section>
    );
}
