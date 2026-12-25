import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

type Props = {
    page: Paginated<unknown>;
    /** The props to reload when moving to another page. */
    only: string[];
};

export function Pagination({ page, only }: Props) {
    return (
        <nav
            aria-label="Pagination"
            className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground"
        >
            <p>
                Showing {page.from}–{page.to} of {page.total}
            </p>
            {page.last_page > 1 && (
                <div className="flex gap-2">
                    <PageLink href={page.prev_page_url} only={only}>
                        Previous
                    </PageLink>
                    <PageLink href={page.next_page_url} only={only}>
                        Next
                    </PageLink>
                </div>
            )}
        </nav>
    );
}

function PageLink({
    href,
    only,
    children,
}: {
    href: string | null;
    only: string[];
    children: string;
}) {
    if (!href) {
        return (
            <Button variant="outline" disabled>
                {children}
            </Button>
        );
    }

    return (
        <Button variant="outline" asChild>
            <Link href={href} only={only} preserveState>
                {children}
            </Link>
        </Button>
    );
}
