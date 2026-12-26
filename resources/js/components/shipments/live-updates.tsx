import { router, usePage } from '@inertiajs/react';
import { echo, echoIsConfigured } from '@laravel/echo-react';
import { useEffect, useState } from 'react';
import { useIsTyping } from '@/hooks/use-hold-updates';

type Props = {
    /** The props to reload. Define this list outside the component. */
    only: string[];
    /** Listen to this trip only. Without it, any trip counts. */
    tripId?: number;
};

/**
 * Reloads the page data when someone else changes a trip. While the user is
 * typing it only says so, and reloads after that.
 */
export function LiveUpdates({ only, tripId }: Props) {
    const { user, permissions } = usePage().props.auth;
    const isTyping = useIsTyping();
    const [changes, setChanges] = useState(0);
    const [shown, setShown] = useState(0);
    const [isGone, setIsGone] = useState(false);
    const isBehind = changes > shown;

    // The server checks this again, in routes/channels.php.
    const channel = permissions.includes('branches.view_all')
        ? 'shipments'
        : `shipments.branch.${user.branch_id}`;

    useEffect(() => {
        if (!echoIsConfigured()) {
            return;
        }

        const live = echo();
        const { channel: trips, release } = live.share(channel, 'private');
        const addChange = () => setChanges((count) => count + 1);
        const onChange = ({ ids }: { ids: number[] }) => {
            if (tripId === undefined || ids.includes(tripId)) {
                addChange();
            }
        };
        let isConnected = live.connectionStatus() === 'connected';
        let canHaveMissed = isConnected;

        trips.listen('ShipmentChanged', onChange);

        // Changes made while the connection was lost never arrive.
        const stopWatching = live.connector.onConnectionChange((status) => {
            const wasConnected = isConnected;
            isConnected = status === 'connected';

            if (isConnected && !wasConnected && canHaveMissed) {
                addChange();
            }

            // Only the first connection of a new page has missed nothing.
            canHaveMissed ||= status !== 'connecting';
        });

        return () => {
            stopWatching();
            trips.stopListening('ShipmentChanged', onChange);
            release();
        };
    }, [channel, tripId]);

    useEffect(() => {
        if (!isBehind || isTyping) {
            return;
        }

        let cancel: (() => void) | undefined;

        // Several changes at once need only one reload.
        const timer = setTimeout(
            () =>
                router.reload({
                    only,
                    headers: { 'X-Live-Update': 'true' },
                    onCancelToken: (token) => {
                        cancel = token.cancel;
                    },
                    onSuccess: () => setShown(changes),
                    onHttpException: ({ status }) => {
                        if (tripId === undefined || status !== 404) {
                            return;
                        }

                        setIsGone(true);

                        // Shown below, instead of the error page.
                        return false;
                    },
                }),
            300,
        );

        return () => {
            clearTimeout(timer);
            cancel?.();
        };
    }, [changes, isBehind, isTyping, only, tripId]);

    if (!isGone && (!isBehind || !isTyping)) {
        return null;
    }

    return (
        <p
            role="status"
            className="sticky top-2 z-20 rounded-lg border border-vessel bg-vessel-soft px-4 py-3 text-sm print:hidden"
        >
            {isGone ? (
                'Someone else deleted this container. Its STOs can be loaded again.'
            ) : (
                <>
                    {tripId === undefined
                        ? 'Someone else changed a container.'
                        : 'Someone else changed this container.'}{' '}
                    What you typed is still here. Save or clear it to see the
                    latest.
                </>
            )}
        </p>
    );
}
