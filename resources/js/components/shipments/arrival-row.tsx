import { Link } from '@inertiajs/react';
import { useId, useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import type { ShipmentFieldName } from '@/components/shipments/shipment-field';
import { fieldLabel } from '@/components/shipments/shipment-field';
import { ShipmentRoute } from '@/components/shipments/shipment-route';
import { VesselName } from '@/components/shipments/vessel-name';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useHoldUpdates } from '@/hooks/use-hold-updates';
import { useQueuedSave } from '@/hooks/use-queued-save';
import { show, update } from '@/routes/shipments';
import { cn } from '@/lib/utils';
import type { ArrivalFieldName, ArrivalTrip } from '@/types';

/** The date before each one, which it cannot be earlier than. */
const previous: Record<ArrivalFieldName, ShipmentFieldName> = {
    ata_port: 'atd',
    discharged_date: 'ata_port',
    delivered_date: 'discharged_date',
};

/**
 * The columns of a wide screen, for the rows and their titles. The rows are
 * low, so a page with many containers stays short.
 */
export const arrivalColumns =
    '@min-[64rem]:grid-cols-[11rem_minmax(0,1fr)_18rem_19rem]';

/** One trip with the next date the branch has to enter. */
export function ArrivalRow({
    trip,
    today,
    showBranch,
}: {
    trip: ArrivalTrip;
    today: string;
    showBranch: boolean;
}) {
    const { next, fields } = trip;
    const [date, setDate] = useState('');
    const [shown, setShown] = useState(next);
    const id = useId();
    const { error, setError, saving, save } = useQueuedSave<
        Record<string, unknown>
    >({
        url: update.url(trip.id),
        body: (change) => change,
        errorKey: next,
    });
    const name = trip.cvRef ?? `Trip ${trip.id}`;
    const label = fieldLabel(next);
    const before = previous[next];
    const eta = fields.latest_eta_port.text
        ? 'latest_eta_port'
        : ('eta_port' as const);

    // A date typed for one step must never be saved as the next one.
    if (next !== shown) {
        setShown(next);
        setDate('');
    }

    useHoldUpdates(date !== '');

    const change = (value: string) => {
        setDate(value);
        setError(undefined);
    };

    return (
        <article
            aria-labelledby={`${id}-name`}
            className={cn(
                'grid items-center gap-x-5 gap-y-3 rounded-xl border bg-card px-5 py-3 @2xl:grid-cols-2',
                arrivalColumns,
            )}
        >
            <header className="flex min-w-0 flex-wrap items-start justify-between gap-x-2 gap-y-1">
                <div className="grid min-w-0">
                    <h3
                        id={`${id}-name`}
                        className="text-sm font-semibold wrap-anywhere"
                    >
                        <Link
                            href={show(trip.id)}
                            className="underline-offset-4 hover:underline"
                        >
                            {name}
                        </Link>
                    </h3>
                    {fields.vessel.text && (
                        <VesselName name={fields.vessel.text} />
                    )}
                </div>
                <Badge variant="outline">{trip.status}</Badge>
            </header>

            <ShipmentRoute
                shipment={trip}
                className="@min-[64rem]:col-start-3 @min-[64rem]:row-start-1"
            />

            <div className="grid min-w-0 gap-0.5 text-xs text-muted-foreground @min-[64rem]:col-start-2 @min-[64rem]:row-start-1">
                <p className="text-sm wrap-anywhere text-foreground">
                    {trip.destinations.join(', ')}
                    {showBranch && `, ${trip.branch} branch`}
                </p>
                <p className="wrap-anywhere tabular-nums">
                    STO {trip.stos.join(', ')}
                </p>
                <p>
                    {next === 'ata_port' && fields[eta].text && (
                        <>
                            {fieldLabel(eta)} {fields[eta].text},{' '}
                        </>
                    )}
                    {fieldLabel(before)} {fields[before].text}
                </p>
            </div>

            <form
                className="@container grid min-w-0 gap-1"
                onSubmit={(event) => {
                    event.preventDefault();
                    // Taken now: a save that waits its turn keeps this step.
                    save({ version: trip.version, [next]: date }, () => {
                        setDate('');
                        toast.success(`${label} saved for ${name}.`);
                    });
                }}
            >
                <Label htmlFor={`${id}-date`}>{label}</Label>
                <div className="grid grid-cols-[minmax(0,1fr)_auto] gap-2 @min-[18rem]:grid-cols-[minmax(0,1fr)_auto_auto]">
                    <Input
                        id={`${id}-date`}
                        type="date"
                        required
                        min={fields[before].value}
                        max={today}
                        value={date}
                        readOnly={saving}
                        aria-invalid={!!error}
                        aria-describedby={`${id}-error`}
                        className="h-11 bg-editable dark:bg-editable"
                        onChange={(event) => change(event.target.value)}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        className="h-11 px-3"
                        disabled={saving}
                        aria-label={`Use today as ${label} of ${name}`}
                        onClick={() => change(today)}
                    >
                        Today
                    </Button>
                    <Button
                        type="submit"
                        className="col-span-full h-11 @min-[18rem]:col-span-1"
                        disabled={saving || date === ''}
                        aria-label={`Save ${label} of ${name}`}
                    >
                        {saving && <Spinner />}
                        Save
                    </Button>
                </div>
                <InputError id={`${id}-error`} role="alert" message={error} />
            </form>
        </article>
    );
}
