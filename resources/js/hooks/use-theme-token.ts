import { useSyncExternalStore } from 'react';

function subscribeToTheme(callback: () => void) {
    const observer = new MutationObserver(callback);

    observer.observe(document.documentElement, { attributeFilter: ['class'] });

    return () => observer.disconnect();
}

/**
 * The value of a color token from app.css, because WebGL cannot read CSS
 * variables. It follows light and dark mode, and is undefined on the server.
 */
export function useThemeToken(name: `--${string}`): string | undefined {
    return useSyncExternalStore(
        subscribeToTheme,
        () =>
            getComputedStyle(document.documentElement)
                .getPropertyValue(name)
                .trim() || undefined,
        () => undefined,
    );
}
