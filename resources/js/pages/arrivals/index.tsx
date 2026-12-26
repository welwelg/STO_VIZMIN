import { Head, router, usePage } from '@inertiajs/react';
import { FilterSelect } from '@/components/filter-select';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { ArrivalRow, arrivalColumns } from '@/components/shipments/arrival-row';
import { CountTabs } from '@/components/shipments/count-tabs';
import { LiveUpdates } from '@/components/shipments/live-updates';
import { cn } from '@/lib/utils';
import { index } from '@/routes/arrivals';
import type { ArrivalFilters, ArrivalTrip, Choice, Paginated } from '@/types';

type Props = {
    trips: Paginated<ArrivalTrip>;
    /** The number of trips in each tab. */
    counts: Record<string, number>;
    filters: ArrivalFilters;
    /** Those of the user's own branch, or all. */
    destinations: Choice[];
    today: string;
};

const tabs = [
    { value: '', label: 'All' },
    { value: 'ata_port', label: 'Needs ATA port' },
    { value: 'discharged_date', label: 'Needs discharged' },
    { value: 'delivered_date', label: 'Needs delivered' },
];

const reloaded = ['trips', 'counts', 'filters', 'today'];

export default function ArrivalsIndex({
    trips,
    counts,
    filters,
    destinations,
    today,
}: Props) {
    const { search, tab, destination } = filters;
    const { permissions } = usePage().props.auth;

    const urlFor = (change: Partial<ArrivalFilters>) => {
        const next = { search, tab, destination, ...change };

        return index.url({
            query: {
                ...(next.tab && { tab: next.tab }),
                ...(next.destination && { destination: next.destination }),
                ...(next.search && { search: next.search }),
            },
        });
    };

    return (
        <>
            <Head title="Branch arrivals" />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4">
                <LiveUpdates only={reloaded} />

                <div className="[&>header]:mb-0">
                    <Heading
                        title="Branch arrivals"
                        description="Trips that need a date from the branch. To correct a saved date, open the container."
                    />
                </div>

                <div className="flex flex-wrap items-end gap-3">
                    <SearchInput
                        label="Search trips"
                        placeholder="Search CV, STO, DR or item"
                        initialValue={search}
                        url={(options) =>
                            urlFor({ search: options?.query.search ?? '' })
                        }
                        only={reloaded}
                    />
                    {destinations.length > 1 && (
                        <div className="w-full @md:w-56">
                            <FilterSelect
                                id="destination"
                                label="Destination"
                                everything="All destinations"
                                options={destinations}
                                value={destination}
                                onChange={(next) =>
                                    router.get(
                                        urlFor({ destination: next }),
                                        {},
                                        {
                                            only: reloaded,
                                            preserveState: true,
                                            preserveScroll: true,
                                        },
                                    )
                                }
                            />
                        </div>
                    )}
                </div>

                <CountTabs
                    label="Trips to show"
                    tabs={tabs}
                    counts={counts}
                    current={tab}
                    url={(next) => urlFor({ tab: next })}
                    only={reloaded}
                />

                {trips.data.length === 0 ? (
                    <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                        {search || destination
                            ? 'No trips here match your search and filter.'
                            : 'No trips need a date here now.'}
                    </p>
                ) : (
                    <>
                        <div>
                            <div
                                aria-hidden="true"
                                className={cn(
                                    'hidden gap-5 px-5 pb-2 text-sm text-muted-foreground @min-[64rem]:grid',
                                    arrivalColumns,
                                )}
                            >
                                <span>CV No. and vessel</span>
                                <span>Destination and STOs</span>
                                <span>Journey</span>
                                <span>Date to enter</span>
                            </div>
                            <ul className="grid gap-2">
                                {trips.data.map((trip) => (
                                    <li key={trip.id} className="grid min-w-0">
                                        <ArrivalRow
                                            trip={trip}
                                            today={today}
                                            showBranch={permissions.includes(
                                                'branches.view_all',
                                            )}
                                        />
                                    </li>
                                ))}
                            </ul>
                        </div>
                        <Pagination page={trips} only={reloaded} />
                    </>
                )}
            </div>
        </>
    );
}

ArrivalsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Branch arrivals',
            href: index(),
        },
    ],
};
