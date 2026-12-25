import { Head, Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { DeleteRecordDialog } from '@/components/master-data/delete-record-dialog';
import { RecordFormDialog } from '@/components/master-data/record-form-dialog';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { index, move } from '@/routes/admin/master-data';
import type {
    MasterDataField,
    MasterDataList,
    MasterRecord,
    Paginated,
} from '@/types';

type ListLink = Pick<MasterDataList, 'key' | 'title'>;

type Props = {
    list: MasterDataList;
    lists: ListLink[];
    fields: MasterDataField[];
    records: Paginated<MasterRecord>;
    filters: { search: string };
};

export default function MasterDataIndex({
    list,
    lists,
    fields,
    records,
    filters,
}: Props) {
    const rowProps = (record: MasterRecord, position: number) => ({
        list,
        fields,
        record,
        isFirst: records.current_page === 1 && position === 0,
        isLast:
            records.current_page === records.last_page &&
            position === records.data.length - 1,
    });

    return (
        <>
            <Head title={list.title} />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4">
                <ListPicker lists={lists} current={list.key} />

                <div className="flex flex-wrap items-start justify-between gap-4 [&>header]:mb-0">
                    <Heading
                        title={list.title}
                        description={list.description}
                    />
                    <RecordFormDialog
                        key={list.key}
                        list={list}
                        fields={fields}
                        trigger={
                            <Button>
                                <Plus />
                                Add {list.singular}
                            </Button>
                        }
                    />
                </div>

                {!list.isOrdered && (
                    <SearchInput
                        key={list.key}
                        label={`Search ${list.title.toLowerCase()}`}
                        placeholder={`Search by ${fields
                            .filter(({ choices }) => !choices)
                            .map(({ label }) => label.toLowerCase())
                            .join(' or ')}`}
                        initialValue={filters.search}
                        url={(options) => index.url(list.key, options)}
                        only={['records', 'filters']}
                    />
                )}

                {records.data.length === 0 ? (
                    <p className="rounded-lg border border-dashed p-8 text-center text-sm wrap-anywhere text-muted-foreground">
                        {filters.search
                            ? `No ${list.title.toLowerCase()} match “${filters.search}”.`
                            : `No ${list.title.toLowerCase()} yet.`}
                    </p>
                ) : (
                    <>
                        <ul className="grid gap-3 @3xl:hidden">
                            {records.data.map((record, position) => (
                                <li
                                    key={record.id}
                                    className="grid min-w-0 gap-3 rounded-lg border p-4"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <p className="min-w-0 font-medium wrap-anywhere">
                                            {record.values[fields[0].name]}
                                        </p>
                                        <RecordStatus record={record} />
                                    </div>
                                    {fields.length > 1 && (
                                        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                                            {fields.slice(1).map((field) => (
                                                <div
                                                    key={field.name}
                                                    className="col-span-2 grid grid-cols-subgrid"
                                                >
                                                    <dt className="text-muted-foreground">
                                                        {field.label}
                                                    </dt>
                                                    <dd className="min-w-0 wrap-anywhere">
                                                        <RecordValue
                                                            field={field}
                                                            record={record}
                                                        />
                                                    </dd>
                                                </div>
                                            ))}
                                        </dl>
                                    )}
                                    <RecordActions
                                        {...rowProps(record, position)}
                                    />
                                </li>
                            ))}
                        </ul>

                        <div className="hidden rounded-lg border @3xl:block">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        {fields.map((field) => (
                                            <TableHead
                                                key={field.name}
                                                className="first:pl-4"
                                            >
                                                {field.label}
                                            </TableHead>
                                        ))}
                                        <TableHead>Status</TableHead>
                                        <TableHead className="pr-4 text-right">
                                            Actions
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {records.data.map((record, position) => (
                                        <TableRow key={record.id}>
                                            {fields.map((field) => (
                                                <TableCell
                                                    key={field.name}
                                                    className="wrap-anywhere whitespace-normal first:pl-4 first:font-medium"
                                                >
                                                    <RecordValue
                                                        field={field}
                                                        record={record}
                                                    />
                                                </TableCell>
                                            ))}
                                            <TableCell>
                                                <RecordStatus record={record} />
                                            </TableCell>
                                            <TableCell className="pr-4">
                                                <RecordActions
                                                    {...rowProps(
                                                        record,
                                                        position,
                                                    )}
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        <Pagination
                            page={records}
                            only={['records', 'filters']}
                        />
                    </>
                )}
            </div>
        </>
    );
}

MasterDataIndex.layout = {
    breadcrumbs: [
        {
            title: 'Master data',
            href: index(),
        },
    ],
};

function ListPicker({
    lists,
    current,
}: {
    lists: ListLink[];
    current: string;
}) {
    return (
        <>
            <div className="@3xl:hidden">
                <Select
                    value={current}
                    onValueChange={(key) => router.visit(index(key))}
                >
                    <SelectTrigger
                        className="w-full"
                        aria-label="Choose a master data list"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {lists.map(({ key, title }) => (
                            <SelectItem key={key} value={key}>
                                {title}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
            <nav
                aria-label="Master data lists"
                className="hidden flex-wrap gap-1 @3xl:flex"
            >
                {lists.map(({ key, title }) => (
                    <Button
                        key={key}
                        variant={key === current ? 'secondary' : 'ghost'}
                        size="sm"
                        asChild
                    >
                        <Link
                            href={index(key)}
                            aria-current={key === current ? 'page' : undefined}
                        >
                            {title}
                        </Link>
                    </Button>
                ))}
            </nav>
        </>
    );
}

function RecordValue({
    field,
    record,
}: {
    field: MasterDataField;
    record: MasterRecord;
}) {
    const value = record.values[field.name];

    if (!value) {
        return <span className="text-muted-foreground">None</span>;
    }

    return field.choices
        ? field.choices.find((choice) => choice.value === value)?.label
        : value;
}

function RecordStatus({ record }: { record: MasterRecord }) {
    return (
        <div className="flex flex-wrap gap-1">
            <Badge variant={record.active ? 'outline' : 'destructive'}>
                {record.active ? 'Active' : 'Inactive'}
            </Badge>
            {record.builtIn && <Badge variant="secondary">Built-in</Badge>}
        </div>
    );
}

function RecordActions({
    list,
    fields,
    record,
    isFirst,
    isLast,
}: {
    list: MasterDataList;
    fields: MasterDataField[];
    record: MasterRecord;
    isFirst: boolean;
    isLast: boolean;
}) {
    const [moving, setMoving] = useState(false);
    const name = record.values[fields[0].name];

    const moveTo = (direction: 'up' | 'down') =>
        router.put(
            move({ list: list.key, record: record.id }),
            { direction },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setMoving(true),
                onFinish: () => setMoving(false),
            },
        );

    return (
        <div className="flex gap-2 @3xl:justify-end">
            {list.isOrdered && (
                <>
                    <Button
                        variant="outline"
                        size="icon"
                        aria-label={`Move ${name} up`}
                        disabled={isFirst || moving}
                        onClick={() => moveTo('up')}
                    >
                        <ArrowUp />
                    </Button>
                    <Button
                        variant="outline"
                        size="icon"
                        aria-label={`Move ${name} down`}
                        disabled={isLast || moving}
                        onClick={() => moveTo('down')}
                    >
                        <ArrowDown />
                    </Button>
                </>
            )}
            <RecordFormDialog
                list={list}
                fields={fields}
                record={record}
                trigger={
                    <Button
                        variant="outline"
                        className="flex-1 @3xl:flex-none"
                        aria-label={`Edit ${name}`}
                    >
                        <Pencil />
                        Edit
                    </Button>
                }
            />
            {!record.builtIn && (
                <DeleteRecordDialog
                    list={list}
                    record={record}
                    name={name}
                    trigger={
                        <Button
                            variant="outline"
                            className="flex-1 text-red-600 hover:text-red-600 @3xl:flex-none dark:text-red-400 dark:hover:text-red-400"
                            aria-label={`Delete ${name}`}
                        >
                            <Trash2 />
                            Delete
                        </Button>
                    }
                />
            )}
        </div>
    );
}
