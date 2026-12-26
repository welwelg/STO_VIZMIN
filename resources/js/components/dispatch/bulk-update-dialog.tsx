import { Form } from '@inertiajs/react';
import { useId, useState } from 'react';
import { FilterSelect } from '@/components/filter-select';
import InputError from '@/components/input-error';
import type { ShipmentFieldName } from '@/components/shipments/shipment-field';
import { fieldConfig } from '@/components/shipments/shipment-field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useHoldUpdates } from '@/hooks/use-hold-updates';
import { liveHeaders } from '@/hooks/use-queued-save';
import { update } from '@/routes/dispatch';
import type { Choice, DispatchTrip } from '@/types';

/** What containers can have in common, in the order of the work. */
const groups: { title: string; fields: ShipmentFieldName[] }[] = [
    {
        title: 'Truck and warehouse',
        fields: [
            'trucker_id',
            'warehouse_status_id',
            'dispatch_schedule',
            'date_dispatched',
            'call_time_from',
            'call_time_to',
        ],
    },
    {
        title: 'Vessel and booking',
        fields: [
            'vessel',
            'shipping_line_id',
            'etd',
            'eta_port',
            'latest_etd',
            'latest_eta_port',
            'booking_date',
            'shipment_mode_id',
        ],
    },
];

type Props = {
    trips: DispatchTrip[];
    choices: Record<string, Choice[]>;
    onSaved: () => void;
};

/** Gives the selected containers the same details, in one save. */
export function BulkUpdateDialog(props: Props) {
    const [open, setOpen] = useState(false);

    // A reload would bring new versions, and hide that someone else saved first.
    useHoldUpdates(open);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>Update selected</Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-2xl">
                <BulkUpdateForm
                    {...props}
                    onSaved={() => {
                        setOpen(false);
                        props.onSaved();
                    }}
                />
            </DialogContent>
        </Dialog>
    );
}

function BulkUpdateForm({ trips, choices, onSaved }: Props) {
    const [values, setValues] = useState<Record<string, string>>({});
    const id = useId();
    const filled = Object.fromEntries(
        Object.entries(values).filter(([, value]) => value.trim() !== ''),
    );
    const names = trips.map((trip) => trip.cvRef ?? `Trip ${trip.id}`);

    return (
        <>
            <DialogHeader>
                <DialogTitle>
                    Update {trips.length}{' '}
                    {trips.length === 1 ? 'container' : 'containers'}
                </DialogTitle>
                <DialogDescription>
                    What you fill in replaces the value in every selected
                    container. What you leave blank stays as it is.
                </DialogDescription>
            </DialogHeader>
            <p className="max-h-20 overflow-y-auto text-sm wrap-anywhere">
                {names.join(', ')}
            </p>

            <Form
                {...update.form()}
                headers={liveHeaders()}
                options={{ preserveScroll: true, preserveState: true }}
                transform={() => ({
                    ...filled,
                    trips: trips.map(({ id, version }) => ({ id, version })),
                })}
                onSuccess={onSaved}
                disableWhileProcessing
                className="grid min-w-0 gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        {groups.map(({ title, fields }) => {
                            const allowed = fields.filter((name) =>
                                trips.some((trip) =>
                                    trip.editable.includes(name),
                                ),
                            );

                            return (
                                allowed.length > 0 && (
                                    <fieldset key={title}>
                                        <legend className="mb-3 font-semibold">
                                            {title}
                                        </legend>
                                        <div className="grid items-start gap-4 sm:grid-cols-2">
                                            {allowed.map((name) => (
                                                <BulkField
                                                    key={name}
                                                    id={`${id}-${name}`}
                                                    name={name}
                                                    choices={choices[name]}
                                                    value={values[name] ?? ''}
                                                    error={errors[name]}
                                                    onChange={(value) =>
                                                        setValues(
                                                            (current) => ({
                                                                ...current,
                                                                [name]: value,
                                                            }),
                                                        )
                                                    }
                                                />
                                            ))}
                                        </div>
                                    </fieldset>
                                )
                            );
                        })}
                        <InputError role="alert" message={errors.trips} />
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="secondary">
                                    Cancel
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={
                                    processing ||
                                    Object.keys(filled).length === 0
                                }
                            >
                                {processing && <Spinner />}
                                Update {trips.length}{' '}
                                {trips.length === 1
                                    ? 'container'
                                    : 'containers'}
                            </Button>
                        </DialogFooter>
                    </>
                )}
            </Form>
        </>
    );
}

function BulkField({
    id,
    name,
    choices,
    value,
    error,
    onChange,
}: {
    id: string;
    name: ShipmentFieldName;
    /** Makes it a select field. */
    choices?: Choice[];
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    const { label, type } = fieldConfig(name);

    return (
        <div className="grid min-w-0 gap-2">
            {choices ? (
                <FilterSelect
                    id={id}
                    label={label}
                    everything="No change"
                    options={choices.filter((choice) => choice.active)}
                    value={value}
                    onChange={onChange}
                />
            ) : (
                <>
                    <Label htmlFor={id}>{label}</Label>
                    <Input
                        id={id}
                        type={type}
                        value={value}
                        aria-invalid={!!error}
                        aria-describedby={`${id}-error`}
                        onChange={(event) => onChange(event.target.value)}
                    />
                </>
            )}
            <InputError id={`${id}-error`} role="alert" message={error} />
        </div>
    );
}
