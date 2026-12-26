import { useState } from 'react';
import { BulkUpdateDialog } from '@/components/dispatch/bulk-update-dialog';
import {
    DispatchRow,
    rowColumns,
    rowFields,
} from '@/components/dispatch/dispatch-row';
import { fieldLabel } from '@/components/shipments/shipment-field';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';
import type { Choice, DispatchTrip } from '@/types';

/** One line for each container. The ticked ones can be updated together. */
export function DispatchList({
    trips,
    choices,
}: {
    trips: DispatchTrip[];
    choices: Record<string, Choice[]>;
}) {
    const [ticked, setTicked] = useState<number[]>([]);
    const selectable = trips.filter((trip) => trip.editable.length > 0);
    // A container can leave the list, such as after its dispatch.
    const selected = selectable.filter((trip) => ticked.includes(trip.id));
    const allSelected = selected.length === selectable.length;

    return (
        <>
            <div className="rounded-xl border bg-card">
                <div className="sticky top-0 z-10 flex min-h-11 items-center rounded-t-xl border-b bg-muted text-sm text-muted-foreground">
                    {selectable.length > 0 && (
                        <label className="flex shrink-0 cursor-pointer items-center gap-3 p-3">
                            <Checkbox
                                aria-label="Select all"
                                className="bg-background"
                                checked={
                                    allSelected ||
                                    (selected.length > 0 && 'indeterminate')
                                }
                                onCheckedChange={() =>
                                    setTicked(
                                        allSelected
                                            ? []
                                            : selectable.map(({ id }) => id),
                                    )
                                }
                            />
                            <span className="@4xl:hidden">Select all</span>
                        </label>
                    )}
                    <div
                        aria-hidden="true"
                        className={cn(
                            'hidden pr-11 leading-tight @4xl:grid',
                            rowColumns,
                        )}
                    >
                        <span>Container</span>
                        <span className="hidden @5xl:block">STO #</span>
                        {rowFields.map((name) => (
                            <span key={name}>{fieldLabel(name)}</span>
                        ))}
                    </div>
                </div>

                <ul className="divide-y">
                    {trips.map((trip) => (
                        <DispatchRow
                            key={trip.id}
                            trip={trip}
                            choices={choices}
                            selected={selected.includes(trip)}
                            onSelect={
                                selectable.includes(trip)
                                    ? (isSelected) =>
                                          setTicked((current) =>
                                              isSelected
                                                  ? [...current, trip.id]
                                                  : current.filter(
                                                        (id) => id !== trip.id,
                                                    ),
                                          )
                                    : undefined
                            }
                            canSelect={selectable.length > 0}
                        />
                    ))}
                </ul>
            </div>

            {selected.length > 0 && (
                <div className="sticky bottom-0 z-10 -mx-4 flex flex-wrap items-center justify-between gap-3 border-t bg-background p-4">
                    <p role="status" className="text-sm font-medium">
                        {selected.length} of {trips.length} selected
                    </p>
                    <div className="flex gap-2">
                        <Button variant="outline" onClick={() => setTicked([])}>
                            Clear
                        </Button>
                        <BulkUpdateDialog
                            trips={selected}
                            choices={choices}
                            onSaved={() => setTicked([])}
                        />
                    </div>
                </div>
            )}
        </>
    );
}
