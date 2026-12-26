import { Link } from '@inertiajs/react';
import type {
    ColumnVisibilityState,
    SortingState,
} from '@tanstack/react-table';
import {
    columnVisibilityFeature,
    createColumnHelper,
    rowSortingFeature,
    tableFeatures,
    useTable,
} from '@tanstack/react-table';
import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-react';
import type { CSSProperties } from 'react';
import { cn } from '@/lib/utils';
import { show } from '@/routes/shipments';
import { show as showSto } from '@/routes/stos';
import type { MonitoringRow } from '@/types';

type Owner = 'luzon' | 'sap' | 'branch';

type ColumnLayout = {
    width: number;
    /** Who fills it in. */
    owner: Owner;
    /** The shorter views it is in. Without this it is in every view. */
    views?: string[];
};

/** The columns of the Excel file, in the order of TableColumn on the server. */
const layouts: Record<string, ColumnLayout> = {
    item: { width: 100, owner: 'luzon' },
    description: { width: 230, owner: 'luzon' },
    sto: { width: 120, owner: 'luzon' },
    dr: { width: 110, owner: 'luzon' },
    quantity: { width: 105, owner: 'luzon' },
    plant: { width: 135, owner: 'luzon' },
    destination: { width: 145, owner: 'luzon' },
    line: { width: 140, owner: 'luzon' },
    cv: { width: 185, owner: 'sap', views: ['warehouse', 'vessel'] },
    trips: { width: 110, owner: 'luzon', views: ['warehouse'] },
    vessel: { width: 170, owner: 'luzon', views: ['vessel'] },
    etd: { width: 135, owner: 'luzon', views: ['vessel'] },
    eta: { width: 135, owner: 'luzon', views: ['vessel'] },
    latestEtd: { width: 135, owner: 'luzon', views: ['vessel'] },
    latestEta: { width: 150, owner: 'luzon', views: ['vessel'] },
    atd: { width: 135, owner: 'luzon', views: ['vessel'] },
    ata: { width: 135, owner: 'branch', views: ['vessel'] },
    discharged: { width: 155, owner: 'branch', views: ['vessel'] },
    pier: { width: 200, owner: 'branch', views: ['vessel'] },
    trucker: { width: 140, owner: 'luzon', views: ['warehouse'] },
    plate: { width: 130, owner: 'luzon', views: ['warehouse'] },
    warehouse: { width: 185, owner: 'luzon', views: ['warehouse'] },
    rdd: { width: 200, owner: 'luzon', views: ['warehouse', 'vessel'] },
    sd: { width: 165, owner: 'sap', views: ['vessel'] },
    schedule: { width: 170, owner: 'luzon', views: ['warehouse'] },
    transmittal: { width: 160, owner: 'luzon', views: ['warehouse'] },
    stoDate: { width: 135, owner: 'luzon', views: ['warehouse'] },
    booking: { width: 140, owner: 'luzon', views: ['warehouse'] },
    dispatched: { width: 155, owner: 'luzon', views: ['warehouse'] },
    mode: { width: 155, owner: 'luzon', views: ['warehouse'] },
    area: { width: 140, owner: 'luzon', views: ['warehouse'] },
    plan: { width: 230, owner: 'luzon', views: ['warehouse'] },
    weeks: { width: 135, owner: 'luzon', views: ['warehouse'] },
    str: { width: 130, owner: 'luzon', views: ['warehouse'] },
    bookingNo: { width: 145, owner: 'luzon', views: ['warehouse', 'vessel'] },
    remarks: { width: 280, owner: 'luzon' },
};

export const columnOwners: Record<Owner, { label: string; className: string }> =
    {
        luzon: { label: 'Luzon', className: 'bg-warehouse' },
        sap: { label: 'From SAP Excel', className: 'bg-sap' },
        branch: { label: 'Branch', className: 'bg-vessel' },
    };

/** These stay in view while scrolling sideways. */
const frozen = ['item', 'description', 'sto', 'dr'];

const features = tableFeatures({ columnVisibilityFeature, rowSortingFeature });
const helper = createColumnHelper<typeof features, MonitoringRow>();
const columns = helper.columns(
    Object.keys(layouts).map((key) =>
        helper.accessor((row) => row.values[key], { id: key }),
    ),
);

/** Where a frozen column stops. */
const freeze = (key: string) => {
    const position = frozen.indexOf(key);

    if (position < 0) {
        return { className: '', style: {} };
    }

    const left = frozen
        .slice(0, position)
        .reduce((sum, name) => sum + layouts[name].width, 0);

    return {
        className: cn(
            '@5xl:sticky @5xl:left-(--left) @5xl:z-1',
            key === 'sto' && 'sticky left-0 z-1',
        ),
        style: { '--left': `${left}px` } as CSSProperties,
    };
};

type Props = {
    rows: MonitoringRow[];
    /** Only of the columns the user may see. */
    labels: Record<string, string>;
    /** Blank for all columns. */
    view: string;
    /** The key of the sorted column, or blank for the normal order. */
    sort: string;
    direction: 'asc' | 'desc';
    onSort: (sort: string, direction: 'asc' | 'desc') => void;
    canOpen: boolean;
};

/**
 * Copies the Excel layout, so it scrolls sideways on purpose. The server does
 * the sorting, because the page only has some of the rows.
 */
export function MonitoringTable({
    rows,
    labels,
    view,
    sort,
    direction,
    onSort,
    canOpen,
}: Props) {
    const sorting: SortingState = sort
        ? [{ id: sort, desc: direction === 'desc' }]
        : [];
    const columnVisibility: ColumnVisibilityState = Object.fromEntries(
        Object.entries(layouts).map(([key, { views }]) => [
            key,
            key in labels && (!view || !views || views.includes(view)),
        ]),
    );

    const table = useTable({
        features,
        columns,
        data: rows,
        getRowId: (row) => row.key,
        state: { sorting, columnVisibility },
        manualSorting: true,
        enableMultiSort: false,
        sortDescFirst: false,
        onSortingChange: (change) => {
            const [next] =
                typeof change === 'function' ? change(sorting) : change;

            onSort(next?.id ?? '', next?.desc ? 'desc' : 'asc');
        },
    });

    const width = table
        .getVisibleLeafColumns()
        .reduce((sum, column) => sum + layouts[column.id].width, 0);

    return (
        <div
            role="region"
            aria-label="Monitoring table, scroll sideways for more columns"
            tabIndex={0}
            className="max-h-[75dvh] overflow-auto rounded-lg border"
        >
            <table
                className="table-fixed border-separate border-spacing-0 text-sm"
                style={{ width }}
            >
                <thead className="sticky top-0 z-2">
                    {table.getHeaderGroups().map((group) => (
                        <tr key={group.id}>
                            {group.headers.map(({ column }) => {
                                const { className, style } = freeze(column.id);
                                const layout = layouts[column.id];
                                const sorted = column.getIsSorted();

                                return (
                                    <th
                                        key={column.id}
                                        scope="col"
                                        aria-sort={
                                            sorted === false
                                                ? undefined
                                                : sorted === 'asc'
                                                  ? 'ascending'
                                                  : 'descending'
                                        }
                                        style={{
                                            ...style,
                                            width: layout.width,
                                        }}
                                        className={cn(
                                            'border-r border-white/25 p-0 text-left font-medium text-report-foreground',
                                            columnOwners[layout.owner]
                                                .className,
                                            className,
                                        )}
                                    >
                                        <button
                                            type="button"
                                            onClick={() =>
                                                column.toggleSorting()
                                            }
                                            className="flex w-full cursor-pointer items-center justify-between gap-1 px-2.5 py-3 text-left -outline-offset-2 hover:underline focus-visible:outline-2"
                                        >
                                            {labels[column.id]}
                                            <SortIcon sorted={sorted} />
                                        </button>
                                    </th>
                                );
                            })}
                        </tr>
                    ))}
                </thead>
                <tbody>
                    {table.getRowModel().rows.map((row, position) => {
                        // In another order, the rows of a trip are not together.
                        const startsTrip =
                            !sort &&
                            position > 0 &&
                            (row.original.shipmentId === null ||
                                row.original.shipmentId !==
                                    rows[position - 1].shipmentId);

                        return (
                            <tr key={row.id}>
                                {row.getVisibleCells().map(({ id, column }) => {
                                    const { className, style } = freeze(
                                        column.id,
                                    );

                                    return (
                                        <td
                                            key={id}
                                            style={style}
                                            title={
                                                row.original.values[
                                                    column.id
                                                ] ?? undefined
                                            }
                                            className={cn(
                                                'truncate border-r border-b bg-background px-2.5 py-2',
                                                startsTrip &&
                                                    'border-t-2 border-t-muted-foreground/50',
                                                column.id === 'quantity' &&
                                                    'text-right tabular-nums',
                                                className,
                                            )}
                                        >
                                            <Cell
                                                row={row.original}
                                                column={column.id}
                                                canOpen={canOpen}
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

function SortIcon({ sorted }: { sorted: false | 'asc' | 'desc' }) {
    const Icon =
        sorted === false
            ? ChevronsUpDown
            : sorted === 'asc'
              ? ArrowUp
              : ArrowDown;

    return (
        <Icon
            aria-hidden="true"
            className={cn('size-3.5 shrink-0', !sorted && 'opacity-60')}
        />
    );
}

function Cell({
    row,
    column,
    canOpen,
}: {
    row: MonitoringRow;
    column: string;
    canOpen: boolean;
}) {
    const value = row.values[column];
    const linkClass = 'underline underline-offset-4';

    if (column === 'dr') {
        return value ?? 'To follow';
    }

    if (!canOpen) {
        return value;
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
