import { Head, Link, router } from '@inertiajs/react';
import { ChevronRight, FileUp, Plus } from 'lucide-react';
import type { FilterOption } from '@/components/filter-select';
import { FilterSelect } from '@/components/filter-select';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { ClosedMonthNotice } from '@/components/shipments/closed-month-notice';
import { CountTabs } from '@/components/shipments/count-tabs';
import { LiveUpdates } from '@/components/shipments/live-updates';
import { MonthStatus } from '@/components/shipments/month-status';
import { MonthsToClose } from '@/components/shipments/months-to-close';
import { ShipmentRoute } from '@/components/shipments/shipment-route';
import { VesselName } from '@/components/shipments/vessel-name';
import { ViewSwitch } from '@/components/shipments/view-switch';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatNumber } from '@/lib/trip-counts';
import { index as replens } from '@/routes/replens';
import { dashboard } from '@/routes';
import { create, index, show } from '@/routes/shipments';
import type {
    Choice,
    MonthPeriod,
    Paginated,
    ReportFigure,
    ShipmentFilters,
    ShipmentSummary,
} from '@/types';

type Props = {
    shipments: Paginated<ShipmentSummary>;
    /** The number of containers in each tab. */
    counts: Record<string, number>;
    filters: ShipmentFilters & ReportFigure;
    /** The number of the dashboard that was opened, or null. */
    report: {
        figure: string;
        plants: string;
        destinations: string;
        trips: number;
        quantity: number;
    } | null;
    months: FilterOption[];
    /** The chosen month, or null for all months. */
    period: MonthPeriod | null;
    /** Months that are over but still open. Empty for who cannot close them. */
    monthsToClose: FilterOption[];
    /** Containers of earlier months that go on in the chosen one. */
    carriedOver: number;
    plants: Choice[];
    destinations: Choice[];
    canCreate: boolean;
    /** Whether this user may upload the Planner's file. */
    canUpload: boolean;
};

const tabs = [
    { value: '', label: 'All' },
    { value: 'action', label: 'Needs action' },
    { value: 'at_origin_port', label: 'At port of origin' },
    { value: 'in_transit', label: 'In transit to destination port' },
    { value: 'at_destination_port', label: 'At destination port' },
    { value: 'delivered', label: 'Delivered' },
];

const reloaded = [
    'shipments',
    'counts',
    'filters',
    'report',
    'months',
    'period',
    'monthsToClose',
    'carriedOver',
];

export default function ShipmentsIndex({
    shipments,
    counts,
    filters,
    report,
    months,
    period,
    monthsToClose,
    carriedOver,
    plants,
    destinations,
    canCreate,
    canUpload,
}: Props) {
    const { search, month, tab, plant, destination } = filters;

    const urlFor = (change: Partial<ShipmentFilters>) => {
        const next = { search, month, tab, plant, destination, ...change };

        return index.url({
            query: {
                month: next.month,
                ...(next.tab && { tab: next.tab }),
                ...(next.search && { search: next.search }),
                ...(next.plant && { plant: next.plant }),
                ...(next.destination && { destination: next.destination }),
                ...(filters.figure && {
                    figure: filters.figure,
                    plants: filters.plants,
                    destinations: filters.destinations,
                }),
            },
        });
    };

    const selects = [
        {
            id: 'plant',
            label: 'Source plant',
            everything: 'All plants',
            options: plants,
            value: plant,
        },
        {
            id: 'destination',
            label: 'Destination',
            everything: 'All destinations',
            options: destinations,
            value: destination,
        },
    ];

    return (
        <>
            <Head title="STO monitoring" />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4">
                <LiveUpdates only={reloaded} />

                <div className="flex flex-wrap items-start justify-between gap-4 [&>header]:mb-0">
                    <Heading
                        title="STO monitoring"
                        description="Containers with the STOs inside, from booking to delivery"
                    />
                    <div className="flex flex-wrap gap-3">
                        <ViewSwitch
                            current="list"
                            search={search}
                            month={month}
                            plant={plant}
                            destination={destination}
                        />
                        {canUpload && (
                            <Button variant="outline" asChild>
                                <Link href={replens()}>
                                    <FileUp />
                                    Upload replen
                                </Link>
                            </Button>
                        )}
                        {canCreate && (
                            <Button asChild>
                                <Link href={create()}>
                                    <Plus />
                                    Add container
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <div className="flex flex-wrap items-end gap-3">
                    <div className="w-full max-w-sm @5xl:w-auto @5xl:min-w-48 @5xl:flex-1">
                        <SearchInput
                            label="Search containers"
                            placeholder="Search STO, DR, CV or item"
                            initialValue={search}
                            url={(options) =>
                                urlFor({ search: options?.query.search ?? '' })
                            }
                            only={reloaded}
                        />
                    </div>
                    <div className="w-full @md:w-56 @5xl:w-44">
                        <FilterSelect
                            id="month"
                            label="Month"
                            options={months}
                            value={month}
                            onChange={(next) =>
                                router.get(
                                    urlFor({ month: next }),
                                    {},
                                    {
                                        preserveState: true,
                                        preserveScroll: true,
                                    },
                                )
                            }
                        />
                    </div>
                    {selects
                        .filter(({ options }) => options.length > 1)
                        .map((select) => (
                            <div
                                key={select.id}
                                className="w-full @md:w-56 @5xl:w-44"
                            >
                                <FilterSelect
                                    {...select}
                                    onChange={(next) =>
                                        router.get(
                                            urlFor({ [select.id]: next }),
                                            {},
                                            {
                                                only: reloaded,
                                                preserveState: true,
                                                preserveScroll: true,
                                            },
                                        )
                                    }
                                />
                            </div>
                        ))}
                    {period && <MonthStatus period={period} />}
                </div>

                {period?.isClosed && !report && (
                    <ClosedMonthNotice
                        month={period.month}
                        label={period.label}
                        currentUrl={index.url()}
                    />
                )}
                {carriedOver > 0 && !report && !period?.isClosed && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card px-4 py-3 text-sm">
                        <p className="min-w-0">
                            <span className="font-semibold">
                                {formatNumber(carriedOver)}{' '}
                                {carriedOver === 1 ? 'container' : 'containers'}{' '}
                                carried over from earlier months.
                            </span>{' '}
                            Not in this list, because each one stays in its own
                            month.
                        </p>
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={index({
                                    query: { month, figure: 'carried_over' },
                                })}
                            >
                                Show carried over
                            </Link>
                        </Button>
                    </div>
                )}
                <MonthsToClose
                    months={monthsToClose.filter(
                        ({ value }) => value !== month,
                    )}
                />

                {report && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-vessel-soft/30 p-4 text-sm">
                        <div className="min-w-0 wrap-anywhere">
                            <p className="font-semibold">
                                {report.figure}: {formatNumber(report.trips)}{' '}
                                {report.trips === 1 ? 'trip' : 'trips'}, qty{' '}
                                {formatNumber(report.quantity)}
                            </p>
                            <p className="text-muted-foreground">
                                {report.plants || 'All plants'} to{' '}
                                {report.destinations || 'all destinations'}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <Link
                                    href={dashboard({
                                        query: {
                                            month:
                                                month === 'all'
                                                    ? undefined
                                                    : month,
                                        },
                                    })}
                                >
                                    Back to dashboard
                                </Link>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={index({ query: { month } })}>
                                    Show all containers
                                </Link>
                            </Button>
                        </div>
                    </div>
                )}

                <CountTabs
                    label="Containers to show"
                    tabs={tabs}
                    counts={counts}
                    current={tab}
                    url={(next) => urlFor({ tab: next })}
                    only={reloaded}
                />

                {shipments.data.length === 0 ? (
                    <div className="grid justify-items-center gap-3 rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                        <p>
                            {search || plant || destination
                                ? 'No containers here match your search and filter.'
                                : 'No containers here yet.'}
                        </p>
                        {search && month !== 'all' && (
                            <Button variant="outline" asChild>
                                <Link href={urlFor({ month: 'all', tab: '' })}>
                                    Search all months
                                </Link>
                            </Button>
                        )}
                    </div>
                ) : (
                    <>
                        <div>
                            <div
                                aria-hidden="true"
                                className="hidden grid-cols-[13rem_minmax(0,1fr)_13rem_1rem] gap-5 px-5 pb-2 text-sm text-muted-foreground @3xl:grid @min-[60rem]:grid-cols-[11rem_minmax(0,1fr)_18rem_13rem_1rem]"
                            >
                                <span>CV No. and vessel</span>
                                <span>Source plant, destination and STOs</span>
                                <span className="hidden @min-[60rem]:block">
                                    Journey
                                </span>
                                <span>Status</span>
                            </div>
                            <ul className="grid gap-2">
                                {shipments.data.map((shipment) => (
                                    <li key={shipment.id}>
                                        <ShipmentRow shipment={shipment} />
                                    </li>
                                ))}
                            </ul>
                        </div>
                        <Pagination page={shipments} only={reloaded} />
                    </>
                )}
            </div>
        </>
    );
}

ShipmentsIndex.layout = {
    breadcrumbs: [
        {
            title: 'STO monitoring',
            href: index(),
        },
    ],
};

function ShipmentRow({ shipment }: { shipment: ShipmentSummary }) {
    const routeOf = ({ plant, destination }: ShipmentSummary['stos'][number]) =>
        `${plant} to ${destination}`;
    // The STOs of one route are together, under its plant and destination.
    const routes = [
        ...new Map(shipment.stos.map((sto) => [routeOf(sto), sto])),
    ];

    return (
        <Link
            href={show(shipment.id)}
            className="grid min-h-16 grid-cols-[minmax(0,1fr)_1rem] items-center gap-x-5 gap-y-2 rounded-xl border bg-card px-5 py-3 hover:border-vessel hover:bg-vessel-soft/30 @3xl:grid-cols-[13rem_minmax(0,1fr)_13rem_1rem] @min-[60rem]:grid-cols-[11rem_minmax(0,1fr)_18rem_13rem_1rem]"
        >
            <span className="grid min-w-0">
                <span className="text-sm wrap-anywhere">
                    {shipment.cvRef ? (
                        <span className="font-semibold">{shipment.cvRef}</span>
                    ) : (
                        <span className="text-muted-foreground">No CV yet</span>
                    )}
                </span>
                {shipment.vessel && <VesselName name={shipment.vessel} />}
                {shipment.carriedFrom && (
                    <span className="text-xs text-muted-foreground">
                        Carried over from {shipment.carriedFrom}
                    </span>
                )}
            </span>
            <span className="col-start-1 grid min-w-0 gap-1.5 @3xl:col-start-auto">
                {routes.map(([route, { plant, destination }]) => (
                    <span key={route} className="grid min-w-0 gap-1">
                        <span className="text-sm wrap-anywhere">
                            <span className="font-semibold">{plant}</span> to{' '}
                            {destination}
                        </span>
                        {shipment.stos
                            .filter((sto) => routeOf(sto) === route)
                            .map(({ number, drs }) => (
                                <span
                                    key={number}
                                    className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5"
                                >
                                    <span className="rounded-md bg-vessel-soft px-2.5 py-0.5 text-sm wrap-anywhere tabular-nums">
                                        <span className="sr-only">STO </span>
                                        {number}
                                    </span>
                                    <span className="min-w-0 text-xs wrap-anywhere text-muted-foreground tabular-nums">
                                        DR{' '}
                                        {drs
                                            .map((dr) => dr ?? 'to follow')
                                            .join(', ')}
                                    </span>
                                </span>
                            ))}
                    </span>
                ))}
            </span>
            <ShipmentRoute
                shipment={shipment}
                className="col-start-1 max-w-80 @3xl:col-span-2 @3xl:col-start-2 @3xl:row-start-2 @min-[60rem]:col-span-1 @min-[60rem]:col-start-3 @min-[60rem]:row-start-1"
            />
            <span className="col-start-1 grid justify-items-start gap-1 @3xl:col-start-3 @3xl:row-start-1 @min-[60rem]:col-start-4">
                <Badge variant="outline">{shipment.status}</Badge>
                {shipment.action && (
                    <span className="text-xs font-medium text-red-700 dark:text-red-400">
                        {shipment.action}
                    </span>
                )}
                {shipment.cvToReview && (
                    <span className="text-xs font-medium text-red-700 dark:text-red-400">
                        Same CV, to be reviewed
                    </span>
                )}
            </span>
            <ChevronRight
                aria-hidden="true"
                className="col-start-2 row-start-1 row-end-5 size-4 text-muted-foreground @3xl:col-start-4 @3xl:row-end-auto @min-[60rem]:col-start-5"
            />
        </Link>
    );
}
