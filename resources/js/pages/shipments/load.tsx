import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import { ChoiceSelect } from '@/components/choice-select';
import type { FilterOption } from '@/components/filter-select';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { SearchInput } from '@/components/search-input';
import { LiveUpdates } from '@/components/shipments/live-updates';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useHoldUpdates } from '@/hooks/use-hold-updates';
import { create, index, show, store } from '@/routes/shipments';
import { add, edit } from '@/routes/shipments/load';
import type { Choice, StoToLoad } from '@/types';

type Props = {
    search: string;
    stos: StoToLoad[];
    hasMore: boolean;
} & (
    | {
          shipment: {
              id: number;
              cvRef: string | null;
              version: number;
              branch: string;
          };
      }
    | {
          shipment: null;
          today: string;
          /** The open month to work in. */
          month: string;
          months: FilterOption[];
          shippingLines: Choice[];
      }
);

/** What the user chose. It stays when another search hides the item. */
type Load = { itemId: number; stoNumber: string; quantity: string };

const reloaded = ['shipment', 'stos', 'hasMore'];

export default function ShipmentLoad(props: Props) {
    const { shipment, search, stos, hasMore } = props;
    const [loads, setLoads] = useState<Load[]>([]);
    const [monthChosen, setMonthChosen] = useState(false);
    const form = useForm({
        month: shipment ? '' : props.month,
        booking_date: shipment ? '' : props.today,
        shipping_line_id: '',
        cv_ref: '',
    });
    const errors: Record<string, string | undefined> = form.errors;

    const chosen = loads.filter((load) => load.quantity !== '');
    const total = chosen.reduce((sum, load) => sum + Number(load.quantity), 0);
    const stoNumbers = [...new Set(chosen.map((load) => load.stoNumber))];

    useHoldUpdates(chosen.length > 0);

    const setQuantities = (changes: Load[]) => {
        setLoads((current) => {
            const next = current.map(
                (load) =>
                    changes.find((change) => change.itemId === load.itemId) ??
                    load,
            );

            return [
                ...next,
                ...changes.filter(
                    (change) =>
                        !current.some((load) => load.itemId === change.itemId),
                ),
            ].filter((load) => load.quantity !== '');
        });
        form.clearErrors();
    };

    const errorOf = (itemId: number) => {
        const position = chosen.findIndex((load) => load.itemId === itemId);

        return position < 0 ? undefined : errors[`loads.${position}.quantity`];
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const items = chosen.map((load) => ({
            item_id: load.itemId,
            quantity: load.quantity,
        }));

        form.transform((data) =>
            shipment
                ? ({ version: shipment.version, loads: items } as never)
                : ({ ...data, loads: items } as never),
        );
        form.post(shipment ? add.url(shipment.id) : store.url(), {
            preserveScroll: true,
        });
    };

    const title = shipment
        ? `Load more in ${shipment.cvRef ?? `trip ${shipment.id}`}`
        : 'Add container';

    return (
        <>
            <Head title={title} />

            <form
                onSubmit={submit}
                className="@container flex min-w-0 flex-1 flex-col gap-6 p-4"
            >
                {shipment && (
                    <LiveUpdates only={reloaded} tripId={shipment.id} />
                )}

                <div className="[&>header]:mb-0">
                    <Heading
                        title={title}
                        description={
                            shipment
                                ? `Only STOs to the ${shipment.branch} branch with quantity left`
                                : 'Choose what goes inside. You can add the vessel, truck and dates after.'
                        }
                    />
                </div>

                {(errors.version || errors.loads) && (
                    <Alert variant="destructive" role="alert">
                        <AlertDescription>
                            {errors.version ?? errors.loads}
                        </AlertDescription>
                    </Alert>
                )}

                {!shipment && (
                    <div className="grid gap-4 @lg:grid-cols-2 @4xl:grid-cols-4">
                        <Field
                            id="booking_date"
                            label="Booking date"
                            error={errors.booking_date}
                        >
                            <Input
                                id="booking_date"
                                type="date"
                                value={form.data.booking_date}
                                aria-invalid={!!errors.booking_date}
                                aria-describedby="booking_date-error"
                                onChange={({ target }) => {
                                    const month = target.value.slice(0, 7);
                                    const follows =
                                        !monthChosen &&
                                        props.months.some(
                                            ({ value }) => value === month,
                                        );

                                    form.setData({
                                        ...form.data,
                                        booking_date: target.value,
                                        ...(follows && { month }),
                                    });
                                }}
                            />
                        </Field>
                        <Field
                            id="month"
                            label="Month in the report"
                            error={errors.month}
                        >
                            <ChoiceSelect
                                id="month"
                                choices={props.months.map((month) => ({
                                    ...month,
                                    active: true,
                                }))}
                                savedValue=""
                                invalid={!!errors.month}
                                value={form.data.month}
                                onValueChange={(month) => {
                                    setMonthChosen(true);
                                    form.setData('month', month);
                                }}
                            />
                        </Field>
                        <Field
                            id="shipping_line_id"
                            label="Shipping line (optional)"
                            error={errors.shipping_line_id}
                        >
                            <ChoiceSelect
                                id="shipping_line_id"
                                choices={props.shippingLines}
                                savedValue=""
                                invalid={!!errors.shipping_line_id}
                                value={form.data.shipping_line_id}
                                onValueChange={(line) =>
                                    form.setData('shipping_line_id', line)
                                }
                            />
                        </Field>
                        <Field
                            id="cv_ref"
                            label="CV Ref. (optional)"
                            error={errors.cv_ref}
                        >
                            <Input
                                id="cv_ref"
                                maxLength={50}
                                value={form.data.cv_ref}
                                aria-invalid={!!errors.cv_ref}
                                aria-describedby="cv_ref-error"
                                onChange={({ target }) =>
                                    form.setData('cv_ref', target.value)
                                }
                            />
                        </Field>
                    </div>
                )}

                <section className="grid min-w-0 gap-3">
                    <h3 className="font-semibold">Items to load</h3>
                    <SearchInput
                        label="Search STOs to load"
                        placeholder="Search STO, DR or item"
                        initialValue={search}
                        url={(options) =>
                            shipment
                                ? edit.url(shipment.id, options)
                                : create.url(options)
                        }
                        only={['stos', 'search', 'hasMore']}
                    />

                    {stos.length === 0 && (
                        <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                            {search
                                ? 'No STOs with quantity left match your search.'
                                : 'No STOs have quantity left to load.'}
                        </p>
                    )}
                    {stos.map((sto) => (
                        <StoItems
                            key={sto.id}
                            sto={sto}
                            loads={loads}
                            errorOf={errorOf}
                            onChange={setQuantities}
                        />
                    ))}
                    {hasMore && (
                        <p className="text-sm text-muted-foreground">
                            Only the newest STOs are shown. Search to find
                            others.
                        </p>
                    )}
                </section>

                <div className="sticky bottom-0 -mx-4 mt-auto -mb-4 flex flex-wrap items-center justify-between gap-3 border-t bg-background p-4">
                    <p aria-live="polite" className="text-sm wrap-anywhere">
                        {chosen.length === 0
                            ? 'Nothing chosen yet.'
                            : `${chosen.length} ${chosen.length === 1 ? 'item' : 'items'}, qty ${total.toLocaleString('en-US')}, from STO ${stoNumbers.join(', ')}`}
                    </p>
                    <div className="flex gap-2">
                        <Button variant="outline" asChild>
                            <Link href={shipment ? show(shipment.id) : index()}>
                                Cancel
                            </Link>
                        </Button>
                        <Button
                            type="submit"
                            disabled={form.processing || chosen.length === 0}
                        >
                            {form.processing && <Spinner />}
                            {shipment ? 'Load items' : 'Add container'}
                        </Button>
                    </div>
                </div>
            </form>
        </>
    );
}

ShipmentLoad.layout = {
    breadcrumbs: [
        {
            title: 'STO monitoring',
            href: index(),
        },
    ],
};

function Field({
    id,
    label,
    error,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid min-w-0 content-start gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

function StoItems({
    sto,
    loads,
    errorOf,
    onChange,
}: {
    sto: StoToLoad;
    loads: Load[];
    errorOf: (itemId: number) => string | undefined;
    onChange: (changes: Load[]) => void;
}) {
    const open = sto.items.filter((item) => item.remaining > 0);

    return (
        <div className="min-w-0 rounded-xl border bg-card">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b p-3">
                <div className="min-w-0">
                    <p className="font-semibold wrap-anywhere">
                        STO {sto.number}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {sto.sourcePlant} to {sto.destination}
                    </p>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() =>
                        onChange(
                            open.map((item) => ({
                                itemId: item.id,
                                stoNumber: sto.number,
                                quantity: String(item.remaining),
                            })),
                        )
                    }
                >
                    Load all that is left
                </Button>
            </div>
            <ul className="divide-y">
                {sto.items.map((item) => {
                    const error = errorOf(item.id);
                    const loaded = item.quantity - item.remaining;

                    return (
                        <li
                            key={item.id}
                            className="flex flex-wrap items-start justify-between gap-3 p-3 text-sm"
                        >
                            <div className="min-w-0 flex-1 basis-48 wrap-anywhere">
                                <p>{item.description}</p>
                                <p className="text-muted-foreground">
                                    {item.code}, DR {item.dr ?? 'to follow'},
                                    line {item.line}
                                </p>
                                <p className="text-muted-foreground tabular-nums">
                                    Qty {item.quantity.toLocaleString('en-US')},
                                    loaded {loaded.toLocaleString('en-US')},{' '}
                                    <span className="font-medium text-foreground">
                                        {item.remaining.toLocaleString('en-US')}{' '}
                                        left
                                    </span>
                                </p>
                            </div>
                            {item.remaining > 0 && (
                                <div className="grid w-32 gap-1">
                                    <Input
                                        type="number"
                                        min={1}
                                        max={item.remaining}
                                        aria-label={`Quantity to load of ${item.code}, STO ${sto.number}, line ${item.line}`}
                                        aria-invalid={!!error}
                                        aria-describedby={`load-${item.id}-error`}
                                        placeholder="Quantity"
                                        value={
                                            loads.find(
                                                (load) =>
                                                    load.itemId === item.id,
                                            )?.quantity ?? ''
                                        }
                                        onChange={({ target }) =>
                                            onChange([
                                                {
                                                    itemId: item.id,
                                                    stoNumber: sto.number,
                                                    quantity: target.value,
                                                },
                                            ])
                                        }
                                    />
                                    <InputError
                                        id={`load-${item.id}-error`}
                                        message={error}
                                    />
                                </div>
                            )}
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}
