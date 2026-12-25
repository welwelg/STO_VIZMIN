import { Head, Link, router } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import { useState } from 'react';
import type { FilterOption } from '@/components/filter-select';
import { FilterSelect } from '@/components/filter-select';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { LiveUpdates } from '@/components/shipments/live-updates';
import { ViewSwitch } from '@/components/shipments/view-switch';
import { cn } from '@/lib/utils';
import { index, show, table } from '@/routes/shipments';
import { show as showSto } from '@/routes/stos';
import type { Choice, Paginated, ShipmentFilters } from '@/types';

type Row = {
    key: string;
    /** Null for an item that is not on a trip yet. */
    shipmentId: number | null;
    stoId: number;
    values: Record<string, string | null>;
};

type Props = {
    rows: Paginated<Row>;
    filters: ShipmentFilters;
    months: FilterOption[];
    destinations: Choice[];
    shippingLines: Choice[];
    pierStatuses: Choice[];
};

type Owner = 'luzon' | 'sap' | 'branch';

type Column = {
    key: string;
    label: string;
    width: number;
    /** Who fills it in. */
    owner: Owner;
    /** The shorter views it is in. Without this it is in every view. */
    views?: string[];
};

/** The 35 columns of the Excel file, in the same order. */
const columns: Column[] = [
    { key: 'item', label: 'Item code', width: 100, owner: 'luzon' },
    {
        key: 'description',
        label: 'Product description',
        width: 230,
        owner: 'luzon',
    },
    { key: 'sto', label: 'STO #', width: 120, owner: 'luzon' },
    { key: 'dr', label: 'DR #', width: 110, owner: 'luzon' },
    { key: 'quantity', label: 'STO qty', width: 85, owner: 'luzon' },
    { key: 'plant', label: 'Source plant', width: 115, owner: 'luzon' },
    { key: 'destination', label: 'Destination', width: 125, owner: 'luzon' },
    { key: 'line', label: 'Shipping line', width: 120, owner: 'luzon' },
    {
        key: 'cv',
        label: 'CV Ref.',
        width: 165,
        owner: 'sap',
        views: ['warehouse', 'vessel'],
    },
    {
        key: 'trips',
        label: '# of trips',
        width: 90,
        owner: 'luzon',
        views: ['warehouse'],
    },
    {
        key: 'vessel',
        label: 'Vessel',
        width: 150,
        owner: 'luzon',
        views: ['vessel'],
    },
    { key: 'etd', label: 'ETD', width: 115, owner: 'luzon', views: ['vessel'] },
    {
        key: 'eta',
        label: 'ETA port',
        width: 115,
        owner: 'luzon',
        views: ['vessel'],
    },
    {
        key: 'latestEtd',
        label: 'Latest ETD',
        width: 115,
        owner: 'luzon',
        views: ['vessel'],
    },
    {
        key: 'latestEta',
        label: 'Latest ETA port',
        width: 130,
        owner: 'luzon',
        views: ['vessel'],
    },
    { key: 'atd', label: 'ATD', width: 115, owner: 'luzon', views: ['vessel'] },
    {
        key: 'ata',
        label: 'ATA port',
        width: 115,
        owner: 'branch',
        views: ['vessel'],
    },
    {
        key: 'discharged',
        label: 'Discharged date',
        width: 135,
        owner: 'branch',
        views: ['vessel'],
    },
    {
        key: 'pier',
        label: 'Status at pier',
        width: 180,
        owner: 'branch',
        views: ['vessel'],
    },
    {
        key: 'trucker',
        label: 'Trucker',
        width: 120,
        owner: 'luzon',
        views: ['warehouse'],
    },
    {
        key: 'plate',
        label: 'Plate #',
        width: 110,
        owner: 'luzon',
        views: ['warehouse'],
    },
    {
        key: 'warehouse',
        label: 'Status at warehouse',
        width: 165,
        owner: 'luzon',
        views: ['warehouse'],
    },
    {
        key: 'rdd',
        label: 'CRITICAL-RDD',
        width: 180,
        owner: 'luzon',
        views: ['warehouse', 'vessel'],
    },
    {
        key: 'sd',
        label: 'SD Ref. (2nd leg)',
        width: 145,
        owner: 'sap',
        views: ['vessel'],
    },
    {
        key: 'schedule',
        label: 'Dispatch schedule',
        width: 150,
        owner: 'luzon',
        views: ['warehouse'],
    },
    {
        key: 'transmittal',
        label: 'Transmittal date',
        width: 140,
        owner: 'luzon',
        views: ['warehouse'],
    },
    {
        key: 'stoDate',
        label: 'STO date',
        width: 115,
        owner: 'luzon',
        views: ['warehouse'],
    },
    {
        key: 'booking',
        label: 'Booking date',
        width: 120,
        owner: 'luzon',
        views: ['warehouse'],
    },
    {
        key: 'dispatched',
        label: 'Date dispatched',
        width: 135,
        owner: 'luzon',
        views: ['warehouse'],
    },
    {
        key: 'mode',
        label: 'Shipment mode',
        width: 135,
        owner: 'luzon',
        views: ['warehouse'],
    },
    {
        key: 'area',
        label: 'Source area',
        width: 120,
        owner: 'luzon',
        views: ['warehouse'],
    },
    {
        key: 'plan',
        label: 'Plan to dispatch transmittal',
        width: 210,
        owner: 'luzon',
        views: ['warehouse'],
    },
    {
        key: 'weeks',
        label: 'Weeks cover',
        width: 115,
        owner: 'luzon',
        views: ['warehouse'],
    },
    {
        key: 'str',
        label: 'STR Ref.',
        width: 110,
        owner: 'luzon',
        views: ['warehouse'],
    },
    {
        key: 'bookingNo',
        label: 'Booking no.',
        width: 125,
        owner: 'luzon',
        views: ['warehouse', 'vessel'],
    },
];

const owners: Record<Owner, { label: string; className: string }> = {
    luzon: { label: 'Luzon', className: 'bg-warehouse' },
    sap: { label: 'From SAP Excel', className: 'bg-sap' },
    branch: { label: 'Branch', className: 'bg-vessel' },
};

const views: FilterOption[] = [
    { value: 'warehouse', label: 'Warehouse and dispatch' },
    { value: 'vessel', label: 'Vessel and port' },
];

/** These stay in view on a wide screen. On a phone only the STO # does. */
const frozen = ['item', 'description', 'sto', 'dr'];

const reloaded = ['rows', 'filters'];

/** Where a frozen column stops, or null for one that scrolls. */
const frozenLeft = (key: string) => {
    const position = frozen.indexOf(key);

    return position < 0
        ? null
        : columns
              .slice(0, position)
              .reduce((sum, column) => sum + column.width, 0);
};

const freeze = (key: string) => {
    const left = frozenLeft(key);

    return {
        className:
            left === null
                ? ''
                : cn(
                      '@4xl:sticky @4xl:left-(--left) @4xl:z-1',
                      key === 'sto' && 'sticky left-0 z-1',
                  ),
        style: (left === null
            ? {}
            : { '--left': `${left}px` }) as CSSProperties,
    };
};

export default function ShipmentsTable({
    rows,
    filters,
    months,
    destinations,
    shippingLines,
    pierStatuses,
}: Props) {
    const [view, setView] = useState('');
    const shown = columns.filter(
        (column) => !view || !column.views || column.views.includes(view),
    );

    const urlFor = (change: Partial<ShipmentFilters>) => {
        const next = { ...filters, tab: '', ...change };

        return table.url({
            query: Object.fromEntries(
                Object.entries(next).filter(([, value]) => value !== ''),
            ),
        });
    };

    const apply = (change: Partial<ShipmentFilters>) =>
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
                        description="All 35 columns, one row for each item in a container"
                    />
                    <ViewSwitch
                        current="table"
                        search={filters.search}
                        month={filters.month}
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

                <div className="grid gap-3 @sm:grid-cols-2 @4xl:grid-cols-5">
                    <FilterSelect
                        id="month"
                        label="Month"
                        options={months}
                        value={filters.month}
                        onChange={(month) => apply({ month })}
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
                    <FilterSelect
                        id="view"
                        label="Columns"
                        everything="All 35 columns"
                        options={views}
                        value={view}
                        onChange={setView}
                    />
                </div>

                <p className="flex flex-wrap gap-x-5 gap-y-1 text-sm text-muted-foreground">
                    <span>Filled in by:</span>
                    {Object.values(owners).map((owner) => (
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

                {rows.data.length === 0 ? (
                    <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                        Nothing matches. Clear the search or choose another
                        month or filter.
                    </p>
                ) : (
                    <>
                        <TableRows rows={rows.data} columns={shown} />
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

/** Copies the Excel layout, so it scrolls sideways on purpose. */
function TableRows({ rows, columns }: { rows: Row[]; columns: Column[] }) {
    return (
        <div
            role="region"
            aria-label="Monitoring table, scroll sideways for more columns"
            tabIndex={0}
            className="max-h-[75dvh] overflow-auto rounded-lg border"
        >
            <table
                className="table-fixed border-separate border-spacing-0 text-sm"
                style={{
                    width: columns.reduce(
                        (sum, column) => sum + column.width,
                        0,
                    ),
                }}
            >
                <thead className="sticky top-0 z-2">
                    <tr>
                        {columns.map((column) => {
                            const { className, style } = freeze(column.key);

                            return (
                                <th
                                    key={column.key}
                                    scope="col"
                                    style={{ ...style, width: column.width }}
                                    className={cn(
                                        'border-r border-white/25 px-2.5 py-3 text-left font-medium text-report-foreground',
                                        owners[column.owner].className,
                                        className,
                                    )}
                                >
                                    {column.label}
                                </th>
                            );
                        })}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, position) => {
                        const isFirstOfTrip =
                            row.shipmentId === null ||
                            row.shipmentId !== rows[position - 1]?.shipmentId;

                        return (
                            <tr key={row.key}>
                                {columns.map((column) => {
                                    const { className, style } = freeze(
                                        column.key,
                                    );

                                    return (
                                        <td
                                            key={column.key}
                                            style={style}
                                            title={
                                                row.values[column.key] ??
                                                undefined
                                            }
                                            className={cn(
                                                'truncate border-r border-b bg-background px-2.5 py-2',
                                                isFirstOfTrip &&
                                                    position > 0 &&
                                                    'border-t-2 border-t-muted-foreground/50',
                                                column.key === 'quantity' &&
                                                    'text-right tabular-nums',
                                                className,
                                            )}
                                        >
                                            <Cell
                                                row={row}
                                                column={column.key}
                                                isFirstOfTrip={isFirstOfTrip}
                                            />
                                        </td>
                                    );
                                })}
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

function Cell({
    row,
    column,
    isFirstOfTrip,
}: {
    row: Row;
    column: string;
    isFirstOfTrip: boolean;
}) {
    const value = row.values[column];
    const linkClass = 'underline underline-offset-4';

    if (column === 'trips') {
        return row.shipmentId && isFirstOfTrip ? '1' : null;
    }

    if (column === 'dr') {
        return value ?? 'To follow';
    }

    // A loaded item opens its container, a waiting one opens its STO.
    if (row.shipmentId && ['sto', 'cv', 'vessel'].includes(column)) {
        return (
            <Link href={show(row.shipmentId)} className={linkClass}>
                {value ?? (column === 'cv' ? 'No CV yet' : null)}
            </Link>
        );
    }

    if (column === 'sto') {
        return (
            <Link href={showSto(row.stoId)} className={linkClass}>
                {value}
            </Link>
        );
    }

    return value;
}
