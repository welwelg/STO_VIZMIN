import { Head, router } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { DateFilter } from '@/components/dispatch/date-filter';
import { DispatchList } from '@/components/dispatch/dispatch-list';
import { DispatchPrint } from '@/components/dispatch/dispatch-print';
import { FilterSelect } from '@/components/filter-select';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { CountTabs } from '@/components/shipments/count-tabs';
import { LiveUpdates } from '@/components/shipments/live-updates';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/dispatch';
import type { Choice, DispatchFilters, DispatchTrip, Paginated } from '@/types';

type Props = {
    trips: Paginated<DispatchTrip>;
    /** The number of trips in each tab. */
    counts: Record<string, number>;
    filters: DispatchFilters;
    today: string;
    plants: Choice[];
    destinations: Choice[];
    choices: Record<string, Choice[]>;
    dispatchedStatus: string;
};

const reloaded = ['trips', 'counts', 'filters'];

const formatDay = (date: string) =>
    new Date(`${date}T00:00:00Z`).toLocaleDateString('en-US', {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        timeZone: 'UTC',
    });

export default function DispatchIndex({
    trips,
    counts,
    filters,
    today,
    plants,
    destinations,
    choices,
    dispatchedStatus,
}: Props) {
    const { date, tab, plant, destination, status } = filters;
    const statuses = choices.warehouse_status_id;

    const urlFor = (change: Partial<DispatchFilters>) =>
        index.url({
            query: Object.fromEntries(
                Object.entries({ ...filters, ...change }).filter(
                    ([, value]) => value !== '',
                ),
            ),
        });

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
    ];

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
        {
            id: 'status',
            label: 'Status at warehouse',
            everything: 'All statuses',
            options: statuses,
            value: status,
        },
    ];

    const hasFilters = [plant, destination, status].some(Boolean);
    const emptyText: Record<string, string> = {
        waiting: 'Every trip already left.',
        '': `No trips are planned for ${formatDay(date)}.`,
        late: 'No trips are late.',
        unscheduled: 'Every trip has a dispatch schedule.',
    };
    const planTitle: Record<string, string> = {
        waiting: `Trips to dispatch, as of ${formatDay(today)}`,
        '': `Dispatch plan, ${formatDay(date)}`,
        late: `Late trips, as of ${formatDay(today)}`,
        unscheduled: `Trips without a dispatch schedule, as of ${formatDay(today)}`,
    };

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
                    <Button
                        variant="outline"
                        disabled={trips.data.length === 0}
                        onClick={() => window.print()}
                    >
                        <Printer />
                        Print
                    </Button>
                </div>

                <div className="grid items-end gap-3 @md:grid-cols-2 @5xl:grid-cols-[auto_repeat(3,minmax(0,14rem))]">
                    <DateFilter
                        date={date}
                        today={today}
                        onChange={(next) => visit({ date: next, tab: '' })}
                    />
                    {selects.map((select) => (
                        <FilterSelect
                            key={select.id}
                            {...select}
                            onChange={(next) => visit({ [select.id]: next })}
                        />
                    ))}
                </div>

                <CountTabs
                    label="Trips to show"
                    tabs={tabs}
                    counts={counts}
                    current={tab}
                    url={(next) => urlFor({ tab: next })}
                    only={reloaded}
                />

                {trips.data.length === 0 ? (
                    <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                        {hasFilters
                            ? 'No trips here match these filters.'
                            : emptyText[tab]}
                    </p>
                ) : (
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
                )}
            </div>

            <DispatchPrint
                title={planTitle[tab]}
                details={[
                    ...selects.map(
                        ({ options, value, everything }) =>
                            options.find((option) => option.value === value)
                                ?.label ?? everything,
                    ),
                    `Trips ${trips.from ?? 0} to ${trips.to ?? 0} of ${trips.total}`,
                ].join(', ')}
                trips={trips.data}
            />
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
