import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useIsTyping } from '@/hooks/use-hold-updates';
import { useTripChanges } from '@/hooks/use-trip-changes';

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
    const isTyping = useIsTyping();
    const [changes, setChanges] = useState(0);
    const [shown, setShown] = useState(0);
    const [isGone, setIsGone] = useState(false);
    const isBehind = changes > shown;

    useTripChanges((ids) => {
        if (ids === null || tripId === undefined || ids.includes(tripId)) {
            setChanges((count) => count + 1);
        }
    });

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
