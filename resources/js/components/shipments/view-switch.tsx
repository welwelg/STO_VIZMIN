import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { index, table } from '@/routes/shipments';

/** Switches between the list and the full table, and keeps search and month. */
export function ViewSwitch({
    current,
    search,
    month,
}: {
    current: 'list' | 'table';
    search: string;
    month: string;
}) {
    const query = { month, ...(search && { search }) };

    return (
        <nav aria-label="View" className="flex w-fit rounded-lg border p-1">
            {[
                { key: 'list', label: 'Containers', href: index({ query }) },
                { key: 'table', label: 'Full table', href: table({ query }) },
            ].map((view) => (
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
