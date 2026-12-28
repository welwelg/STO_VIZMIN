import { Link, router, useHttp } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Skeleton } from '@/components/ui/skeleton';
import { useTripChanges } from '@/hooks/use-trip-changes';
import { cn } from '@/lib/utils';
import { index, update } from '@/routes/notifications';
import { show } from '@/routes/shipments';
import type { NotificationList, TripNotification } from '@/types';

/** More than this is only a bigger number to read. */
const MAX_CHANGES = 3;

/**
 * What other people changed in the containers this user may see. Opening it
 * counts as seen.
 */
export function NotificationBell() {
    const http = useHttp<Record<string, never>, NotificationList>({});
    const seen = useHttp<{ latest_id: number }, { unread: number }>({
        latest_id: 0,
    });
    const [list, setList] = useState<NotificationList | null>(null);
    const [failed, setFailed] = useState(false);
    const [open, setOpen] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const unread = list?.unread ?? 0;

    // Several changes at once need only one request.
    const load = useEffectEvent(() => {
        clearTimeout(timer.current);
        timer.current = setTimeout(() => {
            http.cancel();
            http.get(index.url(), {
                onSuccess: (response) => {
                    setFailed(false);
                    setList(response);
                },
                onHttpException: () => setFailed(true),
                onNetworkError: () => setFailed(true),
            }).catch(() => undefined);
        }, 300);
    });

    useTripChanges(() => load());

    useEffect(() => {
        load();

        // Also without a live connection, another page shows what is new.
        const stop = router.on('navigate', () => load());

        return () => {
            stop();
            clearTimeout(timer.current);
        };
    }, []);

    const showUnread = (count: number) =>
        setList((current) => current && { ...current, unread: count });

    const onOpenChange = (next: boolean) => {
        setOpen(next);

        if (!next || !list || unread === 0) {
            return;
        }

        // The number goes away at once. The dots stay until the next load, to
        // show what was new.
        showUnread(0);
        seen.transform(() => ({ latest_id: list.latestId }));
        seen.patch(update.url(), {
            onSuccess: (response) => showUnread(response.unread),
            onHttpException: () => showUnread(unread),
            onNetworkError: () => showUnread(unread),
        }).catch(() => undefined);
    };

    return (
        <DropdownMenu open={open} onOpenChange={onOpenChange}>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="icon" className="relative">
                    <Bell />
                    <span className="sr-only">
                        Notifications
                        {unread > 0 &&
                            `, ${unread} ${unread === 1 ? 'container' : 'containers'} with changes`}
                    </span>
                    {unread > 0 && (
                        <Badge
                            aria-hidden="true"
                            variant="destructive"
                            className="absolute -top-0.5 -right-0.5 h-4.5 min-w-4.5 px-1 text-[0.6875rem] tabular-nums"
                        >
                            {unread > 99 ? '99+' : unread}
                        </Badge>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                collisionPadding={16}
                className="flex max-h-[min(32rem,var(--radix-dropdown-menu-content-available-height))] w-96 max-w-[calc(100vw-2rem)] flex-col"
            >
                <DropdownMenuLabel>
                    Notifications
                    <span className="block text-xs font-normal text-muted-foreground">
                        Changes that others made to containers
                    </span>
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                <div className="min-h-0 overflow-y-auto">
                    <NotificationItems list={list} failed={failed} />
                </div>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function NotificationItems({
    list,
    failed,
}: {
    list: NotificationList | null;
    failed: boolean;
}) {
    if (list === null && !failed) {
        return (
            <div className="grid gap-3 p-2">
                <Skeleton className="h-12" />
                <Skeleton className="h-12" />
            </div>
        );
    }

    if (list === null || list.items.length === 0) {
        return (
            <p className="px-2 py-8 text-center text-sm text-muted-foreground">
                {failed
                    ? 'The notifications could not be loaded. Refresh the page.'
                    : 'No changes from others yet.'}
            </p>
        );
    }

    return list.items.map((item) => (
        <NotificationItem key={item.shipmentId} item={item} />
    ));
}

function NotificationItem({ item }: { item: TripNotification }) {
    const { shipmentId, title, changes, user, time, isNew } = item;
    const more = changes.length - MAX_CHANGES;

    return (
        <DropdownMenuItem asChild>
            <Link
                href={show(shipmentId)}
                className="flex w-full cursor-pointer items-start gap-3 py-2.5"
            >
                <span
                    aria-hidden="true"
                    className={cn(
                        'mt-1.5 size-2 shrink-0 rounded-full',
                        isNew && 'bg-destructive',
                    )}
                />
                <span className="grid min-w-0 flex-1 gap-0.5 wrap-anywhere">
                    <span className="font-semibold">
                        {title}
                        {isNew && <span className="sr-only">, new</span>}
                    </span>
                    {changes.slice(0, MAX_CHANGES).map((change, position) => (
                        <span key={position}>{change}</span>
                    ))}
                    {more > 0 && <span>and {more} more</span>}
                    <span className="text-xs text-muted-foreground">
                        {[user, time].filter(Boolean).join(', ')}
                    </span>
                </span>
            </Link>
        </DropdownMenuItem>
    );
}
