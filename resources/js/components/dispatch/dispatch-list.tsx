import { router } from '@inertiajs/react';
import { useState } from 'react';
import { BulkUpdateDialog } from '@/components/dispatch/bulk-update-dialog';
import {
    DispatchRow,
    rowColumns,
    rowFields,
} from '@/components/dispatch/dispatch-row';
import { UnsavedBar } from '@/components/dispatch/unsaved-bar';
import { fieldLabel } from '@/components/shipments/shipment-field';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DraftContext, useUnsavedWarning } from '@/hooks/use-drafts';
import { useHoldUpdates } from '@/hooks/use-hold-updates';
import { liveHeaders } from '@/hooks/use-queued-save';
import { cn } from '@/lib/utils';
import { save as savePlan } from '@/routes/dispatch';
import type { Choice, DispatchTrip } from '@/types';

/** The saved values of what can change in a trip and its STOs, by draft name. */
const savedValues = (trip: DispatchTrip): Record<string, string> =>
    Object.fromEntries([
        ...Object.entries(trip.fields).map(([name, { value }]) => [
            `trips.${trip.id}.details.${name}`,
            value,
        ]),
        ...trip.stos.flatMap((sto) =>
            Object.entries(sto.fields).map(([name, { value }]) => [
                `stos.${sto.id}.details.${name}`,
                value,
            ]),
        ),
    ]);

/** Such as trips.4, from trips.4.details.plate_number. */
const recordOf = (key: string) => key.split('.').slice(0, 2).join('.');

/** The changed details of each record in this list, by its ID. */
const changesOf = (
    list: 'trips' | 'stos',
    records: { id: number; version: number }[],
    changed: [string, string][],
) =>
    Object.fromEntries(
        records.flatMap(({ id, version }) => {
            const details = changed
                .filter(([key]) => recordOf(key) === `${list}.${id}`)
                .map(([key, value]) => [key.split('.')[3], value]);

            return details.length > 0
                ? [[id, { version, details: Object.fromEntries(details) }]]
                : [];
        }),
    );

/** What changes in every selected container at once. A plate # is of one truck. */
const sharedFields = rowFields.filter((name) => name !== 'plate_number');

/**
 * The drafts for one new value in a trip. The server matches the status and the
 * date dispatched in the same way, so this shows it before the save.
 */
const tripChange = (
    { id, editable }: DispatchTrip,
    field: string,
    value: string,
    saved: Record<string, string>,
    dispatchedStatus: string,
): Record<string, string> => {
    const keyOf = (name: string) => `trips.${id}.details.${name}`;
    const status = keyOf('warehouse_status_id');
    const next = { [keyOf(field)]: value };

    if (
        field === 'date_dispatched' &&
        editable.includes('warehouse_status_id')
    ) {
        next[status] = value ? dispatchedStatus : saved[status];
    }

    if (
        field === 'warehouse_status_id' &&
        value !== dispatchedStatus &&
        editable.includes('date_dispatched')
    ) {
        next[keyOf('date_dispatched')] = '';
    }

    return next;
};

/**
 * One line for each container. What is typed here waits for Save changes, so a
 * container does not leave the list before that. A change in a ticked one goes to
 * all the ticked ones.
 */
export function DispatchList({
    trips,
    choices,
    dispatchedStatus,
}: {
    trips: DispatchTrip[];
    choices: Record<string, Choice[]>;
    /** The status of a container with a date dispatched. */
    dispatchedStatus: string;
}) {
    const [ticked, setTicked] = useState<number[]>([]);
    const selectable = trips.filter((trip) => trip.editable.length > 0);
    // A container can leave the list, such as after its dispatch.
    const selected = selectable.filter((trip) => ticked.includes(trip.id));
    const allSelected = selected.length === selectable.length;

    const select = (id: number, isSelected: boolean) =>
        setTicked((current) =>
            isSelected
                ? [...current, id]
                : current.filter((ticked) => ticked !== id),
        );

    const [drafts, setDrafts] = useState<Record<string, string>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const saved = Object.assign({}, ...trips.map(savedValues)) as Record<
        string,
        string
    >;
    const changed = Object.entries(drafts).filter(
        ([key, value]) => key in saved && saved[key] !== value,
    );
    const changedRecords = new Set(changed.map(([key]) => recordOf(key)));
    const unsaved = trips.filter(
        (trip) =>
            changedRecords.has(`trips.${trip.id}`) ||
            trip.stos.some((sto) => changedRecords.has(`stos.${sto.id}`)),
    );

    useHoldUpdates(unsaved.length > 0);
    useUnsavedWarning(unsaved.length > 0);

    /** The containers that change with this one. */
    const groupOf = (trip: DispatchTrip, field: string) =>
        sharedFields.some((name) => name === field) && selected.includes(trip)
            ? selected.filter((other) => other.editable.includes(field))
            : [trip];

    const change = (key: string, value: string) => {
        const [list, id, , field] = key.split('.');
        const trip = trips.find((trip) => trip.id === Number(id));
        const next =
            list === 'trips' && trip
                ? Object.assign(
                      {},
                      ...groupOf(trip, field).map((other) =>
                          tripChange(
                              other,
                              field,
                              value,
                              saved,
                              dispatchedStatus,
                          ),
                      ),
                  )
                : { [key]: value };

        setDrafts((current) => ({ ...current, ...next }));
        setErrors((current) =>
            Object.fromEntries(
                Object.entries(current).filter(([key]) => !(key in next)),
            ),
        );
    };

    const save = () => {
        const sent = Object.fromEntries(changed);

        router.patch(
            savePlan(),
            {
                trips: changesOf('trips', trips, changed),
                stos: changesOf(
                    'stos',
                    trips.flatMap((trip) => trip.stos),
                    changed,
                ),
            },
            {
                preserveScroll: true,
                preserveState: true,
                headers: liveHeaders(),
                onStart: () => setSaving(true),
                onSuccess: () => {
                    setErrors({});
                    // The next change is for one container again.
                    setTicked([]);
                    // What was typed during the save is not saved yet.
                    setDrafts((current) =>
                        Object.fromEntries(
                            Object.entries(current).filter(
                                ([key, value]) => sent[key] !== value,
                            ),
                        ),
                    );
                },
                onError: setErrors,
                onFinish: () => setSaving(false),
            },
        );
    };

    const nameOf = (key: string) => {
        const [list, id] = key.split('.');

        if (list === 'stos') {
            const sto = trips
                .flatMap((trip) => trip.stos)
                .find((sto) => sto.id === Number(id));

            return sto ? `STO ${sto.number}` : '';
        }

        const trip = trips.find((trip) => trip.id === Number(id));

        return trip ? (trip.cvRef ?? `Trip ${trip.id}`) : '';
    };

    return (
        <DraftContext value={{ values: drafts, errors, change }}>
            <div className="rounded-xl border bg-card">
                <div className="sticky top-0 z-10 flex min-h-11 items-center rounded-t-xl border-b bg-muted text-sm text-muted-foreground">
                    {selectable.length > 0 && (
                        <label className="flex shrink-0 cursor-pointer items-center gap-3 p-3 pointer-coarse:p-3.5">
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
                        <span className="hidden @5xl:block">
                            STO # and DR #
                        </span>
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
                            unsaved={unsaved.includes(trip)}
                            isLocked={!selectable.includes(trip)}
                            onSelect={select}
                            canSelect={selectable.length > 0}
                        />
                    ))}
                </ul>
            </div>

            <div className="sticky bottom-0 z-10 -mx-4 divide-y bg-background not-empty:border-t">
                {selected.length > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3 p-4">
                        <div role="status" className="text-sm">
                            <p className="font-medium">
                                {selected.length} of {trips.length} selected
                            </p>
                            {selected.length > 1 && (
                                <p className="text-muted-foreground">
                                    Change the trucker, status, schedule or date
                                    dispatched of one, and all {selected.length}{' '}
                                    get the same.
                                </p>
                            )}
                        </div>
                        <div className="flex gap-2">
                            <Button
                                variant="outline"
                                onClick={() => setTicked([])}
                            >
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
                {unsaved.length > 0 && (
                    <UnsavedBar
                        count={unsaved.length}
                        problems={Object.entries(errors).map(
                            ([key, message]) => ({
                                key,
                                name: nameOf(key),
                                message,
                            }),
                        )}
                        saving={saving}
                        onSave={save}
                        onCancel={() => {
                            setDrafts({});
                            setErrors({});
                        }}
                    />
                )}
            </div>
        </DraftContext>
    );
}
