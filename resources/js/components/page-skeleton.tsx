import type { ReactNode } from 'react';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as closedMonthsIndex } from '@/routes/closed-months';
import { index as dispatchIndex } from '@/routes/dispatch';
import {
    index as shipmentsIndex,
    table as shipmentsTable,
} from '@/routes/shipments';

const times = (count: number) => Array.from({ length: count }, (_, i) => i);

/** Grey shapes in place of a page that is still loading. */
export function PageSkeleton({ path }: { path: string }) {
    return (
        <div className="@container flex min-w-0 flex-col gap-4 p-4 motion-reduce:**:animate-none">
            {shapeOf(path)}
        </div>
    );
}

function shapeOf(path: string): ReactNode {
    if (path === dashboard.url()) {
        return <DashboardShape />;
    }

    if (path === dispatchIndex.url()) {
        return <DispatchShape />;
    }

    if (path.startsWith(closedMonthsIndex.url())) {
        return <FoldersShape />;
    }

    if (path.startsWith('/settings') || /\/(create|edit|load)$/.test(path)) {
        return <FormShape />;
    }

    if (
        path.startsWith(`${shipmentsIndex.url()}/`) &&
        path !== shipmentsTable.url()
    ) {
        return <ContainerShape />;
    }

    return <ListShape />;
}

function HeadingShape({ children }: { children?: ReactNode }) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-4">
            <div className="grid w-full max-w-md gap-2">
                <Skeleton className="h-6 w-48" />
                <Skeleton className="h-4" />
            </div>
            {children}
        </div>
    );
}

/** A label above its field. */
function FieldShape({ className }: { className?: string }) {
    return (
        <div className={cn('grid gap-2', className)}>
            <Skeleton className="h-4 w-24" />
            <Skeleton className="h-9" />
        </div>
    );
}

export function RowsShape({ count }: { count: number }) {
    return (
        <div className="divide-y rounded-xl border bg-card">
            {times(count).map((row) => (
                <div
                    key={row}
                    className="flex items-center justify-between gap-5 px-5 py-4"
                >
                    <div className="grid flex-1 gap-2">
                        <Skeleton className="h-4 w-32" />
                        <Skeleton className="h-3 w-20" />
                    </div>
                    <div className="hidden flex-2 gap-2 @2xl:grid">
                        <Skeleton className="h-4 w-3/4" />
                        <Skeleton className="h-3 w-1/2" />
                    </div>
                    <Skeleton className="h-6 w-24 rounded-full" />
                </div>
            ))}
        </div>
    );
}

function ListShape() {
    return (
        <>
            <HeadingShape>
                <Skeleton className="h-9 w-32" />
            </HeadingShape>
            <div className="flex flex-wrap items-end gap-3">
                <FieldShape className="w-full max-w-sm" />
                <FieldShape className="w-full @md:w-56" />
            </div>
            <RowsShape count={12} />
        </>
    );
}

function DashboardShape() {
    return (
        <>
            <HeadingShape>
                <div className="flex gap-3">
                    <Skeleton className="h-9 w-36" />
                    <Skeleton className="h-9 w-36" />
                </div>
            </HeadingShape>
            <div className="grid grid-cols-3 gap-px overflow-hidden rounded-lg border bg-border @4xl:grid-cols-7">
                {times(7).map((figure) => (
                    <div
                        key={figure}
                        className="grid justify-items-center gap-2 bg-card p-4 last:col-span-3 @4xl:last:col-span-1"
                    >
                        <Skeleton className="h-7 w-10" />
                        <Skeleton className="h-4 w-20 max-w-full" />
                    </div>
                ))}
            </div>
            {times(2).map((report) => (
                <div key={report} className="grid gap-3 pt-2">
                    <Skeleton className="h-5 w-64 max-w-full" />
                    <Skeleton className="h-64 rounded-lg" />
                </div>
            ))}
        </>
    );
}

function DispatchShape() {
    return (
        <>
            <HeadingShape>
                <Skeleton className="h-9 w-24" />
            </HeadingShape>
            <div className="grid grid-cols-2 gap-3 @2xl:grid-cols-4">
                {times(4).map((card) => (
                    <div
                        key={card}
                        className="grid gap-2 rounded-xl border bg-card p-4"
                    >
                        <Skeleton className="h-4 w-24" />
                        <Skeleton className="h-7 w-12" />
                        <Skeleton className="h-4 w-32 max-w-full" />
                    </div>
                ))}
            </div>
            <div className="grid grid-cols-2 gap-3 @2xl:grid-cols-4 @5xl:grid-cols-5">
                {times(5).map((filter) => (
                    <FieldShape key={filter} />
                ))}
            </div>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Skeleton className="h-9 w-full max-w-xl" />
                <Skeleton className="h-9 w-full @2xl:w-72" />
            </div>
            <RowsShape count={8} />
        </>
    );
}

function FoldersShape() {
    return (
        <>
            <HeadingShape />
            <div className="grid gap-3 @2xl:grid-cols-2 @5xl:grid-cols-3">
                {times(6).map((folder) => (
                    <div
                        key={folder}
                        className="flex items-center gap-4 rounded-xl border bg-card p-4"
                    >
                        <Skeleton className="size-8 shrink-0" />
                        <div className="grid flex-1 gap-2">
                            <Skeleton className="h-5 w-32" />
                            <Skeleton className="h-4 w-48 max-w-full" />
                            <Skeleton className="h-4 w-28" />
                        </div>
                    </div>
                ))}
            </div>
        </>
    );
}

function ContainerShape() {
    return (
        <>
            <Skeleton className="h-9 w-32" />
            <div className="grid gap-2">
                <Skeleton className="h-9 w-56" />
                <Skeleton className="h-4 w-full max-w-md" />
            </div>
            <div className="grid gap-4 rounded-xl border bg-card p-4">
                <Skeleton className="h-5 w-40" />
                <div className="grid grid-cols-6 gap-3">
                    {times(6).map((step) => (
                        <div key={step} className="grid gap-3">
                            <Skeleton className="h-7 w-10 max-w-full" />
                            <Skeleton className="h-4" />
                            <Skeleton className="hidden h-9 @2xl:block" />
                        </div>
                    ))}
                </div>
            </div>
            <div className="grid items-start gap-4 @min-[60rem]:grid-cols-2">
                <RowsShape count={4} />
                <div className="grid gap-4 rounded-xl border bg-card p-4 @2xl:grid-cols-2">
                    {times(8).map((field) => (
                        <FieldShape key={field} />
                    ))}
                </div>
            </div>
        </>
    );
}

function FormShape() {
    return (
        <>
            <HeadingShape />
            <div className="grid max-w-5xl gap-5 pt-2 @lg:grid-cols-2">
                {times(8).map((field) => (
                    <FieldShape key={field} />
                ))}
            </div>
            <Skeleton className="h-9 w-32" />
        </>
    );
}
