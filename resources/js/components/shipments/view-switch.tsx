import { Link, usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { index, table } from '@/routes/shipments';

/** Switches between the list and the full table, and keeps the search, month, plant and destination. */
export function ViewSwitch({
    current,
    search,
    month,
    plant,
    destination,
}: {
    current: 'list' | 'table';
    search: string;
    month: string;
    plant: string;
    destination: string;
}) {
    const { permissions } = usePage().props.auth;
    const query = {
        month,
        ...(search && { search }),
        ...(plant && { plant }),
        ...(destination && { destination }),
    };

    const views = [
        {
            key: 'list',
            label: 'Containers',
            href: index({ query }),
            permission: 'shipments.view',
        },
        {
            key: 'table',
            label: 'Full table',
            href: table({ query }),
            permission: 'reports.view',
        },
    ].filter(({ permission }) => permissions.includes(permission));

    if (views.length < 2) {
        return null;
    }

    return (
        <nav aria-label="View" className="flex w-fit rounded-lg border p-1">
            {views.map((view) => (
                <Link
                    key={view.key}
                    href={view.href}
                    aria-current={view.key === current ? 'page' : undefined}
                    className={cn(
                        'rounded-md px-3 py-1.5 text-sm font-medium',
                        view.key === current
                            ? 'bg-vessel text-report-foreground'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {view.label}
                </Link>
            ))}
        </nav>
    );
}
