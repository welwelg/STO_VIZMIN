import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';

type Props = {
    label: string;
    tabs: { value: string; label: string }[];
    /** The number of trips in each tab. */
    counts: Record<string, number>;
    current: string;
    url: (tab: string) => string;
    /** The props to reload when changing tabs. */
    only: string[];
};

/** Splits a list of trips into tabs, each with its count. */
export function CountTabs({ label, tabs, counts, current, url, only }: Props) {
    return (
        <nav
            aria-label={label}
            className="flex flex-wrap gap-1 rounded-lg bg-muted p-1 @2xl:w-fit"
        >
            {tabs.map((tab) => (
                <Link
                    key={tab.value}
                    href={url(tab.value)}
                    only={only}
                    preserveState
                    preserveScroll
                    aria-current={tab.value === current ? 'page' : undefined}
                    className={cn(
                        'rounded-md px-3 py-1.5 text-sm font-medium pointer-coarse:py-3',
                        tab.value === current
                            ? 'bg-background shadow-sm'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {tab.label}{' '}
                    <span className="tabular-nums">
                        {counts[tab.value].toLocaleString('en-US')}
                    </span>
                </Link>
            ))}
        </nav>
    );
}
