import { ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';
import type {
    ShipmentFieldName,
    StoFieldName,
} from '@/components/shipments/shipment-field';
import {
    fieldLabel,
    ShipmentField,
    StoField,
    stoFieldLabel,
} from '@/components/shipments/shipment-field';
import { cn } from '@/lib/utils';
import type { Choice, EditableTrip } from '@/types';

export const vesselFields: ShipmentFieldName[] = [
    'vessel',
    'cv_ref',
    'booking_no',
    'first_leg_sd_ref',
    'sd_ref',
    'etd',
    'eta_port',
    'latest_etd',
    'latest_eta_port',
    'shipping_line_id',
];

/**
 * Details of a trip, then those of each STO inside. The server leaves out what
 * the user may not see.
 */
export function DetailFields({
    trip,
    fields,
    stoFields = [],
    fieldClasses = {},
    choices,
    className,
}: {
    trip: EditableTrip;
    fields: ShipmentFieldName[];
    stoFields?: StoFieldName[];
    /** For fields that take more than one column, such as the remarks. */
    fieldClasses?: Partial<Record<ShipmentFieldName, string>>;
    choices: Record<string, Choice[]>;
    className?: string;
}) {
    return (
        <dl className={cn('grid gap-x-4 gap-y-3', className)}>
            {fields
                .filter((name) => name in trip.fields)
                .map((name) => (
                    <Detail
                        key={name}
                        label={fieldLabel(name)}
                        className={fieldClasses[name]}
                    >
                        <ShipmentField
                            shipment={trip}
                            name={name}
                            choices={choices}
                        />
                    </Detail>
                ))}
            {trip.stos.flatMap((sto) =>
                stoFields.map((name) => (
                    <Detail
                        key={`${sto.id}-${name}`}
                        label={stoFieldLabel(name)}
                        note={
                            trip.stos.length > 1
                                ? `STO ${sto.number}`
                                : undefined
                        }
                    >
                        <StoField shipment={trip} sto={sto} name={name} />
                    </Detail>
                )),
            )}
        </dl>
    );
}

export function Detail({
    label,
    note,
    className,
    children,
}: {
    label: string;
    note?: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className={cn('grid min-w-0 content-start gap-1', className)}>
            <dt className="text-sm wrap-anywhere text-muted-foreground">
                {label}
                {note && `, ${note}`}
            </dt>
            <dd className="min-w-0">{children}</dd>
        </div>
    );
}

/** A part of the page that opens and closes. */
export function DetailSection({
    title,
    summary,
    open = false,
    children,
}: {
    title: string;
    /** What is inside, to read without opening it. */
    summary?: string;
    open?: boolean;
    children: ReactNode;
}) {
    return (
        <details open={open} className="group">
            <summary className="flex cursor-pointer list-none items-center justify-between gap-3 py-3 [&::-webkit-details-marker]:hidden">
                <span className="min-w-0 wrap-anywhere">
                    <span className="font-semibold">{title}</span>
                    {summary && (
                        <span className="text-sm text-muted-foreground">
                            , {summary}
                        </span>
                    )}
                </span>
                <ChevronDown
                    aria-hidden="true"
                    className="size-4 shrink-0 text-muted-foreground group-open:rotate-180"
                />
            </summary>
            {children}
        </details>
    );
}
