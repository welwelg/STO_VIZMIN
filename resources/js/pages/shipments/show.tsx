import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Lock } from 'lucide-react';
import { DeleteShipmentDialog } from '@/components/shipments/delete-shipment-dialog';
import {
    DetailFields,
    DetailSection,
} from '@/components/shipments/detail-fields';
import { LiveUpdates } from '@/components/shipments/live-updates';
import { LoadedStos } from '@/components/shipments/loaded-stos';
import { SameCvReview } from '@/components/shipments/same-cv-review';
import { ShipmentProgress } from '@/components/shipments/shipment-progress';
import type { ShipmentFieldName } from '@/components/shipments/shipment-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/shipments';
import type { Choice, SameCv, ShipmentChange, ShipmentDetails } from '@/types';

type Props = {
    shipment: ShipmentDetails;
    sameCv: SameCv | null;
    history: ShipmentChange[];
    choices: Record<string, Choice[]>;
    canManage: boolean;
    canReviewCv: boolean;
    /** Delivered, so this user can no longer change its load and details. */
    isLocked: boolean;
    /** Its load stays as it is until someone reopens the month. */
    isMonthClosed: boolean;
};

/** Each latest date is beside its original date, also in rows of three. */
const vesselFields: ShipmentFieldName[] = [
    'vessel',
    'shipping_line_id',
    'booking_no',
    'cv_ref',
    'first_leg_sd_ref',
    'sd_ref',
    'etd',
    'latest_etd',
    'eta_port',
    'latest_eta_port',
];

const columns = 'pb-4 @xs:grid-cols-2 @lg:grid-cols-3';

const reloaded = [
    'shipment',
    'sameCv',
    'history',
    'canManage',
    'isLocked',
    'isMonthClosed',
];

export default function ShipmentShow({
    shipment,
    sameCv,
    history,
    choices,
    canManage,
    canReviewCv,
    isLocked,
    isMonthClosed,
}: Props) {
    const plants = [...new Set(shipment.stos.map((sto) => sto.sourcePlant))];
    const destinations = [
        ...new Set(shipment.stos.map((sto) => sto.destination)),
    ];
    const canEdit =
        shipment.editable.length > 0 || shipment.editableSto.length > 0;
    const line = shipment.fields.shipping_line_id.text;

    return (
        <>
            <Head title={shipment.cvRef ?? `Trip ${shipment.id}`} />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4">
                <LiveUpdates only={reloaded} tripId={shipment.id} />

                <Button variant="outline" className="w-fit" asChild>
                    <Link
                        href={index({
                            query: { month: shipment.fields.month.value },
                        })}
                    >
                        <ArrowLeft />
                        Back to list
                    </Link>
                </Button>

                <div className="flex flex-wrap items-start justify-between gap-4">
                    <header className="grid min-w-0 gap-1">
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <h2 className="text-3xl font-semibold tracking-tight wrap-anywhere">
                                {shipment.cvRef ?? 'No CV yet'}
                            </h2>
                            <Badge variant="outline">{shipment.status}</Badge>
                            {shipment.action && (
                                <span className="text-sm font-medium text-red-700 dark:text-red-400">
                                    {shipment.action}
                                </span>
                            )}
                        </div>
                        <p className="text-muted-foreground">
                            {plants.join(', ')} to {destinations.join(', ')}
                            {line && `, ${line}`}. Trip {shipment.id}
                        </p>
                    </header>
                    {canManage && <DeleteShipmentDialog shipment={shipment} />}
                </div>

                {sameCv && (
                    <SameCvReview
                        shipment={shipment}
                        sameCv={sameCv}
                        canApprove={canReviewCv}
                    />
                )}

                {canEdit && (
                    <p className="flex items-center gap-2 text-sm text-muted-foreground">
                        <span
                            aria-hidden="true"
                            className="size-3 shrink-0 rounded-sm border bg-editable"
                        />
                        {isLocked
                            ? 'Delivered, so its load and container details are locked. Only the yellow fields can still change. Ask an admin for the rest.'
                            : 'You can edit. Each change is saved right away.'}
                    </p>
                )}

                {isMonthClosed && (
                    <p className="flex items-center gap-2 text-sm text-muted-foreground">
                        <Lock aria-hidden="true" className="size-4 shrink-0" />
                        {shipment.fields.month.text} is closed, so this
                        container cannot be loaded, moved to another month or
                        deleted. Its dates and details can still be saved.
                    </p>
                )}

                <ShipmentProgress shipment={shipment} choices={choices} />

                <div className="grid items-start gap-4 @min-[60rem]:grid-cols-2">
                    <LoadedStos shipment={shipment} canManage={canManage} />
                    <div className="@container min-w-0 divide-y rounded-xl border bg-card px-4">
                        <DetailSection title="Truck and warehouse" open>
                            <DetailFields
                                trip={shipment}
                                fields={[
                                    'plate_number',
                                    'trucker_id',
                                    'warehouse_status_id',
                                    'dispatch_schedule',
                                    'call_time_from',
                                    'call_time_to',
                                    'shipment_mode_id',
                                    'remarks',
                                ]}
                                fieldClasses={{ remarks: '@lg:col-span-2' }}
                                choices={choices}
                                className={columns}
                            />
                        </DetailSection>
                        <DetailSection title="Vessel and booking" open>
                            <DetailFields
                                trip={shipment}
                                fields={vesselFields}
                                fieldClasses={{
                                    eta_port: '@lg:col-start-1',
                                }}
                                choices={choices}
                                className={columns}
                            />
                        </DetailSection>
                        <DetailSection title="Month and notes" open>
                            <DetailFields
                                trip={shipment}
                                fields={['month', 'notes']}
                                fieldClasses={{ notes: '@lg:col-span-2' }}
                                choices={choices}
                                className={columns}
                            />
                        </DetailSection>
                    </div>
                </div>

                <div className="grid items-start gap-4 @min-[60rem]:grid-cols-2">
                    <div className="min-w-0 rounded-xl border bg-card px-4">
                        <DetailSection
                            title="Timeline"
                            summary={lastEntry(shipment.events)}
                        >
                            <ul className="divide-y pb-2 text-sm">
                                {shipment.events.map((event) => (
                                    <li key={event.id} className="py-2">
                                        <p className="wrap-anywhere">
                                            {event.description}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {event.date}
                                            {event.user && `, ${event.user}`}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        </DetailSection>
                    </div>
                    <div className="min-w-0 rounded-xl border bg-card px-4">
                        <DetailSection
                            title="Change history"
                            summary={lastEntry(history)}
                        >
                            <History entries={history} />
                        </DetailSection>
                    </div>
                </div>
            </div>
        </>
    );
}

ShipmentShow.layout = {
    breadcrumbs: [
        {
            title: 'STO monitoring',
            href: index(),
        },
    ],
};

/** When the newest entry was added, to read without opening the list. */
const lastEntry = (entries: { date: string }[]) =>
    entries.length === 0 ? 'nothing yet' : `last ${entries[0].date}`;

function History({ entries }: { entries: ShipmentChange[] }) {
    return (
        <ul className="divide-y pb-2 text-sm">
            {entries.map((entry) => (
                <li key={entry.id} className="grid gap-1 py-2">
                    <p>
                        <span className="font-medium">
                            {entry.user ?? 'System'}
                        </span>
                        <span className="text-muted-foreground">
                            {entry.branch && `, ${entry.branch}`}, {entry.date}
                        </span>
                    </p>
                    <dl className="grid gap-1">
                        {entry.changes.map((change) => (
                            <div
                                key={change.field}
                                className="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-x-4 wrap-anywhere"
                            >
                                <dt className="text-muted-foreground">
                                    {entry.subject && `${entry.subject}, `}
                                    {change.field}
                                </dt>
                                <dd>
                                    {change.old !== undefined && (
                                        <>
                                            <s className="text-muted-foreground">
                                                {change.old ?? 'Blank'}
                                            </s>{' '}
                                            to{' '}
                                        </>
                                    )}
                                    <span className="font-medium">
                                        {change.new ?? 'Blank'}
                                    </span>
                                </dd>
                            </div>
                        ))}
                    </dl>
                </li>
            ))}
        </ul>
    );
}
