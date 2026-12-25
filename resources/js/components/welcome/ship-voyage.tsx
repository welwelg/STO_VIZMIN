import { ArrowDown } from 'lucide-react';
import { lazy, Suspense, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import WebGLErrorBoundary from '@/components/webgl-error-boundary';
import { useInView } from '@/hooks/use-in-view';
import { useSupports3D } from '@/hooks/use-supports-3d';
import { cn } from '@/lib/utils';

const ShipVoyageScene = lazy(
    () => import('@/components/welcome/ship-voyage-scene'),
);

type Props = {
    children: ReactNode;
};

/**
 * A loaded container ship that sails as the page scrolls down. The children
 * stay on top of the sea. Without 3D it is one screen with the flat ship.
 */
export default function ShipVoyage({ children }: Props) {
    const sectionRef = useRef<HTMLElement>(null);
    const supports3D = useSupports3D();
    const isInView = useInView(sectionRef);
    const [isReady, setIsReady] = useState(false);
    const [hasFailed, setHasFailed] = useState(false);
    const canSail = supports3D && !hasFailed;
    const shows3D = canSail && isReady;

    return (
        <section
            ref={sectionRef}
            className={cn('relative', canSail ? 'h-[350svh]' : 'h-svh')}
        >
            <div className="sticky top-0 h-svh overflow-hidden bg-linear-to-b from-[#FDFDFC] to-vessel-soft to-55% dark:from-[#0a0a0a]">
                <div
                    role="img"
                    aria-label="A cargo ship loaded with containers, sailing over the waves"
                    className="pointer-events-none absolute inset-0"
                >
                    <div
                        className={cn(
                            'absolute inset-0 transition-opacity duration-700',
                            shows3D && 'opacity-0',
                        )}
                    >
                        <div className="absolute inset-x-0 bottom-0 h-2/5 bg-vessel" />
                        <AppLogoIcon className="absolute inset-x-0 bottom-[36%] mx-auto w-3/5 max-w-md" />
                    </div>
                    {canSail && (
                        <WebGLErrorBoundary onError={() => setHasFailed(true)}>
                            {/* The flat ship above is already the loading state. */}
                            <Suspense fallback={null}>
                                <div
                                    className={cn(
                                        'absolute inset-0 transition-opacity duration-700',
                                        !shows3D && 'opacity-0',
                                    )}
                                >
                                    <ShipVoyageScene
                                        sectionRef={sectionRef}
                                        isPlaying={isInView}
                                        onReady={() => setIsReady(true)}
                                        onContextLost={() => setIsReady(false)}
                                    />
                                </div>
                            </Suspense>
                        </WebGLErrorBoundary>
                    )}
                </div>
                {children}
            </div>
            {canSail && (
                <p className="absolute top-[calc(100svh-4.5rem)] left-1/2 flex -translate-x-1/2 items-center gap-2 rounded-full bg-vessel px-4 py-2 text-sm font-medium whitespace-nowrap text-white">
                    Scroll down to set sail
                    <ArrowDown className="size-4" aria-hidden="true" />
                </p>
            )}
        </section>
    );
}
