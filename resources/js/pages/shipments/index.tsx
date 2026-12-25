import { Head, Link, router } from '@inertiajs/react';
import { ChevronRight, FileUp, Plus } from 'lucide-react';
import type { FilterOption } from '@/components/filter-select';
import { FilterSelect } from '@/components/filter-select';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { CountTabs } from '@/components/shipments/count-tabs';
import { LiveUpdates } from '@/components/shipments/live-updates';
import { ViewSwitch } from '@/components/shipments/view-switch';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index as replens } from '@/routes/replens';
import { create, index, show } from '@/routes/shipments';
import type { Paginated, ShipmentFilters, ShipmentSummary } from '@/types';

type Props = {
    shipments: Paginated<ShipmentSummary>;
    /** The number of containers in each tab. */
    counts: Record<string, number>;
    filters: ShipmentFilters;
    months: FilterOption[];
    canCreate: boolean;
    /** Whether this user may upload the Planner's file. */
    canUpload: boolean;
};

const tabs = [
    { value: '', label: 'All' },
    { value: 'action', label: 'Needs action' },
    { value: 'way', label: 'On the way' },
    { value: 'port', label: 'At port' },
    { value: 'delivered', label: 'Delivered' },
];

const reloaded = ['shipments', 'counts', 'filters'];

export default function ShipmentsIndex({
    shipments,
    counts,
    filters,
    months,
    canCreate,
    canUpload,
}: Props) {
    const { search, month, tab } = filters;

    const urlFor = (change: Partial<ShipmentFilters>) => {
        const next = { search, month, tab, ...change };

        return index.url({
            query: {
                month: next.month,
                ...(next.tab && { tab: next.tab }),
                ...(next.search && { search: next.search }),
            },
        });
    };

    return (
        <>
            <Head title="STO monitoring" />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4">
                <LiveUpdates only={reloaded} />

                <div className="flex flex-wrap items-start justify-between gap-4 [&>header]:mb-0">
                    <Heading
                        title="STO monitoring"
                        description="Containers with the STOs inside, from booking to delivery"
                    />
                    <div className="flex flex-wrap gap-3">
                        <ViewSwitch
                            current="list"
                            search={search}
                            month={month}
                        />
                        {canUpload && (
                            <Button variant="outline" asChild>
                                <Link href={replens()}>
                                    <FileUp />
                                    Upload replen
                                </Link>
                            </Button>
                        )}
                        {canCreate && (
                            <Button asChild>
                                <Link href={create()}>
                                    <Plus />
                                    Add container
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <div className="flex flex-wrap items-end gap-3">
                    <SearchInput
                        label="Search containers"
                        placeholder="Search STO, DR, CV or item"
                        initialValue={search}
                        url={(options) =>
                            urlFor({ search: options?.query.search ?? '' })
                        }
                        only={reloaded}
                    />
                    <div className="w-full @md:w-56">
                        <FilterSelect
                            id="month"
                            label="Month"
                            options={months}
                            value={month}
                            onChange={(next) =>
                                router.get(
                                    urlFor({ month: next }),
                                    {},
                                    {
                                        preserveState: true,
                                        preserveScroll: true,
                                    },
                                )
                            }
                        />
                    </div>
                </div>

                <CountTabs
                    label="Containers to show"
                    tabs={tabs}
                    counts={counts}
                    current={tab}
                    url={(next) => urlFor({ tab: next })}
                    only={reloaded}
                />

                {shipments.data.length === 0 ? (
                    <div className="grid justify-items-center gap-3 rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                        <p>
                            {search
                                ? 'No containers here match your search.'
                                : 'No containers here yet.'}
                        </p>
                        {search && month !== 'all' && (
                            <Button variant="outline" asChild>
                                <Link href={urlFor({ month: 'all', tab: '' })}>
                                    Search all months
                                </Link>
                            </Button>
                        )}
                    </div>
                ) : (
                    <>
                        <div>
                            <div
                                aria-hidden="true"
                                className="hidden grid-cols-[13rem_minmax(0,1fr)_13rem_1rem] gap-5 px-5 pb-2 text-sm text-muted-foreground @3xl:grid"
                            >
                                <span>CV No.</span>
                                <span>STOs inside</span>
                                <span>Status</span>
                            </div>
                            <ul className="grid gap-2">
                                {shipments.data.map((shipment) => (
                                    <li key={shipment.id}>
                                        <ShipmentRow shipment={shipment} />
                                    </li>
                                ))}
                            </ul>
                        </div>
                        <Pagination page={shipments} only={reloaded} />
                    </>
                )}
            </div>
        </>
    );
}

ShipmentsIndex.layout = {
    breadcrumbs: [
        {
            title: 'STO monitoring',
            href: index(),
        },
    ],
};

function ShipmentRow({ shipment }: { shipment: ShipmentSummary }) {
    return (
        <Link
            href={show(shipment.id)}
            className="grid min-h-16 grid-cols-[minmax(0,1fr)_1rem] items-center gap-x-5 gap-y-2 rounded-xl border bg-card px-5 py-3 hover:border-vessel hover:bg-vessel-soft/30 @3xl:grid-cols-[13rem_minmax(0,1fr)_13rem_1rem]"
        >
            <span className="grid min-w-0">
                <span className="text-lg font-semibold wrap-anywhere">
                    {shipment.cvRef ?? 'No CV yet'}
                </span>
                {shipment.carriedFrom && (
                    <span className="text-xs text-muted-foreground">
                        Carried over from {shipment.carriedFrom}
                    </span>
                )}
            </span>
            <span className="col-start-1 flex min-w-0 flex-wrap gap-1.5 @3xl:col-start-auto">
                {shipment.stos.map((number) => (
                    <span
                        key={number}
                        className="rounded-md bg-vessel-soft px-2.5 py-0.5 text-sm wrap-anywhere"
                    >
                        <span className="sr-only">STO </span>
                        {number}
                    </span>
                ))}
            </span>
            <span className="col-start-1 grid justify-items-start gap-1 @3xl:col-start-auto">
                <Badge variant="outline">{shipment.status}</Badge>
                {shipment.action && (
                    <span className="text-xs font-medium text-red-700 dark:text-red-400">
                        {shipment.action}
                    </span>
                )}
            </span>
            <ChevronRight
                aria-hidden="true"
                className="col-start-2 row-span-3 row-start-1 size-4 text-muted-foreground @3xl:col-start-auto @3xl:row-span-1"
            />
        </Link>
    );
}
