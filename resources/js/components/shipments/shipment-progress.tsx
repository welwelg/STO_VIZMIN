import type { ShipmentFieldName } from '@/components/shipments/shipment-field';
import {
    fieldLabel,
    ShipmentField,
} from '@/components/shipments/shipment-field';
import type { StepName } from '@/components/shipments/step-icons';
import { StepIcon } from '@/components/shipments/step-icons';
import type { Choice, ShipmentDetails } from '@/types';

type Step = {
    name: StepName;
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
        <section className="grid gap-3 rounded-xl border bg-card p-4 @min-[60rem]:gap-1.5">
            <div className="flex flex-wrap items-baseline gap-x-3">
                <h3 className="font-semibold">Shipment progress</h3>
                <p className="text-sm text-muted-foreground">
                    One date applies to every STO in this container.
                </p>
            </div>
            {/* The icons are always one line from left to right. On a wide page
                each date is under its icon. On a narrow one the dates do not fit
                there, so they follow in rows of two or three. */}
            <ol className="grid grid-cols-6 gap-x-2 @min-[60rem]:grid-rows-[auto_auto_auto] @min-[60rem]:gap-x-3">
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
                                className="group contents min-w-0 @min-[60rem]:row-span-3 @min-[60rem]:grid @min-[60rem]:grid-rows-subgrid @min-[60rem]:gap-y-1.5"
                            >
                                <div
                                    aria-hidden="true"
                                    className="row-start-1 flex min-w-0 items-center gap-1 @md:gap-2"
                                >
                                    <StepIcon
                                        step={name}
                                        done={done}
                                        className="h-5 @md:h-7"
                                    />
                                    <span className="-mr-1 h-0.5 grow bg-border group-last:hidden @md:mr-0 @min-[60rem]:-mr-1" />
                                </div>
                                <div className="col-span-3 row-span-2 grid min-w-0 grid-rows-subgrid items-start gap-y-1.5 pt-3 @md:col-span-2 @min-[60rem]:col-span-1 @min-[60rem]:p-0">
                                    <div className="text-sm">
                                        <p className="font-medium">
                                            {label}
                                            <span className="sr-only">
                                                {done ? ', done' : ', not yet'}
                                            </span>
                                        </p>
                                        {plan && (
                                            <p className="text-xs text-muted-foreground @min-[60rem]:text-sm">
                                                {plannedLabel ??
                                                    fieldLabel(plan)}{' '}
                                                <span className="whitespace-nowrap">
                                                    {shipment.fields[plan].text}
                                                </span>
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
