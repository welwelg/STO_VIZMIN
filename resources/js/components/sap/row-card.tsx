import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { show } from '@/routes/shipments';
import type { SapMatchResult, SapRow, SapTrip, SapValues } from '@/types';

const variants: Record<
    SapMatchResult,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    MATCHED: 'default',
    TO_FOLLOW_RESOLVED: 'default',
    MULTIPLE_MATCH: 'destructive',
    CONFLICT: 'destructive',
    NO_CHANGE: 'secondary',
    UNMATCHED: 'outline',
};

const valueLabels: [keyof SapValues, string][] = [
    ['cv_ref', 'CV Ref.'],
    ['sd_ref', 'SD Ref.'],
    ['dr_number', 'DR #'],
];

export function RowCard({ row }: { row: SapRow }) {
    const values = valueLabels.filter(
        ([name]) => row.old[name] || row.new[name],
    );

    return (
        <li className="grid gap-3 p-4 text-sm @3xl:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_minmax(0,1.2fr)]">
            <div className="min-w-0 wrap-anywhere">
                <p className="font-medium">STO {row.sto ?? 'blank'}</p>
                <p className="text-muted-foreground">
                    {row.dr ? `DR ${row.dr}` : 'No DR'}
                    {row.item && `, ${row.item}`}
                    {row.quantity && `, quantity ${row.quantity}`}
                </p>
                <p className="text-muted-foreground">Excel row {row.line}</p>
            </div>

            <dl className="grid min-w-0 content-start gap-1">
                {values.map(([name, label]) => (
                    <div key={name} className="flex flex-wrap gap-x-2">
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="min-w-0 wrap-anywhere">
                            {row.result === 'NO_CHANGE' ? (
                                (row.old[name] ?? row.new[name])
                            ) : row.result === 'UNMATCHED' ? (
                                `${row.new[name]} in SAP`
                            ) : (
                                <Change
                                    name={name}
                                    before={row.old[name]}
                                    after={row.new[name]}
                                />
                            )}
                        </dd>
                    </div>
                ))}
            </dl>

            <div className="grid min-w-0 content-start gap-1.5">
                <div className="flex flex-wrap gap-1.5">
                    <Badge variant={variants[row.result]}>{row.label}</Badge>
                    {row.asksTrip && (
                        <Badge variant="outline">Which trip?</Badge>
                    )}
                </div>
                {row.reason && <p className="wrap-anywhere">{row.reason}</p>}
                <TripLink label="Container" trip={row.trip} />
                <TripLink label="Other container" trip={row.otherTrip} />
            </div>
        </li>
    );
}

function Change({
    name,
    before,
    after,
}: {
    name: keyof SapValues;
    before: string | null;
    after: string | null;
}) {
    // SAP has nothing to say about it, so the saved value stays.
    if (after === null || before === after) {
        return before;
    }

    return (
        <>
            <span className="text-muted-foreground">
                {before ?? (name === 'dr_number' ? 'To follow' : 'Blank')}
            </span>
            <span aria-hidden="true"> → </span>
            <span className="sr-only"> in the system, in SAP </span>
            <span className="font-medium">{after}</span>
        </>
    );
}

function TripLink({ label, trip }: { label: string; trip: SapTrip | null }) {
    return (
        trip && (
            <Link
                href={show(trip.id)}
                className="w-fit underline underline-offset-4"
            >
                {label} {trip.id}
                {trip.month && `, ${trip.month}`}
            </Link>
        )
    );
}
