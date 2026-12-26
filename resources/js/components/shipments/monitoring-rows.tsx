import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { cn } from '@/lib/utils';
import { show } from '@/routes/shipments';
import { show as showSto } from '@/routes/stos';
import type { MonitoringRow } from '@/types';

type Props = {
    rows: MonitoringRow[];
    canOpen: boolean;
    className?: string;
};

/** The rows of the full table on a phone. Each one opens its details. */
export function MonitoringRows({ rows, canOpen, className }: Props) {
    const card =
        'grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 rounded-xl border bg-card px-4 py-3 text-sm';

    return (
        <ul className={cn('grid gap-2', className)}>
            {rows.map((row) => (
                <li key={row.key}>
                    {canOpen ? (
                        <Link
                            href={
                                row.shipmentId
                                    ? show(row.shipmentId)
                                    : showSto(row.stoId)
                            }
                            className={cn(card, 'hover:border-vessel')}
                        >
                            <Summary row={row} />
                            <ChevronRight
                                aria-hidden="true"
                                className="size-4 text-muted-foreground"
                            />
                        </Link>
                    ) : (
                        <div className={card}>
                            <Summary row={row} />
                        </div>
                    )}
                </li>
            ))}
        </ul>
    );
}

function Summary({ row: { shipmentId, values } }: { row: MonitoringRow }) {
    return (
        <span className="grid min-w-0 gap-0.5 wrap-anywhere">
            <span className="font-semibold">STO {values.sto}</span>
            <span>
                {values.item}, {values.description}
            </span>
            <span className="text-muted-foreground">
                Qty {values.quantity}, {values.plant} to {values.destination}
            </span>
            <span className="text-muted-foreground">
                {shipmentId
                    ? `${values.cv ?? 'No CV yet'}, ${values.pier ?? values.warehouse}`
                    : 'Not in a container yet'}
            </span>
            {values.remarks && (
                <span className="whitespace-pre-line">
                    Remarks: {values.remarks}
                </span>
            )}
        </span>
    );
}
