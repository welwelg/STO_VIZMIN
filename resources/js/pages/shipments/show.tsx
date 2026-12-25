import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { DeleteShipmentDialog } from '@/components/shipments/delete-shipment-dialog';
import { LiveUpdates } from '@/components/shipments/live-updates';
import { LoadedStos } from '@/components/shipments/loaded-stos';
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
import { SameCvReview } from '@/components/shipments/same-cv-review';
import { ShipmentProgress } from '@/components/shipments/shipment-progress';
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
};

type SectionConfig = {
    title: string;
    fields: ShipmentFieldName[];
    /** Details that belong to each STO, shown after those of the container. */
    stoFields: StoFieldName[];
};

const sections: SectionConfig[] = [
    {
        title: 'Truck and warehouse',
        fields: [
            'plate_number',
            'trucker_id',
            'warehouse_status_id',
            'dispatch_schedule',
            'shipment_mode',
        ],
        stoFields: ['critical_rdd'],
    },
    {
        title: 'Vessel and booking',
        fields: [
            'vessel',
            'cv_ref',
            'booking_no',
            'sd_ref',
            'etd',
            'eta_port',
            'latest_etd',
            'latest_eta_port',
            'shipping_line_id',
        ],
        stoFields: [],
    },
    {
        title: 'Other details',
        fields: ['month', 'call_time_from', 'call_time_to', 'remarks', 'notes'],
        stoFields: [
            'sto_date',
            'transmittal_date',
            'plan_to_dispatch_transmittal',
            'source_area',
            'weeks_cover',
            'str_ref',
        ],
    },
];

const reloaded = ['shipment', 'sameCv', 'history', 'canManage', 'isLocked'];

export default function ShipmentShow({
    shipment,
    sameCv,
    history,
    choices,
    canManage,
    canReviewCv,
    isLocked,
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
                        <h2 className="text-3xl font-semibold tracking-tight wrap-anywhere">
                            {shipment.cvRef ?? 'No CV yet'}
                        </h2>
                        <p className="text-muted-foreground">
                            {plants.join(', ')} to {destinations.join(', ')}
                            {line && `, ${line}`}. Trip {shipment.id}
                        </p>
                        <p className="flex flex-wrap items-center gap-2">
                            <Badge variant="outline">{shipment.status}</Badge>
                            {shipment.action && (
                                <span className="text-sm font-medium text-red-700 dark:text-red-400">
                                    {shipment.action}
                                </span>
                            )}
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

                <div className="grid items-start gap-4 @4xl:grid-cols-2">
                    {/* On a narrow page the STOs come right after the progress. */}
                    <div className="contents min-w-0 gap-4 @4xl:grid">
                        <ShipmentProgress
                            shipment={shipment}
                            choices={choices}
                        />
                        <div className="order-2 min-w-0 divide-y rounded-xl border bg-card px-4 @4xl:order-0">
                            {sections.map((section) => (
                                <Section
                                    key={section.title}
                                    title={section.title}
                                    open={section.title !== 'Other details'}
                                >
                                    <dl className="grid gap-x-4 gap-y-3 pb-4 @md:grid-cols-2">
                                        {section.fields.map((name) => (
                                            <Detail
                                                key={name}
                                                label={fieldLabel(name)}
                                            >
                                                <ShipmentField
                                                    shipment={shipment}
                                                    name={name}
                                                    choices={choices}
                                                />
                                            </Detail>
                                        ))}
                                        {shipment.stos.flatMap((sto) =>
                                            section.stoFields.map((name) => (
                                                <Detail
                                                    key={`${sto.id}-${name}`}
                                                    label={stoFieldLabel(name)}
                                                    note={
                                                        shipment.stos.length > 1
                                                            ? `STO ${sto.number}`
                                                            : undefined
                                                    }
                                                >
                                                    <StoField
                                                        shipment={shipment}
                                                        sto={sto}
                                                        name={name}
                                                    />
                                                </Detail>
                                            )),
                                        )}
                                    </dl>
                                </Section>
                            ))}
                        </div>
                    </div>
                    <div className="order-1 grid min-w-0 gap-4 @4xl:order-0">
                        <LoadedStos shipment={shipment} canManage={canManage} />
                        <div className="rounded-xl border bg-card px-4">
                            <Section title="Timeline" open={false}>
                                <ul className="divide-y pb-2 text-sm">
                                    {shipment.events.map((event) => (
                                        <li key={event.id} className="py-2">
                                            <p className="wrap-anywhere">
                                                {event.description}
                                            </p>
                                            <p className="text-muted-foreground">
                                                {event.date}
                                                {event.user &&
                                                    `, ${event.user}`}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                        </div>
                    </div>
                </div>

                <History entries={history} canEdit={canEdit} />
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

function Detail({
    label,
    note,
    children,
}: {
    label: string;
    note?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid min-w-0 content-start gap-1">
            <dt className="text-sm wrap-anywhere text-muted-foreground">
                {label}
                {note && `, ${note}`}
            </dt>
            <dd className="min-w-0">{children}</dd>
        </div>
    );
}

function Section({
    title,
    open,
    children,
}: {
    title: string;
    open: boolean;
    children: ReactNode;
}) {
    return (
        <details open={open} className="group">
            <summary className="flex cursor-pointer list-none items-center justify-between py-3 font-semibold [&::-webkit-details-marker]:hidden">
                {title}
                <ChevronDown
                    aria-hidden="true"
                    className="size-4 text-muted-foreground group-open:rotate-180"
                />
            </summary>
            {children}
        </details>
    );
}

function History({
    entries,
    canEdit,
}: {
    entries: ShipmentChange[];
    canEdit: boolean;
}) {
    return (
        <section className="rounded-xl border bg-card p-4">
            <h3 className="font-semibold">Change history</h3>
            {entries.length === 0 ? (
                <p className="mt-1 text-sm text-muted-foreground">
                    No changes yet.
                    {canEdit && ' Click a yellow field to edit it.'}
                </p>
            ) : (
                <ul className="mt-2 divide-y text-sm">
                    {entries.map((entry) => (
                        <li key={entry.id} className="grid gap-1 py-2">
                            <p>
                                <span className="font-medium">
                                    {entry.user ?? 'System'}
                                </span>
                                <span className="text-muted-foreground">
                                    {entry.branch && `, ${entry.branch}`},{' '}
                                    {entry.date}
                                </span>
                            </p>
                            {entry.changes.map((change) => (
                                <p key={change.field} className="wrap-anywhere">
                                    {entry.subject && `${entry.subject}, `}
                                    {change.field}:{' '}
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
                                </p>
                            ))}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
