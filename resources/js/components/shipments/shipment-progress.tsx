import type { ShipmentFieldName } from '@/components/shipments/shipment-field';
import {
    fieldLabel,
    ShipmentField,
} from '@/components/shipments/shipment-field';
import { cn } from '@/lib/utils';
import type { Choice, ShipmentDetails } from '@/types';

type Step = {
    name: ShipmentFieldName;
    label: string;
    /** The planned date to show under it. */
    planned?: ShipmentFieldName[];
    /** What to call that date, when its field name is not clear here. */
    plannedLabel?: string;
};

const steps: Step[] = [
    { name: 'booking_date', label: 'Booked' },
    {
        name: 'date_dispatched',
        label: 'Dispatched',
        planned: ['dispatch_schedule'],
        plannedLabel: 'Planned',
    },
    { name: 'atd', label: 'Departed', planned: ['latest_etd', 'etd'] },
    {
        name: 'ata_port',
        label: 'Arrived',
        planned: ['latest_eta_port', 'eta_port'],
    },
    { name: 'discharged_date', label: 'Discharged' },
    { name: 'delivered_date', label: 'Delivered' },
];

export function ShipmentProgress({
    shipment,
    choices,
}: {
    shipment: ShipmentDetails;
    choices: Record<string, Choice[]>;
}) {
    return (
        <section className="grid gap-3 rounded-xl border bg-card p-4">
            <div className="flex flex-wrap items-baseline gap-x-3">
                <h3 className="font-semibold">Shipment progress</h3>
                <p className="text-sm text-muted-foreground">
                    One date applies to every STO in this container.
                </p>
            </div>
            {/* From top to bottom on a narrow page, from left to right on a
                wide one. There the steps share their rows, so the dates align. */}
            <ol className="@min-[60rem]:grid @min-[60rem]:grid-cols-6 @min-[60rem]:grid-rows-[auto_auto_auto] @min-[60rem]:gap-x-3">
                {steps.map(
                    ({ name, label, planned = [], plannedLabel }, position) => {
                        // A container in the system is always booked.
                        const done =
                            position === 0 ||
                            shipment.fields[name].value !== '';
                        const plan = planned.find(
                            (field) => shipment.fields[field].text,
                        );

                        return (
                            <li
                                key={name}
                                className="group grid min-w-0 grid-cols-[1rem_minmax(0,1fr)] gap-x-3 @min-[60rem]:row-span-3 @min-[60rem]:grid-cols-1 @min-[60rem]:grid-rows-subgrid @min-[60rem]:gap-y-1.5"
                            >
                                <div
                                    aria-hidden="true"
                                    className="flex flex-col items-center @min-[60rem]:flex-row"
                                >
                                    <span
                                        className={cn(
                                            'mt-2.5 size-4 shrink-0 rounded-full border-3 @min-[60rem]:mt-0',
                                            done && 'border-vessel bg-vessel',
                                        )}
                                    />
                                    <span className="w-0.5 grow bg-border group-last:hidden @min-[60rem]:-mr-3 @min-[60rem]:h-0.5 @min-[60rem]:w-auto" />
                                </div>
                                <div className="grid min-w-0 gap-x-3 pb-3 @md:grid-cols-[minmax(0,1fr)_12rem] @min-[60rem]:row-span-2 @min-[60rem]:grid-cols-1 @min-[60rem]:grid-rows-subgrid @min-[60rem]:pb-0">
                                    <div className="py-1.5 text-sm @min-[60rem]:py-0">
                                        <p className="font-medium">
                                            {label}
                                            <span className="sr-only">
                                                {done ? ', done' : ', not yet'}
                                            </span>
                                        </p>
                                        {plan && (
                                            <p className="text-muted-foreground">
                                                {plannedLabel ??
                                                    fieldLabel(plan)}{' '}
                                                {shipment.fields[plan].text}
                                            </p>
                                        )}
                                    </div>
                                    <ShipmentField
                                        shipment={shipment}
                                        name={name}
                                        choices={choices}
                                    />
                                </div>
                            </li>
                        );
                    },
                )}
            </ol>
        </section>
    );
}
