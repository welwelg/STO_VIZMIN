import { usePage } from '@inertiajs/react';
import { echo, echoIsConfigured } from '@laravel/echo-react';
import { useEffect, useEffectEvent } from 'react';

/**
 * Tells when someone else changes trips this user may see, with their numbers.
 * It gives null when the connection was lost and is back, because the changes
 * made in between never arrive.
 */
export function useTripChanges(onChange: (ids: number[] | null) => void) {
    const { user, permissions } = usePage().props.auth;
    const changed = useEffectEvent(onChange);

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
        const onTrips = ({ ids }: { ids: number[] }) => changed(ids);
        let isConnected = live.connectionStatus() === 'connected';
        let canHaveMissed = isConnected;

        trips.listen('ShipmentChanged', onTrips);

        const stopWatching = live.connector.onConnectionChange((status) => {
            const wasConnected = isConnected;
            isConnected = status === 'connected';

            if (isConnected && !wasConnected && canHaveMissed) {
                changed(null);
            }

            // Only the first connection of a new page has missed nothing.
            canHaveMissed ||= status !== 'connecting';
        });

        return () => {
            stopWatching();
            trips.stopListening('ShipmentChanged', onTrips);
            release();
        };
    }, [channel]);
}
