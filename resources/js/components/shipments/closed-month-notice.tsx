import { Link } from '@inertiajs/react';
import { FolderOpen } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { show } from '@/routes/closed-months';

/** Says that a page shows a closed month, with the way back to its folder. */
export function ClosedMonthNotice({
    month,
    label,
    currentUrl,
}: {
    /** Such as 2026-12. */
    month: string;
    label: string;
    /** The same page with the month in use. */
    currentUrl: string;
}) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-vessel-soft/30 p-4 text-sm">
            <p className="min-w-0">
                <span className="font-semibold">{label} is closed.</span> Its
                trips and quantities stay as they are.
            </p>
            <div className="flex flex-wrap gap-2">
                <Button variant="outline" size="sm" asChild>
                    <Link href={show(month)}>
                        <FolderOpen />
                        Back to folder
                    </Link>
                </Button>
                <Button variant="outline" size="sm" asChild>
                    <Link href={currentUrl}>Go to open month</Link>
                </Button>
            </div>
        </div>
    );
}
