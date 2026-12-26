import type { ReactNode } from 'react';
import { FigureLink } from '@/components/dashboard/figure-link';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { TripTotals } from '@/lib/trip-counts';
import { addUpTrips, countVesselTrips } from '@/lib/trip-counts';
import { cn } from '@/lib/utils';
import type { MonthlyReport } from '@/types';

/** A plant, or several counted as one, such as all tollers. */
export type Source = {
    key: string;
    title: string;
    subtitle?: string;
    plantIds: number[];
};

type Column = {
    label: string;
    /** The title above it and the columns beside it, such as Dispatched. */
    group?: string;
    /** See TripFigure on the server. */
    figure: string;
    value: (totals: TripTotals) => number;
    isTotal?: boolean;
};

type Props = Pick<MonthlyReport, 'destinations' | 'trips' | 'month'> & {
    sources: Source[];
    /** Whether the numbers open the containers behind them. */
    canOpen: boolean;
};

const warehouseColumns: Column[] = [
    {
        group: 'Dispatched',
        label: 'Trips',
        figure: 'dispatched',
        value: (totals) => totals.dispatched,
    },
    {
        group: 'Dispatched',
        label: 'Qty',
        figure: 'dispatched',
        value: (totals) => totals.dispatchedQuantity,
    },
    {
        group: 'For dispatch',
        label: 'Trips',
        figure: 'for_dispatch',
        value: (totals) => totals.forDispatch,
    },
    {
        group: 'For dispatch',
        label: 'Qty',
        figure: 'for_dispatch',
        value: (totals) => totals.forDispatchQuantity,
    },
    {
        group: 'Newly booked',
        label: 'Trips',
        figure: 'newly_booked',
        value: (totals) => totals.newlyBooked,
    },
    {
        group: 'Newly booked',
        label: 'Qty',
        figure: 'newly_booked',
        value: (totals) => totals.newlyBookedQuantity,
    },
];

/** The full name of a column, where its group is not above it. */
const nameOf = ({ group, label }: Column) =>
    group ? `${group} ${label.toLowerCase()}` : label;

/** The first column of a group has a line before it. */
const startsGroup = (columns: Column[], position: number) =>
    columns[position].group !== undefined &&
    columns[position].group !== columns[position - 1]?.group;

const vesselColumns: Column[] = [
    {
        label: 'At port of origin',
        figure: 'at_origin_port',
        value: (totals) => totals.atOriginPort,
    },
    {
        label: 'In transit',
        figure: 'in_transit',
        value: (totals) => totals.inTransit,
    },
    {
        label: 'At dest. port',
        figure: 'at_destination_port',
        value: (totals) => totals.atDestinationPort,
    },
    {
        label: 'Delivered',
        figure: 'delivered',
        value: (totals) => totals.delivered,
    },
    {
        label: 'Total trips',
        figure: 'dispatched',
        value: countVesselTrips,
        isTotal: true,
    },
];

export function WarehouseTable(props: Props) {
    return (
        <ReportTable
            title="Warehouse status"
            headerClassName="bg-warehouse"
            columns={warehouseColumns}
            {...props}
        />
    );
}

export function VesselTable(props: Props) {
    return (
        <ReportTable
            title="Vessel status, in trips"
            headerClassName="bg-vessel"
            columns={vesselColumns}
            {...props}
        />
    );
}

function ReportTable({
    title,
    headerClassName,
    columns,
    sources,
    destinations,
    trips,
    month,
    canOpen,
}: Props & {
    title: string;
    headerClassName: string;
    columns: Column[];
}) {
    const plantIds = sources.flatMap((source) => source.plantIds);
    const totals = addUpTrips(
        trips.filter((trip) => plantIds.includes(trip.plantId)),
    );

    /** The number of one line, or of the total when there is no destination. */
    const figure = (
        column: Column,
        values: TripTotals,
        source?: Source,
        destination?: MonthlyReport['destinations'][number],
    ) => (
        <FigureLink
            figure={column.figure}
            plants={source?.plantIds ?? plantIds}
            destinations={destination && [destination.id]}
            value={column.value(values)}
            label={`${nameOf(column)}, ${source && destination ? `${source.title} to ${destination.name}` : 'total'}`}
            month={month}
            canOpen={canOpen}
        />
    );

    const grouped = columns.some((column) => column.group);
    const rows = sources.map((source) => ({
        source,
        lines: destinations.map((destination) => ({
            destination,
            totals: addUpTrips(
                trips.filter(
                    (trip) =>
                        trip.destinationId === destination.id &&
                        source.plantIds.includes(trip.plantId),
                ),
            ),
        })),
    }));

    return (
        <div className="@container min-w-0 overflow-hidden rounded-lg border bg-card">
            <h4 className="px-4 py-3 text-sm font-medium">{title}</h4>

            <div className="@lg:hidden">
                <p
                    className={cn(
                        'px-4 py-2 text-xs font-medium text-report-foreground',
                        headerClassName,
                    )}
                >
                    By source and destination
                </p>
                <ul className="divide-y">
                    {rows.map(({ source, lines }) => {
                        const used = lines.filter((line) =>
                            columns.some((column) => column.value(line.totals)),
                        );

                        return (
                            <li key={source.key} className="grid gap-3 p-4">
                                <p className="text-sm font-semibold">
                                    {source.title}
                                    {source.subtitle && (
                                        <span className="font-normal text-muted-foreground">
                                            {' '}
                                            {source.subtitle}
                                        </span>
                                    )}
                                </p>
                                {used.length === 0 && (
                                    <p className="text-sm text-muted-foreground">
                                        No trips
                                    </p>
                                )}
                                {used.map((line) => (
                                    <Figures
                                        key={line.destination.id}
                                        title={line.destination.name}
                                        columns={columns}
                                        figure={(column) =>
                                            figure(
                                                column,
                                                line.totals,
                                                source,
                                                line.destination,
                                            )
                                        }
                                    />
                                ))}
                            </li>
                        );
                    })}
                    <li className="bg-muted p-4">
                        <Figures
                            title="Total"
                            columns={columns}
                            figure={(column) => figure(column, totals)}
                        />
                    </li>
                </ul>
            </div>

            <div className="hidden @lg:block">
                {/* Fixed widths, so the same column lines up in every table. */}
                <Table className="table-fixed">
                    <colgroup>
                        <col className="w-[15%]" />
                        <col className="w-[19%]" />
                        {columns.map((column) => (
                            <col
                                key={nameOf(column)}
                                className={cn(
                                    column.group &&
                                        (column.label === 'Qty'
                                            ? 'w-[13%]'
                                            : 'w-[9%]'),
                                )}
                            />
                        ))}
                    </colgroup>
                    <TableHeader className={headerClassName}>
                        <TableRow className="border-report-foreground/25 hover:bg-transparent">
                            {['Source', 'Destination'].map((label) => (
                                <TableHead
                                    key={label}
                                    rowSpan={grouped ? 2 : 1}
                                    className="pb-2 align-bottom text-xs text-report-foreground first:pl-4"
                                >
                                    {label}
                                </TableHead>
                            ))}
                            {grouped
                                ? columns
                                      .filter((_, position) =>
                                          startsGroup(columns, position),
                                      )
                                      .map((column) => (
                                          <TableHead
                                              key={column.group}
                                              scope="colgroup"
                                              colSpan={2}
                                              className="h-8 border-l border-report-foreground/25 text-center text-xs text-report-foreground"
                                          >
                                              {column.group}
                                          </TableHead>
                                      ))
                                : columns.map((column) => (
                                      <TableHead
                                          key={column.label}
                                          className="h-15 pb-2 text-right align-bottom text-xs whitespace-normal text-report-foreground last:pr-4"
                                      >
                                          {column.label}
                                      </TableHead>
                                  ))}
                        </TableRow>
                        {grouped && (
                            <TableRow className="border-report-foreground/25 hover:bg-transparent">
                                {columns.map((column, position) => (
                                    <TableHead
                                        key={nameOf(column)}
                                        className={cn(
                                            'h-7 pb-2 text-right align-bottom text-xs text-report-foreground last:pr-4',
                                            startsGroup(columns, position) &&
                                                'border-l border-report-foreground/25',
                                        )}
                                    >
                                        {column.label}
                                    </TableHead>
                                ))}
                            </TableRow>
                        )}
                    </TableHeader>
                    {rows.map(({ source, lines }) => (
                        <TableBody
                            key={source.key}
                            className="border-b-2 last-of-type:border-b-0"
                        >
                            {lines.map((line, position) => (
                                <TableRow key={line.destination.id}>
                                    {position === 0 && (
                                        <th
                                            scope="rowgroup"
                                            rowSpan={lines.length}
                                            className="bg-card py-2 pr-2 pl-4 text-left align-top font-semibold"
                                        >
                                            {source.title}
                                            {source.subtitle && (
                                                <span className="block text-xs font-normal wrap-anywhere text-muted-foreground">
                                                    {source.subtitle}
                                                </span>
                                            )}
                                        </th>
                                    )}
                                    <TableCell className="whitespace-normal">
                                        {line.destination.name}
                                    </TableCell>
                                    {columns.map((column, position) => (
                                        <TableCell
                                            key={nameOf(column)}
                                            className={cn(
                                                'text-right tabular-nums last:pr-4',
                                                startsGroup(
                                                    columns,
                                                    position,
                                                ) && 'border-l',
                                                column.isTotal &&
                                                    'font-semibold',
                                            )}
                                        >
                                            {column.value(line.totals) === 0 ? (
                                                <span className="font-normal text-muted-foreground">
                                                    -
                                                </span>
                                            ) : (
                                                figure(
                                                    column,
                                                    line.totals,
                                                    source,
                                                    line.destination,
                                                )
                                            )}
                                        </TableCell>
                                    ))}
                                </TableRow>
                            ))}
                        </TableBody>
                    ))}
                    <TableFooter className="bg-muted">
                        <TableRow>
                            <TableCell colSpan={2} className="pl-4">
                                Total
                            </TableCell>
                            {columns.map((column, position) => (
                                <TableCell
                                    key={nameOf(column)}
                                    className={cn(
                                        'text-right font-semibold tabular-nums last:pr-4',
                                        startsGroup(columns, position) &&
                                            'border-l',
                                    )}
                                >
                                    {figure(column, totals)}
                                </TableCell>
                            ))}
                        </TableRow>
                    </TableFooter>
                </Table>
            </div>
        </div>
    );
}

/** One line of the table, as label and value pairs for narrow screens. */
function Figures({
    title,
    columns,
    figure,
}: {
    title: string;
    columns: Column[];
    figure: (column: Column) => ReactNode;
}) {
    return (
        <div className="grid gap-1 text-sm">
            <p className="font-medium wrap-anywhere">{title}</p>
            <dl className="grid grid-cols-2 gap-x-4 gap-y-1">
                {columns.map((column) => (
                    <div
                        key={nameOf(column)}
                        className="flex items-baseline justify-between gap-2"
                    >
                        <dt className="text-xs text-muted-foreground">
                            {nameOf(column)}
                        </dt>
                        <dd className="tabular-nums">{figure(column)}</dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}
