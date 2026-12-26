import { Link } from '@inertiajs/react';
import { ChevronDown, Plus } from 'lucide-react';
import InputError from '@/components/input-error';
import { EditableField } from '@/components/shipments/editable-field';
import {
    Detail,
    DetailFields,
    DetailSection,
} from '@/components/shipments/detail-fields';
import type { StoFieldName } from '@/components/shipments/shipment-field';
import {
    DrField,
    StoField,
    stoFieldLabel,
} from '@/components/shipments/shipment-field';
import { DrBadge } from '@/components/stos/dr-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useQueuedSave } from '@/hooks/use-queued-save';
import { show } from '@/routes/shipments';
import {
    edit as loadItems,
    update as updateLoad,
} from '@/routes/shipments/load';
import { show as showSto } from '@/routes/stos';
import { cn } from '@/lib/utils';
import type { Choice, LoadedSto, ShipmentDetails } from '@/types';

/** With their widths, these fill rows of two and of three. */
const stoFields: { name: StoFieldName; className?: string }[] = [
    { name: 'sto_date' },
    { name: 'transmittal_date' },
    { name: 'weeks_cover' },
    { name: 'plan_to_dispatch_transmittal', className: '@md:col-span-2' },
    { name: 'source_area' },
    { name: 'str_ref' },
    { name: 'critical_rdd', className: '@[17rem]:col-span-2' },
];

const formatNumber = (value: number) => value.toLocaleString('en-US');

export function LoadedStos({
    shipment,
    choices,
    canManage,
}: {
    shipment: ShipmentDetails;
    choices: Record<string, Choice[]>;
    canManage: boolean;
}) {
    const { stos } = shipment;
    const items = stos.flatMap((sto) => sto.items);
    const total = items.reduce((sum, item) => sum + item.loaded, 0);

    return (
        <section className="grid min-w-0 gap-3 rounded-xl border bg-card p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="font-semibold">
                        {stos.length} {stos.length === 1 ? 'STO' : 'STOs'} in
                        this container
                    </h3>
                    <p className="text-sm text-muted-foreground">
                        {items.length} {items.length === 1 ? 'item' : 'items'},
                        total qty {formatNumber(total)}
                    </p>
                </div>
                {canManage && (
                    <Button variant="outline" size="sm" asChild>
                        <Link href={loadItems(shipment.id)}>
                            <Plus />
                            Load more
                        </Link>
                    </Button>
                )}
            </div>
            <DetailFields
                trip={shipment}
                fields={['remarks']}
                choices={choices}
                className="empty:hidden"
            />
            {stos.map((sto) => (
                <LoadedStoDetails
                    key={sto.id}
                    sto={sto}
                    shipment={shipment}
                    canManage={canManage}
                />
            ))}
        </section>
    );
}

function LoadedStoDetails({
    sto,
    shipment,
    canManage,
}: {
    sto: LoadedSto;
    shipment: ShipmentDetails;
    canManage: boolean;
}) {
    const total = sto.items.reduce((sum, item) => sum + item.loaded, 0);
    // The page title already names the route when it is the same for all.
    const isMixed = shipment.stos.some(
        (other) =>
            other.sourcePlant !== sto.sourcePlant ||
            other.destination !== sto.destination,
    );

    const canEditDr = shipment.editableSto.includes('dr_number');

    return (
        <details open className="group/sto min-w-0 rounded-lg border">
            <summary className="flex cursor-pointer list-none items-center gap-3 p-3 [&::-webkit-details-marker]:hidden">
                <span className="grid min-w-0 flex-1 gap-1">
                    <span className="flex flex-wrap items-center gap-2 font-semibold wrap-anywhere">
                        STO {sto.number}
                        <Badge variant="outline">
                            {sto.loadType === 'PRIMARY' ? 'Primary' : 'Co-load'}
                        </Badge>
                    </span>
                    <span
                        className={cn(
                            'flex flex-wrap items-center gap-1 text-sm text-muted-foreground',
                            // The yellow field below already shows it.
                            canEditDr && 'group-open/sto:hidden',
                        )}
                    >
                        DR
                        {sto.drs.map((dr) => (
                            <DrBadge key={dr.id} number={dr.number} />
                        ))}
                    </span>
                </span>
                <span className="text-right text-sm">
                    <span className="block font-semibold tabular-nums">
                        {formatNumber(total)}
                    </span>
                    <span className="text-muted-foreground">
                        {sto.items.length}{' '}
                        {sto.items.length === 1 ? 'item' : 'items'}
                    </span>
                </span>
                <ChevronDown
                    aria-hidden="true"
                    className="size-4 shrink-0 text-muted-foreground group-open/sto:rotate-180"
                />
            </summary>

            <div className="grid gap-2 px-3 pb-3 text-sm">
                {canEditDr &&
                    sto.drs.map((dr) => (
                        <div key={dr.id} className="flex items-start gap-2">
                            <span className="py-1.5">DR #</span>
                            <div className="w-40 min-w-0">
                                <DrField sto={sto} dr={dr} />
                            </div>
                        </div>
                    ))}
                {isMixed && (
                    <p className="text-muted-foreground">
                        {sto.sourcePlant} to {sto.destination}
                    </p>
                )}
                {sto.otherContainers.length > 0 && (
                    <p className="text-muted-foreground">
                        This STO is split. The rest is in{' '}
                        {sto.otherContainers.map((other, position) => (
                            <span key={other.id}>
                                {position > 0 && ', '}
                                <Link
                                    href={show(other.id)}
                                    className="text-foreground underline underline-offset-4"
                                >
                                    {other.cvRef ??
                                        `trip ${other.id}, no CV yet`}
                                </Link>
                            </span>
                        ))}
                        .
                    </p>
                )}

                <ul className="divide-y border-y">
                    {sto.items.map((item) => (
                        <li
                            key={item.id}
                            className="flex items-start justify-between gap-4 py-2"
                        >
                            <span className="min-w-0 wrap-anywhere">
                                {item.description}
                                <span className="block text-muted-foreground">
                                    {item.code}
                                    {sto.drs.length > 1 &&
                                        `, DR ${item.dr ?? 'to follow'}`}
                                    {item.weeksCover &&
                                        `, weeks cover ${Number(item.weeksCover)}`}
                                    {item.strRef && `, STR ${item.strRef}`}
                                </span>
                                {item.loaded !== item.quantity && (
                                    <span className="block text-muted-foreground">
                                        STO qty {formatNumber(item.quantity)},{' '}
                                        {formatNumber(item.remaining)} not
                                        loaded yet
                                    </span>
                                )}
                            </span>
                            <span className="w-28 shrink-0 text-right">
                                <EditableField
                                    label={`Quantity of ${item.code}`}
                                    type="number"
                                    value={String(item.loaded)}
                                    text={formatNumber(item.loaded)}
                                    editable={canManage}
                                    url={updateLoad.url(shipment.id)}
                                    body={(quantity) => ({
                                        version: shipment.version,
                                        quantities: { [item.id]: quantity },
                                    })}
                                    errorKey={`quantities.${item.id}`}
                                />
                            </span>
                        </li>
                    ))}
                </ul>

                <DetailSection
                    title="STO details"
                    open={shipment.stos.length === 1}
                >
                    <div className="@container border-b pb-4">
                        <dl className="grid gap-x-4 gap-y-3 @[17rem]:grid-cols-2 @md:grid-cols-3">
                            {stoFields.map(({ name, className }) => (
                                <Detail
                                    key={name}
                                    label={stoFieldLabel(name)}
                                    className={className}
                                >
                                    <StoField
                                        shipment={shipment}
                                        sto={sto}
                                        name={name}
                                    />
                                </Detail>
                            ))}
                        </dl>
                    </div>
                </DetailSection>

                <div className="flex flex-wrap items-center gap-2">
                    <Button variant="ghost" size="sm" asChild>
                        <Link href={showSto(sto.id)}>Open STO</Link>
                    </Button>
                    {canManage && shipment.stos.length > 1 && (
                        <RemoveSto sto={sto} shipment={shipment} />
                    )}
                </div>
            </div>
        </details>
    );
}

function RemoveSto({
    sto,
    shipment,
}: {
    sto: LoadedSto;
    shipment: ShipmentDetails;
}) {
    const { error, saving, save } = useQueuedSave<number>({
        url: updateLoad.url(shipment.id),
        body: (quantity) => ({
            version: shipment.version,
            quantities: Object.fromEntries(
                sto.items.map((item) => [item.id, quantity]),
            ),
        }),
    });

    return (
        <>
            <Button
                variant="ghost"
                size="sm"
                disabled={saving}
                onClick={() => save(0)}
            >
                Take off this container
            </Button>
            <InputError role="alert" message={error} />
        </>
    );
}
