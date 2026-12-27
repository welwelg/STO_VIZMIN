import { ChevronDown } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { formatNumber } from '@/lib/trip-counts';
import { cn } from '@/lib/utils';
import type { DispatchSummary as Summary } from '@/types';

type Plant = Summary['plants'][number];

/**
 * The containers of the filters by status at warehouse, with the quantity of
 * each plant. The tollers are one line. On a narrow page the plants stay closed,
 * so that the containers below are not pushed off the screen.
 */
export function DispatchSummary({
    id,
    summary,
    showPlants,
}: {
    id: string;
    summary: Summary;
    /** Opens the plants on a narrow page. A wide page always shows them. */
    showPlants: boolean;
}) {
    const cards = [{ ...summary, name: 'All containers' }, ...summary.statuses];

    return (
        <section
            id={id}
            aria-label="Summary"
            className="grid grid-cols-2 gap-3 @2xl:grid-cols-4"
        >
            {cards.map(({ name, total, quantity, plants }) => {
                const tollers = plants.filter(
                    ({ group }) => group === 'toller',
                );

                return (
                    <div
                        key={name}
                        className="relative flex min-w-0 flex-col gap-1 rounded-xl border bg-card p-3 @4xl:p-4"
                    >
                        <h2 className="text-sm wrap-anywhere text-muted-foreground">
                            {name}
                        </h2>
                        <div className="flex flex-wrap items-baseline justify-between gap-x-2 @4xl:block @4xl:space-y-1">
                            <p className="text-2xl font-semibold">
                                {formatNumber(total)}
                            </p>
                            <p className="text-sm font-medium">
                                <span className="sr-only @4xl:not-sr-only">
                                    total{' '}
                                </span>
                                qty {formatNumber(quantity)}
                            </p>
                        </div>
                        <ul
                            className={cn(
                                'mt-1 border-t pt-1 text-xs @xs:text-sm @4xl:block',
                                !showPlants && 'hidden',
                            )}
                        >
                            {plants
                                .filter(({ group }) => group !== 'toller')
                                .map((plant) => (
                                    <PlantLine key={plant.id} {...plant} />
                                ))}
                            {tollers.length > 0 && (
                                <TollersLine tollers={tollers} />
                            )}
                        </ul>
                    </div>
                );
            })}
        </section>
    );
}

/**
 * The total of the tollers. Each of them is in a panel that opens over the
 * page, below the card, so that nothing else moves.
 */
function TollersLine({ tollers }: { tollers: Plant[] }) {
    const [open, setOpen] = useState(false);
    const line = useRef<HTMLLIElement>(null);
    const panelId = useId();

    useEffect(() => {
        if (!open) {
            return;
        }

        const closeOutside = (event: PointerEvent) => {
            if (!line.current?.contains(event.target as Node)) {
                setOpen(false);
            }
        };
        const closeOnEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };

        document.addEventListener('pointerdown', closeOutside);
        document.addEventListener('keydown', closeOnEscape);

        return () => {
            document.removeEventListener('pointerdown', closeOutside);
            document.removeEventListener('keydown', closeOnEscape);
        };
    }, [open]);

    return (
        <li ref={line}>
            <button
                type="button"
                aria-expanded={open}
                aria-controls={panelId}
                onClick={() => setOpen(!open)}
                className="flex w-full flex-wrap items-center justify-between gap-x-2 rounded-sm py-1 text-left hover:underline focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none"
            >
                <span className="flex items-center gap-1">
                    Tollers
                    <ChevronDown
                        className={cn(
                            'size-4 transition-transform duration-200 motion-reduce:transition-none',
                            open && 'rotate-180',
                        )}
                    />
                </span>
                <span className="tabular-nums">
                    {formatNumber(
                        tollers.reduce((sum, plant) => sum + plant.quantity, 0),
                    )}
                </span>
            </button>
            <ul
                id={panelId}
                className={cn(
                    'absolute -inset-x-px top-full z-20 mt-1 rounded-xl border bg-popover p-3 text-popover-foreground shadow-lg transition-[opacity,translate,visibility] duration-200 ease-out motion-reduce:transition-none @2xl:px-4',
                    !open && 'invisible -translate-y-2 opacity-0',
                )}
            >
                {tollers.map((plant) => (
                    <PlantLine key={plant.id} {...plant} />
                ))}
            </ul>
        </li>
    );
}

function PlantLine({ name, quantity }: Plant) {
    return (
        <li className="flex justify-between gap-2 py-1">
            <span className="min-w-0 wrap-anywhere">{name}</span>
            <span className="tabular-nums">{formatNumber(quantity)}</span>
        </li>
    );
}
