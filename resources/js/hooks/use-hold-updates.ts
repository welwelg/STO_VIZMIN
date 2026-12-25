import { useEffect, useSyncExternalStore } from 'react';

/** How many fields on the page someone is typing in. */
let openFields = 0;
const listeners = new Set<() => void>();

const change = (difference: number) => {
    openFields += difference;
    listeners.forEach((listener) => listener());
};

const listen = (listener: () => void) => {
    listeners.add(listener);

    return () => listeners.delete(listener);
};

/**
 * Keeps live updates away from the page while this is true. A reload would also
 * bring the new version number, and the save would then overwrite the change of
 * someone else without a warning.
 */
export function useHoldUpdates(isTyping: boolean) {
    useEffect(() => {
        if (!isTyping) {
            return;
        }

        change(1);

        return () => change(-1);
    }, [isTyping]);
}

export const useIsTyping = () =>
    useSyncExternalStore(
        listen,
        () => openFields > 0,
        () => false,
    );
