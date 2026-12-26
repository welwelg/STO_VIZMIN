import { Form, Head } from '@inertiajs/react';
import { ChevronDown, CircleAlert, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import ReplenController from '@/actions/App/Http/Controllers/ReplenController';
import { ChoiceSelect } from '@/components/choice-select';
import type { FilterOption } from '@/components/filter-select';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { DrBadge } from '@/components/stos/dr-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { index } from '@/routes/replens';
import { index as shipments } from '@/routes/shipments';

/** Something about the file, with the Excel rows it is about. */
type Note = { message: string; lines: string[] };

type Group = {
    /** The Excel row where it starts. */
    line: string;
    quantity: number;
    stos: {
        number: string;
        route: string | null;
        date: string | null;
        plannedDispatch: string | null;
        drs: (string | null)[];
        items: {
            line: string;
            code: string;
            description: string;
            quantity: number | null;
            weeksCover: string | null;
            isNew: boolean;
        }[];
    }[];
};

type Container = Group & {
    shippingLine: string | null;
    requestedLine: string | null;
    schedule: string | null;
    remarks: string | null;
    /** The remarks of a loading plan. Only the dispatch plan shows them. */
    dispatchRemarks: string | null;
    /** Only a loading plan has these. */
    bookingDate: string | null;
    trucker: string | null;
    plate: string | null;
    mode: string | null;
    status: string | null;
    callTime: string | null;
};

type Props = {
    replen: {
        id: number;
        fileName: string;
        sheets: string[];
        /** The day of the upload. */
        bookingDate: string;
    };
    errorNotes: Note[];
    warningNotes: Note[];
    counts: {
        stos: number;
        drs: number;
        containers: number;
        newProducts: number;
        existingStos: number;
    };
    containers: Container[];
    waiting: Group | null;
    month: string;
    months: FilterOption[];
};

const formatNumber = (value: number) => value.toLocaleString('en-US');

export default function ReplenShow({
    replen,
    errorNotes,
    warningNotes,
    counts,
    containers,
    waiting,
    month: suggestedMonth,
    months,
}: Props) {
    const [month, setMonth] = useState(suggestedMonth);
    const canImport = errorNotes.length === 0 && counts.stos > 0;

    return (
        <>
            <Head title="Check the file" />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4">
                <div className="wrap-anywhere [&>header]:mb-0">
                    <Heading
                        title="Check the file"
                        description={`${replen.fileName}${replen.sheets.length > 0 ? `, sheet ${replen.sheets.join(' and ')}` : ''}. Nothing is saved yet.`}
                    />
                </div>

                <Notes
                    title="Fix these first. Reload this page after a change in Master data, or upload the file again after a change in Excel."
                    notes={errorNotes}
                    isError
                />
                <Notes title="Please check" notes={warningNotes} />

                <dl className="grid grid-cols-2 gap-3 @2xl:grid-cols-4">
                    {[
                        { label: 'New STOs', value: counts.stos },
                        { label: 'DRs', value: counts.drs },
                        { label: 'Containers', value: counts.containers },
                        { label: 'New products', value: counts.newProducts },
                    ].map(({ label, value }) => (
                        <div
                            key={label}
                            className="rounded-xl border bg-card p-4"
                        >
                            <dt className="text-sm text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="text-2xl font-semibold tabular-nums">
                                {formatNumber(value)}
                            </dd>
                        </div>
                    ))}
                </dl>

                {counts.existingStos > 0 && (
                    <p className="text-sm">
                        {counts.existingStos}{' '}
                        {counts.existingStos === 1 ? 'STO is' : 'STOs are'}{' '}
                        already in the system and will not be added again or
                        changed.
                    </p>
                )}

                <section className="grid gap-3">
                    <h3 className="font-semibold">
                        STOs that go together in one container
                    </h3>
                    {containers.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            No containers to add.
                        </p>
                    )}
                    {containers.map((container, position) => (
                        <GroupDetails
                            key={container.line}
                            title={`Container ${position + 1}, no CV yet`}
                            group={container}
                            remarks={container.remarks}
                            dispatchRemarks={container.dispatchRemarks}
                            details={[
                                container.bookingDate
                                    ? `Booking date: ${container.bookingDate}. Transmittal date: ${replen.bookingDate}`
                                    : `Booking and transmittal date: ${replen.bookingDate}`,
                                container.shippingLine &&
                                    `Shipping line: ${container.shippingLine}`,
                                container.requestedLine &&
                                    `Shipping line in the file: ${container.requestedLine} (kept as a note)`,
                                container.trucker &&
                                    `Trucker: ${container.trucker}`,
                                container.plate &&
                                    `Plate #: ${container.plate}`,
                                container.schedule &&
                                    `Dispatch schedule: ${container.schedule}`,
                                container.callTime &&
                                    `Call time: ${container.callTime}`,
                                container.mode &&
                                    `Shipment mode: ${container.mode}`,
                                container.status &&
                                    `Status at warehouse: ${container.status}`,
                            ]
                                .filter(Boolean)
                                .join('. ')}
                        />
                    ))}
                    {waiting && (
                        <GroupDetails
                            title="Added without a container"
                            group={waiting}
                            details={`Transmittal date: ${replen.bookingDate}`}
                        />
                    )}
                </section>

                <div className="sticky bottom-0 -mx-4 mt-auto -mb-4 flex flex-wrap items-end justify-between gap-3 border-t bg-background p-4">
                    <Form {...ReplenController.destroy.form(replen.id)}>
                        {({ processing }) => (
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={processing}
                            >
                                Remove this upload
                            </Button>
                        )}
                    </Form>
                    {canImport && (
                        <Form
                            {...ReplenController.import.form(replen.id)}
                            transform={() => ({ month })}
                            className="flex min-w-0 flex-wrap items-end gap-3"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <InputError
                                        role="alert"
                                        className="basis-full"
                                        message={errors.file ?? errors.month}
                                    />
                                    <div className="grid w-52 gap-2">
                                        <Label htmlFor="month">
                                            Month in the report
                                        </Label>
                                        <ChoiceSelect
                                            id="month"
                                            choices={months.map((option) => ({
                                                ...option,
                                                active: true,
                                            }))}
                                            savedValue=""
                                            invalid={!!errors.month}
                                            value={month}
                                            onValueChange={setMonth}
                                        />
                                    </div>
                                    <Button type="submit" disabled={processing}>
                                        {processing && <Spinner />}
                                        Import {formatNumber(counts.stos)}{' '}
                                        {counts.stos === 1 ? 'STO' : 'STOs'}
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </div>
            </div>
        </>
    );
}

ReplenShow.layout = {
    breadcrumbs: [
        { title: 'STO monitoring', href: shipments() },
        { title: 'Upload replen', href: index() },
    ],
};

function Notes({
    title,
    notes,
    isError = false,
}: {
    title: string;
    notes: Note[];
    isError?: boolean;
}) {
    if (notes.length === 0) {
        return null;
    }

    const Icon = isError ? CircleAlert : TriangleAlert;

    return (
        <section
            role={isError ? 'alert' : undefined}
            className={cn(
                'rounded-xl border p-4 text-sm',
                isError ? 'border-red-600 dark:border-red-400' : 'bg-editable',
            )}
        >
            <h3 className="flex items-start gap-2 font-semibold">
                <Icon aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
                {title}
            </h3>
            <ul className="mt-2 list-disc space-y-1 pl-6">
                {notes.map(({ message, lines }) => (
                    <li key={message} className="wrap-anywhere">
                        {message}
                        {lines.length > 0 && (
                            <span className="text-muted-foreground">
                                {' '}
                                Excel {lines.length === 1 ? 'row' : 'rows'}{' '}
                                {lines.slice(0, 15).join(', ')}
                                {lines.length > 15 &&
                                    ` and ${lines.length - 15} more`}
                            </span>
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}

function GroupDetails({
    title,
    group,
    details,
    remarks = null,
    dispatchRemarks = null,
}: {
    title: string;
    group: Group;
    details: string;
    remarks?: string | null;
    dispatchRemarks?: string | null;
}) {
    const itemsCount = group.stos.reduce(
        (sum, sto) => sum + sto.items.length,
        0,
    );

    return (
        <details className="group rounded-xl border bg-card">
            <summary className="flex cursor-pointer list-none items-center gap-4 p-4 [&::-webkit-details-marker]:hidden">
                <span className="grid min-w-0 flex-1 gap-1.5">
                    <span className="font-semibold">{title}</span>
                    <span className="flex flex-wrap gap-1.5">
                        {group.stos.map((sto) => (
                            <Badge key={sto.number} variant="secondary">
                                {sto.number || 'No STO #'}
                            </Badge>
                        ))}
                    </span>
                    {details && (
                        <span className="text-sm text-muted-foreground">
                            {details}
                        </span>
                    )}
                    {remarks && (
                        <span className="text-sm wrap-anywhere whitespace-pre-line">
                            Remarks: {remarks}
                        </span>
                    )}
                    {dispatchRemarks && (
                        <span className="text-sm wrap-anywhere whitespace-pre-line">
                            Dispatch remarks: {dispatchRemarks}
                        </span>
                    )}
                </span>
                <span className="text-right text-sm">
                    <span className="block font-semibold tabular-nums">
                        {formatNumber(group.quantity)}
                    </span>
                    <span className="text-muted-foreground">
                        {itemsCount} {itemsCount === 1 ? 'item' : 'items'}
                    </span>
                </span>
                <ChevronDown
                    aria-hidden="true"
                    className="size-4 shrink-0 text-muted-foreground group-open:rotate-180"
                />
            </summary>
            <div className="grid gap-4 border-t p-4 text-sm">
                {group.stos.map((sto) => (
                    <div key={sto.number} className="min-w-0">
                        <p className="flex flex-wrap items-center gap-2 font-medium wrap-anywhere">
                            STO {sto.number}
                            {sto.drs.map((dr) => (
                                <DrBadge key={dr ?? 'to-follow'} number={dr} />
                            ))}
                        </p>
                        {sto.route && (
                            <p className="text-muted-foreground">{sto.route}</p>
                        )}
                        <p className="text-muted-foreground">
                            STO date: {sto.date ?? 'blank in the file'}
                        </p>
                        <p className="text-muted-foreground">
                            Plan to dispatch transmittal:{' '}
                            {sto.plannedDispatch ?? 'blank in the file'}
                        </p>
                        <ul className="mt-2 divide-y border-y">
                            {sto.items.map((item) => (
                                <li
                                    key={item.line}
                                    className="flex items-start justify-between gap-4 py-2"
                                >
                                    <span className="min-w-0 wrap-anywhere">
                                        {item.description}
                                        <span className="block text-muted-foreground">
                                            {item.code}
                                            {item.weeksCover &&
                                                `, weeks cover ${item.weeksCover}`}
                                            {item.isNew && ', new product'}
                                        </span>
                                    </span>
                                    <span className="tabular-nums">
                                        {item.quantity === null
                                            ? 'Not valid'
                                            : formatNumber(item.quantity)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </div>
        </details>
    );
}
