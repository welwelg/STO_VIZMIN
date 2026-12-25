import { Link } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';
import type { ShipmentFieldName } from '@/components/shipments/shipment-field';
import {
    fieldLabel,
    ShipmentField,
} from '@/components/shipments/shipment-field';
import { DrBadge } from '@/components/stos/dr-badge';
import { Badge } from '@/components/ui/badge';
import { show } from '@/routes/shipments';
import type { Choice, DispatchTrip } from '@/types';

const planFields: ShipmentFieldName[] = [
    'plate_number',
    'trucker_id',
    'warehouse_status_id',
    'date_dispatched',
    'dispatch_schedule',
    'call_time_from',
    'call_time_to',
    'remarks',
];

/** Entered on the container page. */
const bookingFields: ShipmentFieldName[] = [
    'booking_date',
    'shipment_mode',
    'vessel',
];

export function DispatchRow({
    trip,
    choices,
}: {
    trip: DispatchTrip;
    choices: Record<string, Choice[]>;
}) {
    return (
        <article
            aria-labelledby={`trip-${trip.id}`}
            className="@container rounded-xl border bg-card"
        >
            <div className="grid gap-4 p-4">
                <header className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                    <div className="min-w-0">
                        <h3
                            id={`trip-${trip.id}`}
                            className="font-semibold wrap-anywhere"
                        >
                            <Link
                                href={show(trip.id)}
                                className="underline-offset-4 hover:underline"
                            >
                                {trip.cvRef ?? 'No CV yet'}
                            </Link>
                        </h3>
                        <p className="text-sm text-muted-foreground">
                            Trip {trip.id}, {trip.plants.join(', ')} to{' '}
                            {trip.destinations.join(', ')}
                        </p>
                    </div>
                    <Badge variant="outline">{trip.status}</Badge>
                </header>

                <dl className="grid grid-cols-2 gap-x-3 gap-y-3 @2xl:grid-cols-4 @5xl:grid-cols-[1fr_1.1fr_1.4fr_1fr_1fr_0.85fr_0.85fr_1.6fr]">
                    {planFields.map((name) => (
                        <Detail key={name} label={fieldLabel(name)}>
                            <ShipmentField
                                shipment={trip}
                                name={name}
                                choices={choices}
                            />
                        </Detail>
                    ))}
                </dl>

                <dl className="flex flex-wrap gap-x-6 gap-y-1 text-sm">
                    {bookingFields.map((name) => (
                        <div key={name} className="flex min-w-0 gap-1.5">
                            <dt className="text-muted-foreground">
                                {fieldLabel(name)}
                            </dt>
                            <dd className="min-w-0 wrap-anywhere">
                                {trip.fields[name].text ?? 'Not yet'}
                            </dd>
                        </div>
                    ))}
                </dl>
            </div>

            <details className="group border-t">
                <summary className="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-sm [&::-webkit-details-marker]:hidden">
                    <span>
                        <span className="font-medium">
                            {trip.items.length}{' '}
                            {trip.items.length === 1 ? 'item' : 'items'}
                        </span>
                        , total qty {trip.quantity.toLocaleString('en-US')}
                    </span>
                    <ChevronDown
                        aria-hidden="true"
                        className="size-4 shrink-0 text-muted-foreground group-open:rotate-180"
                    />
                </summary>
                <ul className="mx-4 mb-4 divide-y border-y text-sm">
                    {trip.items.map((item) => (
                        <li
                            key={item.id}
                            className="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1 py-2 @2xl:grid-cols-[minmax(0,1fr)_16rem_5rem]"
                        >
                            <span className="wrap-anywhere">
                                {item.description}
                                <span className="block text-muted-foreground">
                                    {item.code}
                                </span>
                            </span>
                            <span className="col-start-1 flex flex-wrap items-center gap-2 @2xl:col-start-2 @2xl:row-start-1">
                                STO {item.sto}
                                <DrBadge number={item.dr} />
                            </span>
                            <span className="col-start-2 row-start-1 text-right tabular-nums @2xl:col-start-3">
                                {item.quantity.toLocaleString('en-US')}
                            </span>
                        </li>
                    ))}
                </ul>
            </details>
        </article>
    );
}

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid min-w-0 content-start gap-1">
            <dt className="text-sm text-muted-foreground @5xl:text-xs">
                {label}
            </dt>
            <dd className="min-w-0">{children}</dd>
        </div>
    );
}
