import { lazy, Suspense, useEffect, useRef, useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import WebGLErrorBoundary from '@/components/webgl-error-boundary';
import { useInView } from '@/hooks/use-in-view';
import { useSupports3D } from '@/hooks/use-supports-3d';
import { useThemeToken } from '@/hooks/use-theme-token';
import { cn } from '@/lib/utils';

const Logo3DScene = lazy(() => import('@/components/logo-3d-scene'));

/** How long the page must be still before the 3D logo is built. */
const SETTLE_TIME = 400;

type Props = {
    label?: string;
    className?: string;
};

/**
 * The STO VizMin ship in 3D. The flat logo stays in place until the 3D one is
 * ready, and comes back if WebGL fails. Set the height with className.
 */
export default function Logo3D({
    label = 'STO VizMin logo',
    className,
}: Props) {
    const containerRef = useRef<HTMLDivElement>(null);
    const isInView = useInView(containerRef);
    const [hasStarted, setHasStarted] = useState(false);
    const supports3D = useSupports3D();
    const color = useThemeToken('--logo-ship');
    const [isReady, setIsReady] = useState(false);
    const shows3D = supports3D && isReady;

    // Building the 3D logo blocks the page for a moment, so wait until the user
    // has reached it and stopped scrolling.
    useEffect(() => {
        if (!isInView || hasStarted) {
            return;
        }

        const start = () => setHasStarted(true);
        let timer = setTimeout(start, SETTLE_TIME);
        const restart = () => {
            clearTimeout(timer);
            timer = setTimeout(start, SETTLE_TIME);
        };

        window.addEventListener('scroll', restart, { passive: true });

        return () => {
            clearTimeout(timer);
            window.removeEventListener('scroll', restart);
        };
    }, [isInView, hasStarted]);

    const handleLoadingChange = (loading: boolean, progress: number) => {
        // An SVG that fails to load also stops loading, but never reaches 100.
        if (!loading && progress === 100) {
            setIsReady(true);
        }
    };

    const watchContext = (canvas: HTMLCanvasElement) => {
        canvas.addEventListener('webglcontextlost', () => setIsReady(false));
        canvas.addEventListener('webglcontextrestored', () => setIsReady(true));
    };

    return (
        <div
            ref={containerRef}
            role="img"
            aria-label={label}
            className={cn('relative h-56 w-full', className)}
        >
            <AppLogoIcon
                className={cn(
                    'absolute inset-0 m-auto h-3/5 max-w-full transition-opacity duration-500',
                    shows3D && 'opacity-0',
                )}
            />
            {supports3D && hasStarted && (
                <WebGLErrorBoundary onError={() => setIsReady(false)}>
                    {/* The flat logo above is already the loading state. */}
                    <Suspense fallback={null}>
                        <div
                            aria-hidden="true"
                            className={cn(
                                'absolute inset-0 transition-opacity duration-500',
                                !shows3D && 'opacity-0',
                            )}
                        >
                            <Logo3DScene
                                isPlaying={isInView}
                                svg="/images/logo.svg"
                                color={color}
                                zoom={5}
                                smoothness={0}
                                animate="swing"
                                intro="none"
                                shadow={false}
                                // Dragging would get in the way of touch scrolling.
                                draggable={false}
                                onLoadingChange={handleLoadingChange}
                                registerCanvas={watchContext}
                            />
                        </div>
                    </Suspense>
                </WebGLErrorBoundary>
            )}
        </div>
    );
}
