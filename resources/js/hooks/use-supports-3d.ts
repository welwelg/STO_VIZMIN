import { useSyncExternalStore } from 'react';

const reducedMotion =
    typeof window === 'undefined'
        ? undefined
        : window.matchMedia('(prefers-reduced-motion: reduce)');

let hasWebGL: boolean | undefined;

function detectWebGL(): boolean {
    try {
        const context = document.createElement('canvas').getContext('webgl2');

        // Browsers limit the number of live contexts, so free this one.
        context?.getExtension('WEBGL_lose_context')?.loseContext();

        return context !== null;
    } catch {
        return false;
    }
}

function subscribe(callback: () => void) {
    reducedMotion?.addEventListener('change', callback);

    return () => reducedMotion?.removeEventListener('change', callback);
}

function supports3D(): boolean {
    if (!reducedMotion || reducedMotion.matches) {
        return false;
    }

    hasWebGL ??= detectWebGL();

    return hasWebGL;
}

function getServerSnapshot(): boolean {
    return false;
}

/**
 * Whether to show 3D: the browser has WebGL 2 and the user has not asked for
 * reduced motion. It is false on the server and during hydration.
 */
export function useSupports3D(): boolean {
    return useSyncExternalStore(subscribe, supports3D, getServerSnapshot);
}
