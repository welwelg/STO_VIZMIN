import { Head, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { ArrivalCard } from '@/components/shipments/arrival-card';
import { CountTabs } from '@/components/shipments/count-tabs';
import { LiveUpdates } from '@/components/shipments/live-updates';
import { index } from '@/routes/arrivals';
import type { ArrivalFilters, ArrivalTrip, Paginated } from '@/types';

type Props = {
    trips: Paginated<ArrivalTrip>;
    /** The number of trips in each tab. */
    counts: Record<string, number>;
    filters: ArrivalFilters;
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
    today,
}: Props) {
    const { search, tab } = filters;
    const { permissions } = usePage().props.auth;

    const urlFor = (change: Partial<ArrivalFilters>) => {
        const next = { search, tab, ...change };

        return index.url({
            query: {
                ...(next.tab && { tab: next.tab }),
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
                        description="Trips that need a date from the branch. After you save a date, only an admin can correct it."
                    />
                </div>

                <SearchInput
                    label="Search trips"
                    placeholder="Search CV, STO, DR or item"
                    initialValue={search}
                    url={(options) =>
                        urlFor({ search: options?.query.search ?? '' })
                    }
                    only={reloaded}
                />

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
                        {search
                            ? 'No trips here match your search.'
                            : 'No trips need a date here now.'}
                    </p>
                ) : (
                    <>
                        <ul className="grid gap-3 @3xl:grid-cols-2 @6xl:grid-cols-3">
                            {trips.data.map((trip) => (
                                <li key={trip.id} className="grid min-w-0">
                                    <ArrivalCard
                                        trip={trip}
                                        today={today}
                                        showBranch={permissions.includes(
                                            'branches.view_all',
                                        )}
                                    />
                                </li>
                            ))}
                        </ul>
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
