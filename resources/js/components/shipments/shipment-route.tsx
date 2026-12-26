import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';
import type { ShipmentSummary } from '@/types';

const stops = ['At port of origin', 'In transit', 'At destination port'];

/** The stop of each overall status. The others did not leave the warehouse. */
const reached: Record<string, number> = {
    DISPATCHED: 0,
    AT_ORIGIN_PORT: 0,
    IN_TRANSIT: 1,
    AT_DESTINATION_PORT: 2,
    DISCHARGED: 2,
    COMPLETED: 2,
};

/**
 * Where the container is, as a ship between two ports. It sails while in
 * transit, floats at a port, and stays still before dispatch and after
 * delivery. The status beside it says the same in words.
 */
export function ShipmentRoute({
    shipment: { id, statusCode },
    className,
}: {
    shipment: Pick<ShipmentSummary, 'id' | 'statusCode'>;
    className?: string;
}) {
    const stop = reached[statusCode ?? ''] ?? -1;
    const sails = stop === 1;
    const floats = !sails && stop >= 0 && statusCode !== 'COMPLETED';

    return (
        <span aria-hidden="true" className={cn('block', className)}>
            <span className="relative block h-7">
                <span className="absolute inset-x-1 bottom-1 border-t-2 border-dashed border-input" />
                <span
                    className={cn(
                        'absolute inset-x-1 bottom-1 h-0.5 origin-left bg-vessel transition-transform duration-1000',
                        ['scale-x-0', 'scale-x-50', 'scale-x-100'][
                            Math.max(stop, 0)
                        ],
                    )}
                />
                {stops.map((name, position) => (
                    <span
                        key={name}
                        className={cn(
                            'absolute bottom-0 size-2.5 rounded-full border-2',
                            ['left-0', 'left-1/2 -translate-x-1/2', 'right-0'][
                                position
                            ],
                            position <= stop
                                ? 'border-vessel bg-vessel'
                                : 'border-input bg-card',
                        )}
                    />
                ))}
                {/* As wide as the way the ship goes, so 100% is the last port. */}
                <span
                    className={cn(
                        'absolute right-8 bottom-1 left-0 transition-[translate] duration-1000',
                        [
                            'translate-x-0',
                            'translate-x-1/2',
                            'translate-x-full',
                        ][Math.max(stop, 0)],
                        sails && 'motion-safe:animate-sail',
                    )}
                    // Ships in the list do not sail side by side.
                    style={
                        sails ? { animationDelay: `-${(id * 5) % 16}s` } : {}
                    }
                >
                    <AppLogoIcon
                        className={cn(
                            'w-8 origin-bottom',
                            stop < 0 && 'opacity-40',
                            (sails || floats) && 'motion-safe:animate-float',
                        )}
                    />
                </span>
            </span>
            <span className="mt-1 grid grid-cols-[1fr_auto_1fr] gap-x-2 text-xs text-muted-foreground">
                {stops.map((name, position) => (
                    <span
                        key={name}
                        className={cn(
                            ['text-left', 'text-center', 'text-right'][
                                position
                            ],
                            position === stop && 'font-medium text-foreground',
                        )}
                    >
                        {name}
                    </span>
                ))}
            </span>
        </span>
    );
}
