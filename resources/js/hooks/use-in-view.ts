import { useEffect, useState } from 'react';
import type { RefObject } from 'react';

/**
 * Whether any part of the element is on the screen.
 */
export function useInView(ref: RefObject<Element | null>): boolean {
    const [isInView, setIsInView] = useState(false);

    useEffect(() => {
        if (!ref.current) {
            return;
        }

        const observer = new IntersectionObserver(
            ([entry]) => setIsInView(entry.isIntersecting),
            // Without this, an element that only touches the edge also counts.
            { rootMargin: '-1px' },
        );

        observer.observe(ref.current);

        return () => observer.disconnect();
    }, [ref]);

    return isInView;
}
