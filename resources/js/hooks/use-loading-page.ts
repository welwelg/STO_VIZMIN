import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/** A page that opens sooner than this shows no loading screen, so it does not flicker. */
const DELAY_MS = 200;

/**
 * The path of the page that is taking long to open, or null. Changes inside the
 * same page, such as a filter, a search or a tab, are not counted.
 */
export function useLoadingPage(): string | null {
    const [path, setPath] = useState<string | null>(null);

    useEffect(() => {
        let timer: ReturnType<typeof setTimeout> | undefined;
        let opening: string | null = null;

        const stop = () => {
            clearTimeout(timer);
            opening = null;
            setPath(null);
        };

        const listeners = [
            // "start" is not sent when the menu already began to load the page.
            router.on('before', (event) => {
                const { visit } = event.detail;

                if (visit.prefetch || visit.async) {
                    return;
                }

                // Wait until the other listeners had their turn. One of them can
                // keep the user here because of changes that are not saved.
                queueMicrotask(() => {
                    if (event.defaultPrevented) {
                        return;
                    }

                    stop();

                    if (
                        visit.method === 'get' &&
                        visit.url.pathname !== window.location.pathname
                    ) {
                        opening = visit.url.pathname;
                        timer = setTimeout(() => setPath(opening), DELAY_MS);
                    }
                });
            }),
            router.on('navigate', stop),
            router.on('finish', ({ detail: { visit } }) => {
                // The page can be waiting for what the menu began to load.
                const isCancelledPrefetch =
                    visit.prefetch &&
                    (visit.cancelled || visit.interrupted) &&
                    visit.url.pathname === opening;

                if (!visit.async || isCancelledPrefetch) {
                    stop();
                }
            }),
            router.on('httpException', stop),
            router.on('networkError', stop),
        ];

        return () => {
            stop();
            listeners.forEach((removeListener) => removeListener());
        };
    }, []);

    return path;
}
