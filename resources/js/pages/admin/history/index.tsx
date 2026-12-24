import { Head, router, usePage } from '@inertiajs/react';
import { useId, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { index } from '@/routes/admin/history';
import type { HistoryEntry, Paginated } from '@/types';

type Filters = { user: string; type: string; from: string; to: string };
type Option = { value: string; label: string };

type Props = {
    entries: Paginated<HistoryEntry>;
    filters: Filters;
    users: Option[];
    types: Option[];
};

const NO_FILTERS: Filters = { user: '', type: '', from: '', to: '' };

export default function HistoryIndex({
    entries,
    filters,
    users,
    types,
}: Props) {
    const isFiltered = Object.values(filters).some(Boolean);

    return (
        <>
            <Head title="History" />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4 [&>header]:mb-0">
                <Heading
                    title="History"
                    description="Every change, who made it and when. Nobody can edit or delete it."
                />

                <HistoryFilters
                    initialFilters={filters}
                    users={users}
                    types={types}
                />

                {entries.data.length === 0 ? (
                    <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                        {isFiltered
                            ? 'No changes match these filters.'
                            : 'No changes recorded yet.'}
                    </p>
                ) : (
                    <>
                        <ul className="grid gap-3 @4xl:hidden">
                            {entries.data.map((entry) => (
                                <li
                                    key={entry.id}
                                    className="grid min-w-0 gap-3 rounded-lg border p-4"
                                >
                                    <EntryRecord entry={entry} />
                                    <EntryChanges entry={entry} />
                                    <div className="text-sm text-muted-foreground">
                                        <EntryUser entry={entry} />
                                        <p>{entry.date}</p>
                                    </div>
                                </li>
                            ))}
                        </ul>

                        <div className="hidden rounded-lg border @4xl:block">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead className="pl-4">
                                            Date
                                        </TableHead>
                                        <TableHead>Changed by</TableHead>
                                        <TableHead>Record</TableHead>
                                        <TableHead className="w-1/2 pr-4">
                                            Changes
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {entries.data.map((entry) => (
                                        <TableRow
                                            key={entry.id}
                                            className="[&>td]:align-top"
                                        >
                                            <TableCell className="pl-4">
                                                {entry.date}
                                            </TableCell>
                                            <TableCell className="whitespace-normal">
                                                <EntryUser entry={entry} />
                                            </TableCell>
                                            <TableCell className="whitespace-normal">
                                                <EntryRecord entry={entry} />
                                            </TableCell>
                                            <TableCell className="pr-4 whitespace-normal">
                                                <EntryChanges entry={entry} />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        <Pagination
                            page={entries}
                            only={['entries', 'filters']}
                        />
                    </>
                )}
            </div>
        </>
    );
}

HistoryIndex.layout = {
    breadcrumbs: [
        {
            title: 'History',
            href: index(),
        },
    ],
};

function HistoryFilters({
    initialFilters,
    users,
    types,
}: {
    initialFilters: Filters;
    users: Option[];
    types: Option[];
}) {
    const [filters, setFilters] = useState(initialFilters);
    const { errors } = usePage().props;
    const id = useId();

    const apply = (next: Filters) => {
        setFilters(next);

        const query = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value !== ''),
        );

        router.get(
            index.url({ query }),
            {},
            {
                only: ['entries', 'filters', 'errors'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    return (
        <div className="grid gap-2">
            <div className="grid items-end gap-3 @md:grid-cols-2 @4xl:grid-cols-[1fr_1fr_auto_auto_auto]">
                <FilterSelect
                    id={`${id}-user`}
                    label="Changed by"
                    everything="Everyone"
                    options={users}
                    value={filters.user}
                    onChange={(user) => apply({ ...filters, user })}
                />
                <FilterSelect
                    id={`${id}-type`}
                    label="Type of record"
                    everything="All types"
                    options={types}
                    value={filters.type}
                    onChange={(type) => apply({ ...filters, type })}
                />
                <div className="grid min-w-0 gap-2">
                    <Label htmlFor={`${id}-from`}>From</Label>
                    <Input
                        id={`${id}-from`}
                        type="date"
                        value={filters.from}
                        max={filters.to || undefined}
                        onChange={(event) =>
                            apply({ ...filters, from: event.target.value })
                        }
                    />
                </div>
                <div className="grid min-w-0 gap-2">
                    <Label htmlFor={`${id}-to`}>To</Label>
                    <Input
                        id={`${id}-to`}
                        type="date"
                        value={filters.to}
                        min={filters.from || undefined}
                        aria-invalid={!!errors.to}
                        aria-describedby={`${id}-to-error`}
                        onChange={(event) =>
                            apply({ ...filters, to: event.target.value })
                        }
                    />
                </div>
                <Button
                    variant="outline"
                    disabled={!Object.values(filters).some(Boolean)}
                    onClick={() => apply(NO_FILTERS)}
                >
                    Clear filters
                </Button>
            </div>
            <InputError id={`${id}-to-error`} message={errors.to} />
        </div>
    );
}

const EVERYTHING = 'all';

function FilterSelect({
    id,
    label,
    everything,
    options,
    value,
    onChange,
}: {
    id: string;
    label: string;
    everything: string;
    options: Option[];
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <div className="grid min-w-0 gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Select
                value={value || EVERYTHING}
                onValueChange={(next) =>
                    onChange(next === EVERYTHING ? '' : next)
                }
            >
                <SelectTrigger id={id} className="w-full min-w-0">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={EVERYTHING}>{everything}</SelectItem>
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}

function EntryUser({ entry }: { entry: HistoryEntry }) {
    if (!entry.user) {
        return <p className="text-muted-foreground">Not logged in</p>;
    }

    return (
        <div className="min-w-0 wrap-anywhere">
            <p>{entry.user}</p>
            {entry.branch && (
                <p className="text-sm text-muted-foreground">
                    {entry.branch} branch
                </p>
            )}
        </div>
    );
}

const EVENT_LABELS: Record<string, string> = {
    created: 'added',
    updated: 'changed',
    deleted: 'deleted',
};

function EntryRecord({ entry }: { entry: HistoryEntry }) {
    const event = entry.event && (EVENT_LABELS[entry.event] ?? entry.event);

    return (
        <div className="min-w-0 wrap-anywhere">
            <p className="font-medium">
                {entry.type ?? 'Record'} {event}
            </p>
            <p className="text-sm text-muted-foreground">{entry.record}</p>
        </div>
    );
}

function EntryChanges({ entry }: { entry: HistoryEntry }) {
    return (
        <dl className="grid min-w-0 gap-2 text-sm">
            {entry.changes.map((change) => (
                <div key={change.field} className="min-w-0 wrap-anywhere">
                    <dt className="text-muted-foreground">{change.field}</dt>
                    <dd>
                        {entry.event === 'updated' &&
                        change.old !== undefined ? (
                            <>
                                <span className="sr-only">From </span>
                                {change.old ?? 'None'}
                                <span aria-hidden> → </span>
                                <span className="sr-only"> to </span>
                                <span className="font-medium">
                                    {change.new ?? 'None'}
                                </span>
                            </>
                        ) : (
                            (change.new ?? change.old)
                        )}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
