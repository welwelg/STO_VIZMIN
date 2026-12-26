import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useId } from 'react';
import type { FilterOption } from '@/components/filter-select';
import { FilterSelect } from '@/components/filter-select';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { DrBadge } from '@/components/stos/dr-badge';
import { StoStatuses } from '@/components/stos/sto-statuses';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { create, index, show } from '@/routes/stos';
import type { Choice, Paginated, StoSummary } from '@/types';

type Props = {
    stos: Paginated<StoSummary>;
    filters: Filters;
    months: FilterOption[];
    sourcePlants: Choice[];
    destinations: Choice[];
    canCreate: boolean;
};

type Filters = {
    search: string;
    month: string;
    plant: string;
    destination: string;
    dr: string;
};

const withoutBlanks = (filters: Partial<Filters>) =>
    Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== ''),
    );

export default function StosIndex({
    stos,
    filters,
    months,
    sourcePlants,
    destinations,
    canCreate,
}: Props) {
    const { search, ...choices } = filters;
    const isFiltered = Object.values(filters).some(Boolean);

    return (
        <>
            <Head title="STOs" />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4 [&>header]:mb-0">
                    <Heading
                        title="STOs"
                        description="Stock transfer orders with their DRs and items"
                    />
                    {canCreate && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Add STO
                            </Link>
                        </Button>
                    )}
                </div>

                <SearchInput
                    label="Search STOs"
                    placeholder="Search by STO #, DR # or item code"
                    initialValue={search}
                    url={(options) =>
                        index.url({
                            query: {
                                ...withoutBlanks(choices),
                                ...options?.query,
                            },
                        })
                    }
                    only={['stos', 'filters']}
                />

                <StoFilters
                    filters={filters}
                    months={months}
                    sourcePlants={sourcePlants}
                    destinations={destinations}
                />

                {stos.data.length === 0 ? (
                    <p className="rounded-lg border border-dashed p-8 text-center text-sm wrap-anywhere text-muted-foreground">
                        {isFiltered
                            ? 'No STOs match this search and these filters.'
                            : 'No STOs yet.'}
                    </p>
                ) : (
                    <>
                        <ul className="grid gap-3 @4xl:hidden">
                            {stos.data.map((sto) => (
                                <li
                                    key={sto.id}
                                    className="grid min-w-0 gap-3 rounded-lg border p-4"
                                >
                                    <StoLink sto={sto} />
                                    <dl className="grid grid-cols-[auto_1fr] items-center gap-x-4 gap-y-2 text-sm">
                                        <dt className="text-muted-foreground">
                                            DRs
                                        </dt>
                                        <dd className="min-w-0">
                                            <StoDrs sto={sto} />
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            Status
                                        </dt>
                                        <dd className="min-w-0">
                                            <StoStatuses
                                                statuses={sto.statuses}
                                            />
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            Route
                                        </dt>
                                        <dd className="min-w-0 wrap-anywhere">
                                            {sto.sourcePlant} to{' '}
                                            {sto.destination}
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            Quantity
                                        </dt>
                                        <dd>
                                            <StoQuantity sto={sto} />
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            STO date
                                        </dt>
                                        <dd>
                                            <StoDate sto={sto} />
                                        </dd>
                                    </dl>
                                </li>
                            ))}
                        </ul>

                        <div className="hidden rounded-lg border @4xl:block">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead className="pl-4">
                                            STO #
                                        </TableHead>
                                        <TableHead>DR #</TableHead>
                                        <TableHead>Source plant</TableHead>
                                        <TableHead>Destination</TableHead>
                                        <TableHead>STO date</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="pr-4 text-right">
                                            Quantity
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {stos.data.map((sto) => (
                                        <TableRow key={sto.id}>
                                            <TableCell className="pl-4 whitespace-normal">
                                                <StoLink sto={sto} />
                                            </TableCell>
                                            <TableCell className="whitespace-normal">
                                                <StoDrs sto={sto} />
                                            </TableCell>
                                            <TableCell className="wrap-anywhere whitespace-normal">
                                                {sto.sourcePlant}
                                            </TableCell>
                                            <TableCell className="wrap-anywhere whitespace-normal">
                                                {sto.destination}
                                            </TableCell>
                                            <TableCell>
                                                <StoDate sto={sto} />
                                            </TableCell>
                                            <TableCell className="whitespace-normal">
                                                <StoStatuses
                                                    statuses={sto.statuses}
                                                />
                                            </TableCell>
                                            <TableCell className="pr-4 text-right">
                                                <StoQuantity sto={sto} />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        <Pagination page={stos} only={['stos', 'filters']} />
                    </>
                )}
            </div>
        </>
    );
}

StosIndex.layout = {
    breadcrumbs: [
        {
            title: 'STOs',
            href: index(),
        },
    ],
};

function StoFilters({
    filters,
    months,
    sourcePlants,
    destinations,
}: Pick<Props, 'filters' | 'months' | 'sourcePlants' | 'destinations'>) {
    const id = useId();

    const apply = (change: Partial<Filters>) =>
        router.get(
            index.url({ query: withoutBlanks({ ...filters, ...change }) }),
            {},
            {
                only: ['stos', 'filters'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );

    return (
        <div className="grid items-end gap-3 @sm:grid-cols-2 @4xl:grid-cols-[repeat(4,minmax(0,1fr))_auto]">
            <FilterSelect
                id={`${id}-month`}
                label="STO month"
                everything="All months"
                options={months}
                value={filters.month}
                onChange={(month) => apply({ month })}
            />
            <FilterSelect
                id={`${id}-plant`}
                label="Source plant"
                everything="All plants"
                options={sourcePlants}
                value={filters.plant}
                onChange={(plant) => apply({ plant })}
            />
            <FilterSelect
                id={`${id}-destination`}
                label="Destination"
                everything="All destinations"
                options={destinations}
                value={filters.destination}
                onChange={(destination) => apply({ destination })}
            />
            <FilterSelect
                id={`${id}-dr`}
                label="DR status"
                everything="Any"
                options={[{ value: 'to_follow', label: 'Has a DR to follow' }]}
                value={filters.dr}
                onChange={(dr) => apply({ dr })}
            />
            <Button
                variant="outline"
                disabled={
                    !filters.month &&
                    !filters.plant &&
                    !filters.destination &&
                    !filters.dr
                }
                onClick={() =>
                    apply({ month: '', plant: '', destination: '', dr: '' })
                }
            >
                Clear filters
            </Button>
        </div>
    );
}

function StoLink({ sto }: { sto: StoSummary }) {
    return (
        <Link
            href={show(sto.id)}
            className="font-medium wrap-anywhere underline underline-offset-4"
        >
            {sto.number}
        </Link>
    );
}

function StoDrs({ sto }: { sto: StoSummary }) {
    return (
        <div className="flex flex-wrap gap-1">
            {sto.drs.map((number, position) => (
                <DrBadge
                    key={number ?? `to-follow-${position}`}
                    number={number}
                />
            ))}
        </div>
    );
}

function StoDate({ sto }: { sto: StoSummary }) {
    return sto.date ?? <span className="text-muted-foreground">None</span>;
}

function StoQuantity({ sto }: { sto: StoSummary }) {
    return (
        <>
            <span className="tabular-nums">
                {sto.quantity.toLocaleString('en-US')}
            </span>{' '}
            <span className="text-muted-foreground">
                in {sto.itemsCount} {sto.itemsCount === 1 ? 'line' : 'lines'}
            </span>
        </>
    );
}
