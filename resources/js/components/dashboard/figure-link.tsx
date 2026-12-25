import { Link } from '@inertiajs/react';
import { formatNumber } from '@/lib/trip-counts';
import { index } from '@/routes/shipments';
import type { ReportFigure } from '@/types';

type Props = Partial<ReportFigure> & {
    figure: string;
    value: number;
    /** Says which number it is, for screen readers. */
    label: string;
    month: string;
    /** Whether this user may see the containers. */
    canOpen: boolean;
};

/** A number of the report that opens the containers behind it. */
export function FigureLink({
    figure,
    plants,
    destinations,
    value,
    label,
    month,
    canOpen,
}: Props) {
    if (!canOpen || value === 0) {
        return formatNumber(value);
    }

    return (
        <Link
            href={index({ query: { month, figure, plants, destinations } })}
            aria-label={`${formatNumber(value)} ${label}`}
            className="underline decoration-dotted underline-offset-4 hover:decoration-solid"
        >
            {formatNumber(value)}
        </Link>
    );
}
