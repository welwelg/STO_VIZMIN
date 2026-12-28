import { Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatNumber } from '@/lib/trip-counts';
import type { LoadingPlan } from '@/types';

/**
 * Downloads the list as the loading plan file of the team. Kalawaan and Marilao
 * share a file, and each toller has its own, so there can be more than one.
 */
export function LoadingPlanExport({
    plans,
    url,
}: {
    plans: LoadingPlan[];
    /** The file with this key. */
    url: (key: string) => string;
}) {
    const label = (
        <>
            <Download />
            Export loading plan
        </>
    );

    if (plans.length === 0) {
        return (
            <Button variant="outline" disabled>
                {label}
            </Button>
        );
    }

    if (plans.length === 1) {
        return (
            <Button variant="outline" asChild>
                <a href={url(plans[0].key)}>{label}</a>
            </Button>
        );
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline">{label}</Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start">
                <DropdownMenuLabel>One Excel file for each</DropdownMenuLabel>
                {plans.map(({ key, name, trips }) => (
                    <DropdownMenuItem key={key} asChild>
                        <a href={url(key)}>
                            {name}
                            <span className="ml-auto pl-4 text-muted-foreground tabular-nums">
                                {formatNumber(trips)}{' '}
                                {trips === 1 ? 'container' : 'containers'}
                            </span>
                        </a>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
