import { Link } from '@inertiajs/react';
import type { FilterOption } from '@/components/filter-select';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/shipments';

/** Reminds the one who closes the months that an earlier one is still open. */
export function MonthsToClose({ months }: { months: FilterOption[] }) {
    if (months.length === 0) {
        return null;
    }

    return (
        <ul className="divide-y rounded-xl border bg-card text-sm">
            {months.map(({ value, label }) => (
                <li
                    key={value}
                    className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                >
                    <p className="min-w-0">
                        <span className="font-semibold">
                            {label} is not closed yet.
                        </span>{' '}
                        Close it when its trips and quantities are final.
                    </p>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={index({ query: { month: value } })}>
                            Open {label}
                        </Link>
                    </Button>
                </li>
            ))}
        </ul>
    );
}
