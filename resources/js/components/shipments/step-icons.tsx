import type { ReactNode, SVGAttributes } from 'react';
import { cn } from '@/lib/utils';

/** The steps of a shipment, by the date that completes them. */
export type StepName =
    | 'booking_date'
    | 'date_dispatched'
    | 'atd'
    | 'ata_port'
    | 'discharged_date'
    | 'delivered_date';

/** Cut out of a shape, so it has the color of the card behind it. */
const CUT = 'fill-card';

/** Keeps two shapes apart where they touch. */
const APART = 'stroke-card';

/** A truck of 28 wide on the ground, facing right. */
function Truck({ x }: { x: number }) {
    return (
        <g transform={`translate(${x} 0)`}>
            <rect
                className={cn('fill-(--cargo)', APART)}
                y="11"
                width="17.5"
                height="11.5"
                rx="1.4"
                strokeWidth="1.4"
            />
            <path d="M18 14h5.2a1.6 1.6 0 0 1 1.3.7l2.9 4.1a1.6 1.6 0 0 1 .3.9v3.8H18Z" />
            <path className={CUT} d="M20 15.8h2.8l2.1 3H20Z" />
            <rect y="22" width="27.7" height="1.8" rx=".6" />
            {[5.5, 22.2].map((wheel) => (
                <circle
                    key={wheel}
                    className={APART}
                    cx={wheel}
                    cy="23.8"
                    r="3"
                    strokeWidth="1.2"
                />
            ))}
        </g>
    );
}

/** The warehouse of 25 wide, with its roller door. */
function Warehouse({ x, children }: { x: number; children: ReactNode }) {
    return (
        <g transform={`translate(${x} 0)`}>
            <path d="M0 9.6a1.6 1.6 0 0 1 1-1.5L11.9 2.7a1.6 1.6 0 0 1 1.2 0L24 8.1a1.6 1.6 0 0 1 1 1.5V26H0Z" />
            {children}
        </g>
    );
}

/** The hull and bridge of a ship of 35 wide, with its bow on the right. */
function Hull() {
    return (
        <>
            <path d="M0 15.2h28.6L35 12l-3.3 7.9a3 3 0 0 1-2.8 1.9H5.2a3 3 0 0 1-2.8-1.9Z" />
            <path
                fillRule="evenodd"
                d="M2.6 5a1 1 0 0 1 1-1h3.8a1 1 0 0 1 1 1v9.4H2.6ZM4 5.8v1.7h3V5.8Z"
            />
        </>
    );
}

function Waves({ width }: { width: number }) {
    return (
        <path
            className="fill-none stroke-current"
            d={`M1 25.6q2.75-2.4 5.5 0${'t5.5 0'.repeat(Math.floor(width / 5.5) - 1)}`}
            strokeWidth="1.6"
            strokeLinecap="round"
        />
    );
}

const drawings: Record<StepName, { width: number; drawing: ReactNode }> = {
    // The booking paper, with a folded corner.
    booking_date: {
        width: 21,
        drawing: (
            <>
                <path d="M2 2h10.5L20 9.5V24a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2Z" />
                <path className={CUT} d="M12 3.2V9a1 1 0 0 0 1 1h5.8Z" />
                <g className={cn('fill-none', APART)} strokeLinecap="round">
                    <path d="M4 8h4.5M4 12h8" strokeWidth="1.6" />
                </g>
                <path
                    className="fill-none stroke-(--cargo)"
                    d="m5.4 18.6 3 3 6-6"
                    strokeWidth="2.4"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                />
            </>
        ),
    },
    // The truck leaves the warehouse.
    date_dispatched: {
        width: 47,
        drawing: (
            <>
                <Warehouse x={0}>
                    <path className={CUT} d="M4.5 12h16v14h-16Z" />
                    <path d="M4.5 14h16v1.4h-16ZM4.5 17h16v1.4h-16Z" />
                </Warehouse>
                <Truck x={19} />
            </>
        ),
    },
    // The loaded ship at sea.
    atd: {
        width: 36,
        drawing: (
            <>
                <Hull />
                <g className="fill-(--cargo)">
                    <rect x="10" y="9.6" width="5.4" height="4.6" rx=".7" />
                    <rect x="16.2" y="9.6" width="5.4" height="4.6" rx=".7" />
                    <rect x="22.4" y="9.6" width="5.4" height="4.6" rx=".7" />
                    <rect x="16.2" y="4.2" width="5.4" height="4.6" rx=".7" />
                    <rect x="10" y="4.2" width="5.4" height="4.6" rx=".7" />
                </g>
                <Waves width={35} />
            </>
        ),
    },
    // The loaded ship tied to the pier, with its anchor down.
    ata_port: {
        width: 50,
        drawing: (
            <>
                <g transform="translate(0 -2.6)">
                    <Hull />
                    <g className="fill-(--cargo)">
                        <rect x="10" y="9.6" width="5.4" height="4.6" rx=".7" />
                        <rect
                            x="16.2"
                            y="9.6"
                            width="5.4"
                            height="4.6"
                            rx=".7"
                        />
                        <rect
                            x="22.4"
                            y="9.6"
                            width="5.4"
                            height="4.6"
                            rx=".7"
                        />
                    </g>
                </g>
                <path
                    className="fill-none stroke-current"
                    d="M17 19v7.4M14.6 21.4h4.8M12.4 23.4q.6 3.2 4.6 3.2t4.6-3.2"
                    strokeWidth="1.6"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                />
                <path
                    className="fill-none stroke-current"
                    d="M33 10.6q3.4 5 8.6 2.6"
                    strokeWidth="1.2"
                />
                <path d="M40.4 11.8h4v1.7h-.9v2.7H50v2.8h-1.8v8h-2.4v-8h-5.6v8h-2.4v-8H36v-2.8h5.3v-2.7h-.9Z" />
            </>
        ),
    },
    // A crane on the pier takes a container off the ship.
    discharged_date: {
        width: 53,
        drawing: (
            <>
                <g transform="translate(0 2.4)">
                    <Hull />
                    <rect
                        className="fill-(--cargo)"
                        x="10"
                        y="9.6"
                        width="5.4"
                        height="4.6"
                        rx=".7"
                    />
                </g>
                <path d="M17 2.4h34v2H17ZM40.6 3h2v24h-2ZM48.6 3h2v24h-2ZM41 13.4h9v1.6h-9Z" />
                <path d="M37 25h16v2H37Z" />
                <path
                    className="fill-none stroke-current"
                    d="M24.5 4v3M21.6 9.4 24.5 7l2.9 2.4"
                    strokeWidth="1.1"
                />
                <rect
                    className="fill-(--cargo)"
                    x="20.5"
                    y="9.4"
                    width="8"
                    height="5"
                    rx=".7"
                />
            </>
        ),
    },
    // The truck is at the warehouse of the branch, which has a check mark.
    delivered_date: {
        width: 54,
        drawing: (
            <>
                <Warehouse x={29}>
                    <path
                        className={cn('fill-none', APART)}
                        d="m7.4 14.4 3.6 3.6 7-7"
                        strokeWidth="2.6"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                    />
                </Warehouse>
                <Truck x={0} />
            </>
        ),
    },
};

/**
 * What happens in a step. In color when it is done, and gray until then. Its
 * width follows the drawing, so set only the height.
 */
export function StepIcon({
    step,
    done,
    className,
    ...props
}: SVGAttributes<SVGElement> & { step: StepName; done: boolean }) {
    const { width, drawing } = drawings[step];

    return (
        <svg
            aria-hidden="true"
            {...props}
            viewBox={`0 0 ${width} 28`}
            fill="currentColor"
            xmlns="http://www.w3.org/2000/svg"
            className={cn(
                'w-auto shrink-0',
                done
                    ? 'text-vessel [--cargo:var(--logo-cargo)]'
                    : 'text-muted-foreground opacity-45 [--cargo:currentColor]',
                className,
            )}
        >
            {drawing}
        </svg>
    );
}
