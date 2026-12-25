import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import SapRowController from '@/actions/App/Http/Controllers/SapRowController';
import { ChoiceSelect } from '@/components/choice-select';
import type { FilterOption } from '@/components/filter-select';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index, show } from '@/routes/sap';

type Trip = {
    id: number;
    month: string | null;
    cvRef: string | null;
    sdRef: string | null;
    /** It has another CV Ref. or SD Ref. now. */
    replacesCv: boolean;
    replacesSd: boolean;
    otherStos: string[];
};

type Item = {
    id: number;
    dr: string | null;
    code: string;
    description: string;
    quantity: number;
    suggested: number | null;
    loads: { trip: number; quantity: number }[];
};

type Props = {
    upload: { id: number; fileName: string };
    row: {
        id: number;
        /** The Excel rows with the same numbers. */
        lines: number[];
        sto: string;
        dr: string | null;
        cvRef: string;
        sdRef: string | null;
        label: string;
        reason: string | null;
        /** Tells the server which version of everything the user looked at. */
        token: string;
    };
    /** Only when the user must choose which DR gets the number. */
    drs:
        | {
              id: number;
              items: { code: string; quantity: number }[];
              trips: number[];
          }[]
        | null;
    canKeep: boolean;
    savedTrip: number | null;
    trips: Trip[];
    items: Item[];
    month: string;
    months: FilterOption[];
};

const KEEP = 'keep';
const NEW_TRIP = 'new';

const formatNumber = (value: number) => value.toLocaleString('en-US');

export default function SapDecide(props: Props) {
    const { upload, row, drs, trips, items, months } = props;
    const form = useForm({
        dr_id: '',
        choice: '',
        month: props.month,
        quantities: Object.fromEntries(
            items.map(({ id, suggested }) => [id, String(suggested ?? '')]),
        ) as Record<string, string>,
    });
    const errors: Record<string, string | undefined> = form.errors;
    const { choice } = form.data;
    const saved = trips.find(({ id }) => id === props.savedTrip);
    const isLoading = choice !== '' && choice !== KEEP;

    const choose = (value: string) => {
        form.setData('choice', value);
        form.clearErrors();
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform(
            ({ dr_id, ...data }) =>
                ({
                    token: row.token,
                    ...(drs ? { dr_id } : data),
                }) as never,
        );
        form.submit(
            SapRowController.update({ sapImport: upload.id, row: row.id }),
            { preserveScroll: 'errors' },
        );
    };

    return (
        <>
            <Head title="Choose for a SAP row" />

            <form
                onSubmit={submit}
                className="@container flex min-w-0 flex-1 flex-col gap-6 p-4"
            >
                <div className="wrap-anywhere [&>header]:mb-0">
                    <Heading
                        title={`STO ${row.sto}${row.dr ? `, DR ${row.dr}` : ''}`}
                        description={`${upload.fileName}, Excel ${row.lines.length === 1 ? 'row' : 'rows'} ${row.lines.join(', ')}`}
                    />
                </div>

                {errors.token && (
                    <Alert variant="destructive" role="alert">
                        <AlertDescription>{errors.token}</AlertDescription>
                    </Alert>
                )}

                <section className="grid gap-2 rounded-xl border bg-card p-4 text-sm wrap-anywhere">
                    <h3 className="font-semibold">{row.label}</h3>
                    {row.reason && <p>{row.reason}</p>}
                    <dl className="flex flex-wrap gap-x-6 gap-y-1">
                        <Detail label="CV Ref. in SAP" value={row.cvRef} />
                        <Detail
                            label="SD Ref. in SAP"
                            value={row.sdRef ?? 'Blank'}
                        />
                    </dl>
                </section>

                {drs ? (
                    <Choices
                        name="dr_id"
                        legend={`Which DR to follow gets number ${row.dr}?`}
                        error={errors.dr_id}
                    >
                        {drs.map((dr) => (
                            <Choice
                                key={dr.id}
                                name="dr_id"
                                value={String(dr.id)}
                                chosen={form.data.dr_id}
                                onChoose={(id) => form.setData('dr_id', id)}
                                title={
                                    dr.items
                                        .map(
                                            ({ code, quantity }) =>
                                                `${code}, qty ${formatNumber(quantity)}`,
                                        )
                                        .join('; ') || 'No items'
                                }
                            >
                                {dr.trips.length === 0
                                    ? 'Not loaded yet'
                                    : `In container ${dr.trips.join(', ')}`}
                            </Choice>
                        ))}
                    </Choices>
                ) : (
                    <Choices
                        name="choice"
                        legend={`Which container is ${row.cvRef}?`}
                        error={errors.choice}
                    >
                        {props.canKeep && saved && (
                            <Choice
                                name="choice"
                                value={KEEP}
                                chosen={choice}
                                onChoose={choose}
                                title="Keep what is saved"
                            >
                                Container {saved.id} stays with CV Ref.{' '}
                                {saved.cvRef ?? 'blank'} and SD Ref.{' '}
                                {saved.sdRef ?? 'blank'}. The different value of
                                SAP is not used.
                            </Choice>
                        )}
                        {trips.map((trip) => (
                            <Choice
                                key={trip.id}
                                name="choice"
                                value={String(trip.id)}
                                chosen={choice}
                                onChoose={choose}
                                title={`${props.canKeep && trip.id === props.savedTrip ? 'Use SAP on container' : 'Container'} ${trip.id}, ${trip.month}`}
                            >
                                CV Ref. {trip.cvRef ?? 'blank'}, SD Ref.{' '}
                                {trip.sdRef ?? 'blank'}
                                {trip.otherStos.length > 0 &&
                                    `. Also inside: STO ${trip.otherStos.join(', ')}`}
                                {(trip.replacesCv || trip.replacesSd) && (
                                    <strong className="block font-medium text-foreground">
                                        {[
                                            trip.replacesCv &&
                                                `CV Ref. ${trip.cvRef} is replaced by ${row.cvRef}.`,
                                            trip.replacesSd &&
                                                `SD Ref. ${trip.sdRef} is replaced by ${row.sdRef}.`,
                                        ]
                                            .filter(Boolean)
                                            .join(' ')}
                                    </strong>
                                )}
                            </Choice>
                        ))}
                        <Choice
                            name="choice"
                            value={NEW_TRIP}
                            chosen={choice}
                            onChoose={choose}
                            title="A new container"
                        >
                            Adds a trip with this CV Ref.
                        </Choice>
                    </Choices>
                )}

                {!drs && choice === NEW_TRIP && (
                    <div className="grid max-w-xs gap-2">
                        <Label htmlFor="month">Month in the report</Label>
                        <ChoiceSelect
                            id="month"
                            choices={months.map((month) => ({
                                ...month,
                                active: true,
                            }))}
                            savedValue=""
                            invalid={!!errors.month}
                            value={form.data.month}
                            onValueChange={(month) =>
                                form.setData('month', month)
                            }
                        />
                        <InputError
                            id="month-error"
                            role="alert"
                            message={errors.month}
                        />
                    </div>
                )}

                {!drs && isLoading && (
                    <Quantities
                        items={items}
                        target={choice}
                        quantities={form.data.quantities}
                        errors={errors}
                        onChange={(id, quantity) => {
                            form.setData('quantities', {
                                ...form.data.quantities,
                                [id]: quantity,
                            });
                            form.clearErrors();
                        }}
                    />
                )}

                <div className="flex flex-wrap gap-2">
                    <Button
                        type="submit"
                        disabled={
                            form.processing ||
                            (drs ? form.data.dr_id === '' : choice === '')
                        }
                    >
                        {form.processing && <Spinner />}
                        Save
                    </Button>
                    <Button variant="outline" asChild>
                        <Link
                            href={show(upload.id, {
                                query: { show: 'decide' },
                            })}
                        >
                            Cancel
                        </Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

SapDecide.layout = {
    breadcrumbs: [{ title: 'SAP upload', href: index() }],
};

function Detail({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex flex-wrap gap-x-2">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium">{value}</dd>
        </div>
    );
}

function Choices({
    name,
    legend,
    error,
    children,
}: {
    name: string;
    legend: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <fieldset
            className="grid min-w-0 gap-3"
            aria-describedby={`${name}-error`}
        >
            <legend className="mb-3 font-semibold wrap-anywhere">
                {legend}
            </legend>
            {children}
            <InputError id={`${name}-error`} role="alert" message={error} />
        </fieldset>
    );
}

function Choice({
    name,
    value,
    chosen,
    onChoose,
    title,
    children,
}: {
    name: string;
    value: string;
    chosen: string;
    onChoose: (value: string) => void;
    title: string;
    children: ReactNode;
}) {
    return (
        <label className="flex cursor-pointer items-start gap-3 rounded-xl border bg-card p-4 text-sm has-checked:border-primary has-checked:ring-1 has-checked:ring-primary">
            <input
                type="radio"
                name={name}
                value={value}
                checked={chosen === value}
                onChange={() => onChoose(value)}
                className="mt-0.5 size-4 shrink-0 accent-primary"
            />
            <span className="grid min-w-0 gap-1 wrap-anywhere">
                <span className="font-medium">{title}</span>
                <span className="text-muted-foreground">{children}</span>
            </span>
        </label>
    );
}

function Quantities({
    items,
    target,
    quantities,
    errors,
    onChange,
}: {
    items: Item[];
    /** The chosen trip ID, or a new trip. */
    target: string;
    quantities: Record<string, string>;
    errors: Record<string, string | undefined>;
    onChange: (id: number, quantity: string) => void;
}) {
    return (
        <section className="grid min-w-0 gap-3">
            <div className="grid gap-1 text-sm">
                <h3 className="text-base font-semibold">
                    How much is inside this container?
                </h3>
                <p className="text-muted-foreground">
                    What is not loaded yet is used first. The rest comes from
                    the container it is in now, and a container with nothing
                    left is deleted. If not enough is left, lower the quantity
                    in the other container first.
                </p>
            </div>
            <InputError role="alert" message={errors.quantities} />
            <ul className="divide-y rounded-xl border bg-card text-sm">
                {items.map((item) => {
                    const error = errors[`quantities.${item.id}`];
                    const loaded = item.loads.reduce(
                        (sum, { quantity }) => sum + quantity,
                        0,
                    );

                    return (
                        <li
                            key={item.id}
                            className="flex flex-wrap items-start justify-between gap-3 p-4"
                        >
                            <div className="min-w-0 flex-1 basis-48 wrap-anywhere">
                                <p>{item.description}</p>
                                <p className="text-muted-foreground">
                                    {item.code}, DR {item.dr ?? 'to follow'}
                                </p>
                                <p className="text-muted-foreground tabular-nums">
                                    {[
                                        `Qty ${formatNumber(item.quantity)}`,
                                        ...item.loads.map(
                                            ({ trip, quantity }) =>
                                                `${formatNumber(quantity)} in ${String(trip) === target ? 'this container' : `container ${trip}`}`,
                                        ),
                                        `${formatNumber(item.quantity - loaded)} not loaded`,
                                    ].join(', ')}
                                </p>
                            </div>
                            <div className="grid w-32 gap-1">
                                <Input
                                    type="number"
                                    min={0}
                                    max={item.quantity}
                                    aria-label={`Quantity of ${item.code}, DR ${item.dr ?? 'to follow'}`}
                                    aria-invalid={!!error}
                                    aria-describedby={`quantity-${item.id}-error`}
                                    placeholder="Quantity"
                                    value={quantities[item.id] ?? ''}
                                    onChange={({ target: input }) =>
                                        onChange(item.id, input.value)
                                    }
                                />
                                <InputError
                                    id={`quantity-${item.id}-error`}
                                    role="alert"
                                    message={error}
                                />
                            </div>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
