import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import type { FilterOption } from '@/components/filter-select';
import { FilterSelect } from '@/components/filter-select';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { ClosedMonthNotice } from '@/components/shipments/closed-month-notice';
import { LiveUpdates } from '@/components/shipments/live-updates';
import { MonitoringRows } from '@/components/shipments/monitoring-rows';
import {
    columnOwners,
    MonitoringTable,
} from '@/components/shipments/monitoring-table';
import type { ExportFile } from '@/components/shipments/table-export';
import { TableExport } from '@/components/shipments/table-export';
import { ViewSwitch } from '@/components/shipments/view-switch';
import { formatNumber } from '@/lib/trip-counts';
import { cn } from '@/lib/utils';
import { index, table } from '@/routes/shipments';
import type { Choice, MonitoringRow, Paginated, TableFilters } from '@/types';

type Props = {
    rows: Paginated<MonitoringRow>;
    /** Of all pages together. */
    totals: { rows: number; trips: number; quantity: number };
    filters: TableFilters;
    /** The titles of the columns by key, as in the Excel file. */
    labels: Record<string, string>;
    months: FilterOption[];
    /** The name of the chosen month when it is closed, or null. */
    closedMonth: string | null;
    plants: Choice[];
    destinations: Choice[];
    shippingLines: Choice[];
    pierStatuses: Choice[];
    /** Whether the rows open their container or STO. */
    canOpen: boolean;
    /** Null for a user who may not export. */
    export: { isLarge: boolean; file: ExportFile | null } | null;
};

const views: FilterOption[] = [
    { value: 'warehouse', label: 'Warehouse and dispatch' },
    { value: 'vessel', label: 'Vessel and port' },
];

const reloaded = [
    'rows',
    'totals',
    'filters',
    'months',
    'closedMonth',
    'export',
];

export default function ShipmentsTable({
    rows,
    totals,
    filters,
    labels,
    months,
    closedMonth,
    plants,
    destinations,
    shippingLines,
    pierStatuses,
    canOpen,
    export: exporting,
}: Props) {
    const [view, setView] = useState('');

    const queryFor = (change: Partial<TableFilters>) => {
        const next = { ...filters, tab: '', ...change };

        return Object.fromEntries(
            Object.entries(next).filter(
                ([key, value]) =>
                    value !== '' && (key !== 'direction' || next.sort !== ''),
            ),
        );
    };

    const urlFor = (change: Partial<TableFilters>) =>
        table.url({ query: queryFor(change) });

    const apply = (change: Partial<TableFilters>) =>
        router.get(
            urlFor(change),
            {},
            {
                only: reloaded,
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );

    return (
        <>
            <Head title="Full table" />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4">
                <LiveUpdates only={reloaded} />

                <div className="flex flex-wrap items-start justify-between gap-4 [&>header]:mb-0">
                    <Heading
                        title="STO monitoring"
                        description="All columns, one row for each item in a container"
                    />
                    <ViewSwitch
                        current="table"
                        search={filters.search}
                        month={filters.month}
                        plant={filters.plant}
                        destination={filters.destination}
                    />
                </div>

                <SearchInput
                    label="Search the table"
                    placeholder="Search STO, DR, CV or item"
                    initialValue={filters.search}
                    url={(options) =>
                        urlFor({ search: options?.query.search ?? '' })
                    }
                    only={reloaded}
                />

                <div className="grid gap-3 @sm:grid-cols-2 @2xl:grid-cols-3 @5xl:grid-cols-4 @7xl:grid-cols-7">
                    <FilterSelect
                        id="month"
                        label="Month"
                        options={months}
                        value={filters.month}
                        onChange={(month) => apply({ month })}
                    />
                    <FilterSelect
                        id="show"
                        label="Rows"
                        everything="All rows"
                        options={[
                            {
                                value: 'month',
                                label:
                                    filters.month === 'all'
                                        ? 'In a container'
                                        : 'Trips of this month',
                            },
                            { value: 'carried', label: 'Carried over' },
                            {
                                value: 'waiting',
                                label: 'Not in a container yet',
                            },
                        ]}
                        value={filters.show}
                        onChange={(show) => apply({ show })}
                    />
                    <FilterSelect
                        id="plant"
                        label="Source plant"
                        everything="All plants"
                        options={plants}
                        value={filters.plant}
                        onChange={(plant) => apply({ plant })}
                    />
                    <FilterSelect
                        id="destination"
                        label="Destination"
                        everything="All destinations"
                        options={destinations}
                        value={filters.destination}
                        onChange={(destination) => apply({ destination })}
                    />
                    <FilterSelect
                        id="line"
                        label="Shipping line"
                        everything="All shipping lines"
                        options={shippingLines}
                        value={filters.line}
                        onChange={(line) => apply({ line })}
                    />
                    <FilterSelect
                        id="pier"
                        label="Status at pier"
                        everything="All pier statuses"
                        options={pierStatuses}
                        value={filters.pier}
                        onChange={(pier) => apply({ pier })}
                    />
                    <div className="hidden @3xl:grid">
                        <FilterSelect
                            id="view"
                            label="Columns"
                            everything="All columns"
                            options={views}
                            value={view}
                            onChange={setView}
                        />
                    </div>
                </div>

                {closedMonth && (
                    <ClosedMonthNotice
                        month={filters.month}
                        label={closedMonth}
                        currentUrl={table.url()}
                    />
                )}

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm">
                        <strong>{formatNumber(totals.rows)}</strong>{' '}
                        {totals.rows === 1 ? 'row' : 'rows'},{' '}
                        <strong>{formatNumber(totals.trips)}</strong>{' '}
                        {totals.trips === 1 ? 'trip' : 'trips'}, total qty{' '}
                        <strong>{formatNumber(totals.quantity)}</strong>
                    </p>
                    {exporting && (
                        <TableExport
                            query={queryFor({})}
                            isLarge={exporting.isLarge}
                            isEmpty={totals.rows === 0}
                            file={exporting.file}
                        />
                    )}
                </div>

                {rows.data.length === 0 ? (
                    <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                        Nothing matches. Clear the search or choose another
                        month or filter.
                    </p>
                ) : (
                    <>
                        <div className="hidden min-w-0 gap-4 @3xl:grid">
                            <p className="flex flex-wrap gap-x-5 gap-y-1 text-sm text-muted-foreground">
                                <span>Filled in by:</span>
                                {Object.values(columnOwners).map((owner) => (
                                    <span
                                        key={owner.label}
                                        className="flex items-center gap-1.5"
                                    >
                                        <span
                                            aria-hidden="true"
                                            className={cn(
                                                'size-3 rounded-sm',
                                                owner.className,
                                            )}
                                        />
                                        {owner.label}
                                    </span>
                                ))}
                            </p>
                            <MonitoringTable
                                rows={rows.data}
                                labels={labels}
                                view={view}
                                sort={filters.sort}
                                direction={filters.direction}
                                onSort={(sort, direction) =>
                                    apply({ sort, direction })
                                }
                                canOpen={canOpen}
                            />
                        </div>
                        <MonitoringRows
                            rows={rows.data}
                            canOpen={canOpen}
                            className="@3xl:hidden"
                        />
                        <Pagination page={rows} only={reloaded} />
                    </>
                )}
            </div>
        </>
    );
}

ShipmentsTable.layout = {
    breadcrumbs: [
        {
            title: 'STO monitoring',
            href: index(),
        },
        {
            title: 'Full table',
            href: table(),
        },
    ],
};
