import { Head, Link, router } from '@inertiajs/react';
import { ChevronDown, Printer } from 'lucide-react';
import { useId, useState } from 'react';
import { DateFilter } from '@/components/dispatch/date-filter';
import { DispatchList } from '@/components/dispatch/dispatch-list';
import { DispatchedDays } from '@/components/dispatch/dispatched-days';
import { DispatchPrint } from '@/components/dispatch/dispatch-print';
import { DispatchSummary } from '@/components/dispatch/dispatch-summary';
import { LoadingPlanExport } from '@/components/dispatch/loading-plan-export';
import type { FilterOption } from '@/components/filter-select';
import { FilterSelect } from '@/components/filter-select';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { ClosedMonthNotice } from '@/components/shipments/closed-month-notice';
import { CountTabs } from '@/components/shipments/count-tabs';
import { LiveUpdates } from '@/components/shipments/live-updates';
import { Button } from '@/components/ui/button';
import { formatDay } from '@/lib/format-day';
import { cn } from '@/lib/utils';
import { index, loadingPlan } from '@/routes/dispatch';
import type {
    Choice,
    DispatchedDay,
    DispatchFilters,
    DispatchSummary as Summary,
    DispatchTrip,
    LoadingPlan,
    Paginated,
} from '@/types';

type Props = {
    /** Left out in the dispatched tab, until a day is opened. */
    trips: Paginated<DispatchTrip> | null;
    /** Only in the dispatched tab. */
    days: Paginated<DispatchedDay> | null;
    /** The number of trips in each tab. */
    counts: Record<string, number>;
    summary: Summary;
    filters: DispatchFilters;
    /** The Excel files of the list. Null when the user may not export. */
    loadingPlans: LoadingPlan[] | null;
    /** Containers still to dispatch that are not in the chosen month. */
    otherMonths: number;
    months: FilterOption[];
    /** The name of the chosen month when it is closed, or null. */
    closedMonth: string | null;
    today: string;
    plants: Choice[];
    destinations: Choice[];
    choices: Record<string, Choice[]>;
    dispatchedStatus: string;
};

const reloaded = [
    'trips',
    'days',
    'counts',
    'summary',
    'filters',
    'loadingPlans',
    'otherMonths',
    'months',
    'closedMonth',
];

export default function DispatchIndex({
    trips,
    days,
    counts,
    summary,
    filters,
    loadingPlans,
    otherMonths,
    months,
    closedMonth,
    today,
    plants,
    destinations,
    choices,
    dispatchedStatus,
}: Props) {
    const [showPlants, setShowPlants] = useState(false);
    const summaryId = useId();
    const { search, month, date, tab, dispatched, plant, destination, status } =
        filters;
    const isDispatched = tab === 'dispatched';
    const list = trips ?? days;
    const statuses = choices.warehouse_status_id;

    const queryFor = (change: Partial<DispatchFilters>) =>
        Object.fromEntries(
            Object.entries({ ...filters, ...change }).filter(
                ([, value]) => value !== '',
            ),
        );
    const urlFor = (change: Partial<DispatchFilters>) =>
        index.url({ query: queryFor(change) });

    const visit = (change: Partial<DispatchFilters>) =>
        router.get(
            urlFor(change),
            {},
            { only: reloaded, preserveState: true, preserveScroll: true },
        );

    const tabs = [
        { value: 'waiting', label: 'To dispatch' },
        { value: '', label: formatDay(date) },
        { value: 'late', label: 'Late' },
        { value: 'unscheduled', label: 'No schedule yet' },
        { value: 'dispatched', label: 'Dispatched' },
    ];

    const selects = [
        {
            id: 'month',
            label: 'Month',
            options: months,
            value: month,
        },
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
        {
            id: 'status',
            label: 'Status at warehouse',
            everything: 'All statuses',
            options: statuses,
            value: status,
        },
    ];

    const hasFilters = [search, plant, destination, status].some(Boolean);
    /** A search can find a container that is in another tab. */
    const foundIn = search
        ? tabs.filter(({ value }) => value !== tab && counts[value] > 0)
        : [];
    const emptyText: Record<string, string> = {
        waiting:
            summary.total === 0
                ? 'No containers in this month yet.'
                : 'Every trip already left.',
        '': `No trips are planned for ${formatDay(date)}.`,
        late: 'No trips are late.',
        unscheduled: 'Every trip has a dispatch schedule.',
        dispatched: dispatched
            ? `No containers were dispatched on ${formatDay(dispatched)}.`
            : 'No containers were dispatched yet.',
    };
    const planTitle: Record<string, string> = {
        waiting: `Trips to dispatch, as of ${formatDay(today)}`,
        '': `Dispatch plan, ${formatDay(date)}`,
        late: `Late trips, as of ${formatDay(today)}`,
        unscheduled: `Trips without a dispatch schedule, as of ${formatDay(today)}`,
        dispatched: `Dispatched containers, ${dispatched && formatDay(dispatched)}`,
    };

    const tripList = trips && trips.data.length > 0 && (
        <>
            <DispatchList
                // Another list starts with nothing selected.
                key={`${urlFor({})} ${trips.current_page}`}
                trips={trips.data}
                choices={choices}
                dispatchedStatus={dispatchedStatus}
            />
            <Pagination page={trips} only={reloaded} />
        </>
    );

    return (
        <>
            <Head title="Dispatch plan" />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4 print:hidden">
                <LiveUpdates only={reloaded} />

                <div className="flex flex-wrap items-start justify-between gap-4 [&>header]:mb-0">
                    <Heading
                        title="Dispatch plan"
                        description="Trips by dispatch date, with the containers of each replen upload. A change here applies to every STO inside. Nothing is saved until you press Save changes."
                    />
                    <div className="flex flex-wrap gap-3">
                        {trips && loadingPlans && (
                            <LoadingPlanExport
                                plans={loadingPlans}
                                url={(plan) =>
                                    loadingPlan.url({
                                        query: { ...queryFor({}), plan },
                                    })
                                }
                            />
                        )}
                        {trips && (
                            <Button
                                variant="outline"
                                disabled={trips.data.length === 0}
                                onClick={() => window.print()}
                            >
                                <Printer />
                                Print
                            </Button>
                        )}
                        <Button
                            variant="outline"
                            aria-expanded={showPlants}
                            aria-controls={summaryId}
                            onClick={() => setShowPlants(!showPlants)}
                            className="@4xl:hidden"
                        >
                            {showPlants ? 'Hide' : 'Show'} quantity by plant
                            <ChevronDown
                                className={cn(showPlants && 'rotate-180')}
                            />
                        </Button>
                    </div>
                </div>

                {closedMonth && (
                    <ClosedMonthNotice
                        month={month}
                        label={closedMonth}
                        currentUrl={index.url()}
                    />
                )}

                <DispatchSummary
                    id={summaryId}
                    summary={summary}
                    showPlants={showPlants}
                />

                <div className="grid grid-cols-2 items-end gap-3 @2xl:grid-cols-4 @5xl:grid-cols-[max-content_repeat(4,minmax(0,1fr))]">
                    {isDispatched ? (
                        <DateFilter
                            key="dispatched"
                            label="Tracking date"
                            past
                            date={dispatched}
                            today={today}
                            onChange={(next) => visit({ dispatched: next })}
                        />
                    ) : (
                        <DateFilter
                            key="plan"
                            label="Dispatch date"
                            date={date}
                            today={today}
                            onChange={(next) => visit({ date: next, tab: '' })}
                        />
                    )}
                    {selects.map((select) => (
                        <FilterSelect
                            key={select.id}
                            {...select}
                            onChange={(next) => visit({ [select.id]: next })}
                        />
                    ))}
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <CountTabs
                        label="Trips to show"
                        tabs={tabs}
                        counts={counts}
                        current={tab}
                        url={(next) => urlFor({ tab: next, dispatched: '' })}
                        only={reloaded}
                    />
                    <div className="w-full @2xl:w-72">
                        <SearchInput
                            label="Search containers"
                            placeholder="Search STO, DR, CV or item"
                            initialValue={search}
                            // The days with a match are listed, so none is open.
                            url={(options) =>
                                urlFor({
                                    search: options?.query.search ?? '',
                                    dispatched: '',
                                })
                            }
                            only={reloaded}
                        />
                    </div>
                </div>

                {otherMonths > 0 && !isDispatched && !closedMonth && (
                    <p className="text-sm text-muted-foreground">
                        {otherMonths}{' '}
                        {otherMonths === 1 ? 'container' : 'containers'} to
                        dispatch in another month.{' '}
                        <Link
                            href={urlFor({ month: 'all' })}
                            only={reloaded}
                            preserveState
                            className="font-medium text-foreground underline underline-offset-4"
                        >
                            Show all months
                        </Link>
                    </p>
                )}

                {list?.data.length === 0 && (
                    <div className="grid justify-items-center gap-3 rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                        <p>
                            {search
                                ? `No containers here match “${search}”${foundIn.length > 0 ? ', but another list has it.' : '.'}`
                                : hasFilters
                                  ? 'No trips here match these filters.'
                                  : emptyText[tab]}
                        </p>
                        {search && (foundIn.length > 0 || month !== 'all') && (
                            <div className="flex flex-wrap justify-center gap-2">
                                {foundIn.map(({ value, label }) => (
                                    <Button
                                        key={value}
                                        variant="outline"
                                        size="sm"
                                        asChild
                                    >
                                        <Link
                                            href={urlFor({
                                                tab: value,
                                                dispatched: '',
                                            })}
                                            only={reloaded}
                                            preserveState
                                            preserveScroll
                                        >
                                            {label} {counts[value]}
                                        </Link>
                                    </Button>
                                ))}
                                {month !== 'all' && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link
                                            href={urlFor({ month: 'all' })}
                                            only={reloaded}
                                            preserveState
                                            preserveScroll
                                        >
                                            Search all months
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        )}
                    </div>
                )}
                {!isDispatched && tripList}
                {days && days.data.length > 0 && (
                    <>
                        <DispatchedDays
                            days={days.data}
                            openDay={dispatched}
                            url={(day) => urlFor({ dispatched: day })}
                            only={reloaded}
                        >
                            {tripList}
                        </DispatchedDays>
                        {days.last_page > 1 && (
                            <Pagination page={days} only={reloaded} />
                        )}
                    </>
                )}
            </div>

            {trips && (
                <DispatchPrint
                    title={planTitle[tab]}
                    details={[
                        ...selects.map(
                            ({ options, value, everything }) =>
                                options.find((option) => option.value === value)
                                    ?.label ?? everything,
                        ),
                        ...(search ? [`Search: ${search}`] : []),
                        `Trips ${trips.from ?? 0} to ${trips.to ?? 0} of ${trips.total}`,
                    ].join(', ')}
                    trips={trips.data}
                />
            )}
        </>
    );
}

DispatchIndex.layout = {
    breadcrumbs: [
        {
            title: 'Dispatch plan',
            href: index(),
        },
    ],
};
