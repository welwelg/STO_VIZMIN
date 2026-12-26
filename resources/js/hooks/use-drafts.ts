import { router } from '@inertiajs/react';
import { createContext, useContext, useEffect } from 'react';

type Drafts = {
    /** What was typed but not saved yet, by the name of the field. */
    values: Record<string, string>;
    errors: Record<string, string>;
    change: (key: string, value: string) => void;
};

/**
 * On a page with this, a field waits for the Save button of the page. Without
 * it, a field saves by itself.
 */
export const DraftContext = createContext<Drafts | null>(null);

export const useDrafts = () => useContext(DraftContext);

/** Asks first before the user leaves the page with unsaved changes. */
export function useUnsavedWarning(isUnsaved: boolean) {
    useEffect(() => {
        if (!isUnsaved) {
            return;
        }

        const onUnload = (event: BeforeUnloadEvent) => event.preventDefault();

        window.addEventListener('beforeunload', onUnload);

        const stopListening = router.on('before', ({ detail: { visit } }) => {
            const { pathname, search } = window.location;
            const isReload =
                visit.preserveState === true &&
                visit.url.pathname + visit.url.search === pathname + search;

            if (visit.method !== 'get' || visit.prefetch || isReload) {
                return;
            }

            return window.confirm(
                'Your changes are not saved yet. Leave without saving them?',
            );
        });

        return () => {
            window.removeEventListener('beforeunload', onUnload);
            stopListening();
        };
    }, [isUnsaved]);
}
