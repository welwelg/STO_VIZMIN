import { Head, Link, useForm } from '@inertiajs/react';
import { CornerUpRight, Plus, Trash2 } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { ChoiceSelect } from '@/components/choice-select';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { ProductCombobox } from '@/components/stos/product-combobox';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { index, show, store, update } from '@/routes/stos';
import type { Choice, EditableSto, StoProduct } from '@/types';

type Props = {
    /** The STO to edit, or null to add one. */
    sto: EditableSto | null;
    sourcePlants: Choice[];
    destinations: Choice[];
    can: { manage: boolean; editCriticalRdd: boolean };
};

type ItemInput = {
    key: string;
    id: number | null;
    product: StoProduct | null;
    productLocked: boolean;
    quantity: string;
};

type DrInput = {
    key: string;
    id: number | null;
    dr_number: string;
    items: ItemInput[];
};

type StoInput = ReturnType<typeof initialValues>;

let lastKey = 0;
const newKey = () => `new-${++lastKey}`;

const newItem = (key = newKey()): ItemInput => ({
    key,
    id: null,
    product: null,
    productLocked: false,
    quantity: '',
});

const newDr = (key = newKey()): DrInput => ({
    key,
    id: null,
    dr_number: '',
    items: [newItem(`${key}-item`)],
});

const isBlank = (item: ItemInput) =>
    item.id === null && item.product === null && item.quantity === '';

const initialValues = (sto: EditableSto | null) => ({
    version: sto?.version ?? null,
    sto_number: sto?.number ?? '',
    source_plant_id: sto?.sourcePlantId ?? '',
    destination_id: sto?.destinationId ?? '',
    source_area: sto?.sourceArea ?? '',
    sto_date: sto?.stoDate ?? '',
    transmittal_date: sto?.transmittalDate ?? '',
    plan_to_dispatch_transmittal: sto?.planToDispatchTransmittal ?? '',
    weeks_cover: sto?.weeksCover ?? '',
    str_ref: sto?.strRef ?? '',
    critical_rdd: sto?.criticalRdd ?? '',
    notes: sto?.notes ?? '',
    drs: sto
        ? sto.drs.map((dr): DrInput => ({
              key: `dr-${dr.id}`,
              id: dr.id,
              dr_number: dr.number ?? '',
              items: dr.items.map((item) => ({
                  key: `item-${item.id}`,
                  id: item.id,
                  product: item.product,
                  productLocked: sto.lockedItems.includes(item.id),
                  quantity: String(item.quantity),
              })),
          }))
        : // A fixed key, so the server and the browser render the same IDs.
          [newDr('first')],
});

/** Quantities pasted from Excel can look like 1,000. */
const toPayload = (data: StoInput) => ({
    ...data,
    drs: data.drs.map((dr) => ({
        id: dr.id,
        dr_number: dr.dr_number,
        items: dr.items.map((item) => ({
            id: item.id,
            product_id: item.product?.id ?? null,
            quantity: item.quantity.replace(/[,\s]/g, ''),
        })),
    })),
});

/** The form is long, so bring the first problem into view. */
const focusFirstError = () =>
    setTimeout(() =>
        document
            .querySelector<HTMLElement>('form [aria-invalid=true]')
            ?.focus(),
    );

export default function StoForm({
    sto,
    sourcePlants,
    destinations,
    can,
}: Props) {
    const form = useForm<StoInput>(() => initialValues(sto));
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        form.transform(toPayload);
        form.submit(sto ? update(sto.id) : store(), {
            onError: focusFirstError,
        });
    };

    const updateDr = (key: string, change: (dr: DrInput) => DrInput) =>
        setData((current) => ({
            ...current,
            drs: current.drs.map((dr) => (dr.key === key ? change(dr) : dr)),
        }));

    /** Without a target, the item goes to a new DR. */
    const moveItem = (from: string, itemKey: string, to?: string) => {
        const target = to ?? newKey();

        setData((current) => {
            const item = current.drs
                .find(({ key }) => key === from)
                ?.items.find(({ key }) => key === itemKey);

            if (!item) {
                return current;
            }

            const drs = current.drs.map((dr) => {
                if (dr.key === from) {
                    const items = dr.items.filter(({ key }) => key !== itemKey);

                    // The user decides if the empty DR is removed or filled in.
                    return { ...dr, items: items.length ? items : [newItem()] };
                }

                return dr.key === target
                    ? {
                          ...dr,
                          items: [
                              ...dr.items.filter((other) => !isBlank(other)),
                              item,
                          ],
                      }
                    : dr;
            });

            return {
                ...current,
                drs: to ? drs : [...drs, { ...newDr(target), items: [item] }],
            };
        });

        // Show where the item went, and let the user type the number of a new DR.
        setTimeout(() =>
            document.getElementById(`dr-${target}-number`)?.focus(),
        );
    };

    const textInput = (
        name: Exclude<keyof StoInput, 'version' | 'drs'>,
        label: string,
        props: { type?: 'date'; maxLength?: number; required?: boolean } = {},
    ) => (
        <Field id={name} label={label} error={errors[name]}>
            <Input
                id={name}
                value={data[name]}
                onChange={(event) => setData(name, event.target.value)}
                autoComplete="off"
                aria-invalid={!!errors[name]}
                aria-describedby={`${name}-error`}
                {...props}
            />
        </Field>
    );

    const title = sto ? `Edit STO ${sto.number}` : 'Add STO';

    return (
        <>
            <Head title={title} />

            <form
                onSubmit={submit}
                className="@container flex w-full max-w-5xl min-w-0 flex-1 flex-col gap-6 p-4 wrap-anywhere [&>header]:mb-0"
            >
                <Heading
                    title={title}
                    description="One STO can have several DRs, each with its own items."
                />

                {errors.version && (
                    <Alert variant="destructive">
                        <AlertTitle>{errors.version}</AlertTitle>
                        <AlertDescription>
                            <p>
                                Copy anything you still need, then load the
                                latest version and enter your changes again.
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                className="text-foreground"
                                onClick={() => window.location.reload()}
                            >
                                Load the latest version
                            </Button>
                        </AlertDescription>
                    </Alert>
                )}

                <fieldset
                    disabled={!can.manage}
                    className="grid min-w-0 items-start gap-5 @lg:grid-cols-2 @3xl:grid-cols-3"
                >
                    <legend className="sr-only">STO details</legend>
                    {textInput('sto_number', 'STO #', {
                        required: true,
                        maxLength: 50,
                    })}
                    <Field
                        id="source_plant_id"
                        label="Source plant"
                        error={errors.source_plant_id}
                    >
                        <ChoiceSelect
                            id="source_plant_id"
                            choices={sourcePlants}
                            savedValue={sto?.sourcePlantId ?? ''}
                            value={data.source_plant_id}
                            onValueChange={(value) =>
                                setData('source_plant_id', value)
                            }
                            invalid={!!errors.source_plant_id}
                        />
                    </Field>
                    <Field
                        id="destination_id"
                        label="Destination"
                        error={errors.destination_id}
                    >
                        <ChoiceSelect
                            id="destination_id"
                            choices={destinations}
                            savedValue={sto?.destinationId ?? ''}
                            value={data.destination_id}
                            onValueChange={(value) =>
                                setData('destination_id', value)
                            }
                            invalid={!!errors.destination_id}
                        />
                    </Field>
                    {textInput('sto_date', 'STO date', { type: 'date' })}
                    {textInput('transmittal_date', 'Transmittal date', {
                        type: 'date',
                    })}
                    {textInput(
                        'plan_to_dispatch_transmittal',
                        'Plan to dispatch transmittal',
                        { maxLength: 100 },
                    )}
                    {textInput('source_area', 'Source area', {
                        maxLength: 100,
                    })}
                    {textInput('weeks_cover', 'Weeks cover', {
                        maxLength: 100,
                    })}
                    {textInput('str_ref', 'STR Ref.', { maxLength: 100 })}
                </fieldset>

                <div className="grid min-w-0 items-start gap-5 @3xl:grid-cols-2">
                    <Field
                        id="critical_rdd"
                        label="CRITICAL-RDD"
                        error={errors.critical_rdd}
                        help={
                            can.editCriticalRdd
                                ? 'Saved exactly as you type it.'
                                : 'You do not have permission to change this.'
                        }
                    >
                        <Textarea
                            id="critical_rdd"
                            value={data.critical_rdd}
                            onChange={(event) =>
                                setData('critical_rdd', event.target.value)
                            }
                            disabled={!can.editCriticalRdd}
                            maxLength={2000}
                            aria-invalid={!!errors.critical_rdd}
                            aria-describedby="critical_rdd-help critical_rdd-error"
                        />
                    </Field>
                    <Field id="notes" label="Notes" error={errors.notes}>
                        <Textarea
                            id="notes"
                            value={data.notes}
                            onChange={(event) =>
                                setData('notes', event.target.value)
                            }
                            disabled={!can.manage}
                            maxLength={2000}
                            aria-invalid={!!errors.notes}
                            aria-describedby="notes-error"
                        />
                    </Field>
                </div>

                {data.drs.map((dr, position) => (
                    <DrFields
                        key={dr.key}
                        dr={dr}
                        position={position}
                        errors={errors}
                        disabled={!can.manage}
                        otherDrs={data.drs.flatMap((other, otherPosition) =>
                            other.key === dr.key
                                ? []
                                : [
                                      {
                                          key: other.key,
                                          label: `DR ${otherPosition + 1} (${other.dr_number.trim() || 'to follow'})`,
                                      },
                                  ],
                        )}
                        onChange={(change) => updateDr(dr.key, change)}
                        onMoveItem={(itemKey, to) =>
                            moveItem(dr.key, itemKey, to)
                        }
                        onRemove={
                            data.drs.length > 1
                                ? () =>
                                      setData((current) => ({
                                          ...current,
                                          drs: current.drs.filter(
                                              ({ key }) => key !== dr.key,
                                          ),
                                      }))
                                : undefined
                        }
                    />
                ))}
                <InputError role="alert" message={errors.drs} />

                {can.manage && (
                    <Button
                        type="button"
                        variant="outline"
                        className="self-start"
                        onClick={() =>
                            setData((current) => ({
                                ...current,
                                drs: [...current.drs, newDr()],
                            }))
                        }
                    >
                        <Plus />
                        Add another DR
                    </Button>
                )}

                <div className="flex flex-wrap gap-2 border-t pt-4">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}
                        {sto ? 'Save changes' : 'Add STO'}
                    </Button>
                    <Button variant="secondary" asChild>
                        <Link href={sto ? show(sto.id) : index()}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

StoForm.layout = {
    breadcrumbs: [
        {
            title: 'STOs',
            href: index(),
        },
    ],
};

/** A label, its input, and an error message with the id `${id}-error`. */
function Field({
    id,
    label,
    error,
    help,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    help?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid min-w-0 gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {help && (
                <p id={`${id}-help`} className="text-sm text-muted-foreground">
                    {help}
                </p>
            )}
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

function DrFields({
    dr,
    position,
    errors,
    disabled,
    otherDrs,
    onChange,
    onMoveItem,
    onRemove,
}: {
    dr: DrInput;
    position: number;
    errors: Record<string, string | undefined>;
    disabled: boolean;
    otherDrs: { key: string; label: string }[];
    onChange: (change: (dr: DrInput) => DrInput) => void;
    /** Without a target, the item goes to a new DR. */
    onMoveItem: (itemKey: string, to?: string) => void;
    /** Left out for the only DR, because an STO needs one. */
    onRemove?: () => void;
}) {
    const id = `dr-${dr.key}`;
    const errorPath = `drs.${position}`;
    const numberError = errors[`${errorPath}.dr_number`];

    const updateItem = (key: string, change: Partial<ItemInput>) =>
        onChange((current) => ({
            ...current,
            items: current.items.map((item) =>
                item.key === key ? { ...item, ...change } : item,
            ),
        }));

    return (
        <fieldset
            disabled={disabled}
            className="grid min-w-0 gap-5 rounded-lg border p-4"
        >
            <legend className="px-1 text-sm font-medium">
                DR {position + 1}
            </legend>

            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="w-full max-w-sm">
                    <Field
                        id={`${id}-number`}
                        label="DR #"
                        error={numberError}
                        help="Leave blank if it is to follow."
                    >
                        <Input
                            id={`${id}-number`}
                            value={dr.dr_number}
                            onChange={(event) =>
                                onChange((current) => ({
                                    ...current,
                                    dr_number: event.target.value,
                                }))
                            }
                            maxLength={50}
                            autoComplete="off"
                            aria-invalid={!!numberError}
                            aria-describedby={`${id}-number-help ${id}-number-error`}
                        />
                    </Field>
                </div>
                {onRemove && (
                    <Button
                        type="button"
                        variant="outline"
                        className="text-red-600 hover:text-red-600 dark:text-red-400 dark:hover:text-red-400"
                        onClick={onRemove}
                    >
                        <Trash2 />
                        Remove DR {position + 1}
                    </Button>
                )}
            </div>

            <ol className="grid min-w-0 gap-4">
                {dr.items.map((item, itemPosition) => {
                    const itemId = `${id}-${item.key}`;
                    const itemPath = `${errorPath}.items.${itemPosition}`;
                    const productError = errors[`${itemPath}.product_id`];
                    const quantityError = errors[`${itemPath}.quantity`];

                    return (
                        <li
                            key={item.key}
                            className="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-start gap-3 border-t pt-4 @2xl:grid-cols-[minmax(0,1fr)_9rem_auto]"
                        >
                            <div className="col-span-2 min-w-0 @2xl:col-span-1">
                                <Field
                                    id={`${itemId}-product`}
                                    label={`Item ${itemPosition + 1}`}
                                    error={productError}
                                    help={
                                        item.productLocked
                                            ? 'Already delivered, so only an admin can change the product.'
                                            : undefined
                                    }
                                >
                                    {item.productLocked ? (
                                        <Input
                                            id={`${itemId}-product`}
                                            value={`${item.product?.code} – ${item.product?.description}`}
                                            readOnly
                                            className="bg-muted"
                                            aria-invalid={!!productError}
                                            aria-describedby={`${itemId}-product-help ${itemId}-product-error`}
                                        />
                                    ) : (
                                        <ProductCombobox
                                            id={`${itemId}-product`}
                                            value={item.product}
                                            onChange={(product) =>
                                                updateItem(item.key, {
                                                    product,
                                                })
                                            }
                                            invalid={!!productError}
                                            autoFocus={
                                                item.id === null &&
                                                itemPosition > 0
                                            }
                                        />
                                    )}
                                </Field>
                            </div>
                            <Field
                                id={`${itemId}-quantity`}
                                label="Quantity"
                                error={quantityError}
                            >
                                <Input
                                    id={`${itemId}-quantity`}
                                    inputMode="numeric"
                                    value={item.quantity}
                                    onChange={(event) =>
                                        updateItem(item.key, {
                                            quantity: event.target.value,
                                        })
                                    }
                                    autoComplete="off"
                                    aria-invalid={!!quantityError}
                                    aria-describedby={`${itemId}-quantity-error`}
                                />
                            </Field>
                            <div className="mt-5.5 flex gap-2">
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            aria-label={`Move item ${itemPosition + 1} of DR ${position + 1} to another DR`}
                                            disabled={
                                                isBlank(item) ||
                                                (otherDrs.length === 0 &&
                                                    dr.items.length === 1)
                                            }
                                        >
                                            <CornerUpRight />
                                            Move to DR
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        {otherDrs.map((other) => (
                                            <DropdownMenuItem
                                                key={other.key}
                                                onSelect={() =>
                                                    onMoveItem(
                                                        item.key,
                                                        other.key,
                                                    )
                                                }
                                            >
                                                {other.label}
                                            </DropdownMenuItem>
                                        ))}
                                        {dr.items.length > 1 && (
                                            <DropdownMenuItem
                                                onSelect={() =>
                                                    onMoveItem(item.key)
                                                }
                                            >
                                                <Plus />
                                                New DR
                                            </DropdownMenuItem>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label={`Remove item ${itemPosition + 1} of DR ${position + 1}`}
                                    disabled={dr.items.length === 1}
                                    onClick={() =>
                                        onChange((current) => ({
                                            ...current,
                                            items: current.items.filter(
                                                ({ key }) => key !== item.key,
                                            ),
                                        }))
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        </li>
                    );
                })}
            </ol>
            <InputError message={errors[`${errorPath}.items`]} />

            <Button
                type="button"
                variant="outline"
                className="justify-self-start"
                onClick={() =>
                    onChange((current) => ({
                        ...current,
                        items: [...current.items, newItem()],
                    }))
                }
            >
                <Plus />
                Add item
            </Button>
        </fieldset>
    );
}
