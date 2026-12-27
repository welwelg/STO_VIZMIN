import { Link } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useId, useState } from 'react';
import {
    DetailFields,
    DetailSection,
    vesselFields,
} from '@/components/shipments/detail-fields';
import type { ShipmentFieldName } from '@/components/shipments/shipment-field';
import {
    fieldLabel,
    ShipmentField,
} from '@/components/shipments/shipment-field';
import { DrBadge } from '@/components/stos/dr-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';
import { show } from '@/routes/shipments';
import type { Choice, DispatchTrip } from '@/types';

/** What changes for almost every trip, so it is on the line itself. */
export const rowFields: ShipmentFieldName[] = [
    'plate_number',
    'trucker_id',
    'warehouse_status_id',
    'dispatch_schedule',
    'date_dispatched',
];

/** The columns of the lines and of their titles, when the page is wide. */
export const rowColumns =
    'min-w-0 flex-1 items-center gap-x-2 @4xl:grid-cols-[minmax(0,1fr)_5.5rem_7rem_11rem_8.5rem_8.5rem] @5xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_6rem_9rem_10rem_8.5rem_8.5rem] @7xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_7rem_18rem_11rem_9rem_9rem]';

/** The planned dates of the vessel, the latest ones first. */
const plannedDates: ShipmentFieldName[][] = [
    ['latest_etd', 'etd'],
    ['latest_eta_port', 'eta_port'],
];

type Props = {
    trip: DispatchTrip;
    choices: Record<string, Choice[]>;
};

/** One line for a container, which opens to show the rest. */
export function DispatchRow({
    trip,
    choices,
    selected,
    unsaved,
    canSelect,
    isLocked,
    onSelect,
}: Props & {
    selected: boolean;
    /** Whether it has changes that are not saved yet. */
    unsaved: boolean;
    /** Whether the list has checkboxes. */
    canSelect: boolean;
    /** Whether the user may change nothing in it. */
    isLocked: boolean;
    onSelect: (id: number, selected: boolean) => void;
}) {
    const [open, setOpen] = useState(false);
    const id = useId();
    const name = trip.cvRef ?? `Trip ${trip.id}, no CV yet`;
    const { plate_number, warehouse_status_id, dispatch_schedule } =
        trip.fields;

    return (
        <li className={cn(selected && 'bg-accent/50')}>
            <div className="flex items-start @4xl:items-center">
                {canSelect && (
                    <label className="flex shrink-0 cursor-pointer p-3 pointer-coarse:p-3.5">
                        <Checkbox
                            aria-label={`Select ${name}`}
                            className="bg-background"
                            checked={selected}
                            disabled={isLocked}
                            onCheckedChange={(checked) =>
                                onSelect(trip.id, checked === true)
                            }
                        />
                    </label>
                )}
                <div
                    className={cn(
                        'grid py-2',
                        !canSelect && 'pl-3',
                        rowColumns,
                    )}
                >
                    <div className="grid min-w-0 gap-1 @5xl:contents">
                        <div className="min-w-0">
                            <Link
                                href={show(trip.id)}
                                className="font-semibold wrap-anywhere underline-offset-4 hover:underline"
                            >
                                {trip.cvRef ?? 'No CV yet'}
                            </Link>
                            <p className="text-xs font-medium">
                                <span className="sr-only">Source plant: </span>
                                {trip.plants.join(', ')}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Trip {trip.id} to {trip.destinations.join(', ')}
                            </p>
                            {trip.fields.date_dispatched.value && (
                                <p className="text-xs">Now: {trip.status}</p>
                            )}
                            {unsaved && (
                                <p className="text-xs font-medium">
                                    Not saved yet
                                </p>
                            )}
                        </div>
                        <ul
                            aria-label="STOs inside, with their DRs"
                            className="grid min-w-0 gap-1"
                        >
                            {trip.stos.map((sto) => (
                                <li
                                    key={sto.id}
                                    className="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs"
                                >
                                    <Badge variant="secondary">
                                        {sto.number}
                                    </Badge>
                                    {sto.drs.map((dr) => (
                                        <span key={dr.id}>
                                            DR {dr.number ?? 'to follow'}
                                        </span>
                                    ))}
                                </li>
                            ))}
                        </ul>
                        <p className="text-sm @4xl:hidden">
                            {[
                                warehouse_status_id.text,
                                dispatch_schedule.text
                                    ? `schedule ${dispatch_schedule.text}`
                                    : 'no schedule yet',
                                plate_number.text
                                    ? `plate # ${plate_number.text}`
                                    : 'no plate # yet',
                            ].join(', ')}
                        </p>
                    </div>
                    {rowFields.map((field) => (
                        <div key={field} className="hidden min-w-0 @4xl:block">
                            <ShipmentField
                                shipment={trip}
                                name={field}
                                choices={choices}
                            />
                        </div>
                    ))}
                </div>
                <Button
                    variant="ghost"
                    size="icon"
                    className="m-1 shrink-0"
                    aria-label={`Details of ${name}`}
                    aria-expanded={open}
                    aria-controls={open ? id : undefined}
                    onClick={() => setOpen(!open)}
                >
                    <ChevronDown className={cn(open && 'rotate-180')} />
                </Button>
            </div>
            {open && (
                <div id={id} className="border-t px-4">
                    <TripDetails trip={trip} choices={choices} />
                </div>
            )}
        </li>
    );
}

function TripDetails({ trip, choices }: Props) {
    const vesselSummary = [
        trip.fields.vessel.text ?? 'no vessel yet',
        ...plannedDates.flatMap((names) => {
            const planned = names.find((name) => trip.fields[name].text);

            return planned
                ? `${fieldLabel(planned)} ${trip.fields[planned].text}`
                : [];
        }),
    ].join(', ');

    return (
        <div className="divide-y">
            <div className="grid gap-3 py-4">
                <p className="text-sm text-muted-foreground">
                    Overall status: {trip.status}
                </p>
                {/* On a wide page these are on the line itself. */}
                <DetailFields
                    trip={trip}
                    fields={rowFields}
                    choices={choices}
                    className="grid-cols-2 gap-x-3 @2xl:grid-cols-3 @4xl:hidden"
                />
                <DetailFields
                    trip={trip}
                    fields={[
                        'call_time_from',
                        'call_time_to',
                        'booking_date',
                        'shipment_mode_id',
                        'dispatch_remarks',
                        'remarks',
                    ]}
                    stoFields={['sto_date', 'critical_rdd']}
                    choices={choices}
                    className="grid-cols-2 gap-x-3 @2xl:grid-cols-3 @5xl:grid-cols-5"
                />
            </div>
            <DetailSection
                title="Vessel and booking"
                summary={vesselSummary}
                open
            >
                <DetailFields
                    trip={trip}
                    fields={vesselFields}
                    choices={choices}
                    className="grid-cols-2 gap-x-3 pb-4 @2xl:grid-cols-3 @5xl:grid-cols-5"
                />
            </DetailSection>
            <DetailSection title="Other details">
                <DetailFields
                    trip={trip}
                    fields={['month', 'notes']}
                    stoFields={[
                        'transmittal_date',
                        'plan_to_dispatch_transmittal',
                        'source_area',
                        'weeks_cover',
                        'str_ref',
                    ]}
                    choices={choices}
                    className="grid-cols-2 gap-x-3 pb-4 @2xl:grid-cols-3 @5xl:grid-cols-5"
                />
            </DetailSection>
            <DetailSection
                title={`${trip.items.length} ${trip.items.length === 1 ? 'item' : 'items'}`}
                summary={`total qty ${trip.quantity.toLocaleString('en-US')}`}
            >
                <ul className="mb-4 divide-y border-y text-sm">
                    {trip.items.map((item) => (
                        <li
                            key={item.id}
                            className="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1 py-2 @2xl:grid-cols-[minmax(0,1fr)_16rem_5rem]"
                        >
                            <span className="wrap-anywhere">
                                {item.description}
                                <span className="block text-muted-foreground">
                                    {item.code}
                                    {item.weeksCover &&
                                        `, weeks cover ${Number(item.weeksCover)}`}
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
            </DetailSection>
        </div>
    );
}
