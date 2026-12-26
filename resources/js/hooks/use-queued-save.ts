import { router } from '@inertiajs/react';
import { echo, echoIsConfigured } from '@laravel/echo-react';
import { useLayoutEffect, useRef, useState } from 'react';
import { toast } from 'sonner';

/** The save that is running, and the message of the last version conflict. */
let lastSave: Promise<void> = Promise.resolve();
let conflict = { count: 0, message: '' };

/** Tells the server which page saves, so it does not announce it back here. */
export function liveHeaders(): Record<string, string> {
    const socketId = echoIsConfigured() ? echo().socketId() : undefined;

    return socketId ? { 'X-Socket-ID': socketId } : {};
}

type Options<Value> = {
    url: string;
    /** The request body. It is read when the save starts, for the new version. */
    body: (value: Value) => Record<string, unknown>;
    /** The name of this field in the server's error messages. */
    errorKey?: string;
};

/**
 * Saves changes one after another. Without this, a second quick change would
 * cancel the first one and be sent with an old version.
 */
export function useQueuedSave<Value>(options: Options<Value>) {
    const [error, setError] = useState<string>();
    const [saving, setSaving] = useState(false);
    const latest = useRef(options);

    useLayoutEffect(() => {
        latest.current = options;
    });

    const send = (value: Value, onSaved?: () => void) =>
        new Promise<void>((done) => {
            const { url, body, errorKey } = latest.current;

            router.patch(url, body(value) as never, {
                preserveScroll: true,
                preserveState: true,
                headers: liveHeaders(),
                onSuccess: () => {
                    setError(undefined);
                    onSaved?.();
                },
                onError: (errors) => {
                    if (errors.version) {
                        conflict = {
                            count: conflict.count + 1,
                            message: errors.version,
                        };

                        // The field itself can be gone from the latest page.
                        toast.error(errors.version);
                    }

                    setError(
                        (errorKey && errors[errorKey]) ||
                            errors.version ||
                            Object.values(errors)[0],
                    );
                },
                onFinish: () => {
                    setSaving(false);
                    done();
                },
            });
        });

    const save = (value: Value, onSaved?: () => void) => {
        const conflictsSeen = conflict.count;

        setSaving(true);
        lastSave = lastSave.then(() => {
            // Someone else's change just appeared, so the user checks it first.
            if (conflict.count !== conflictsSeen) {
                setError(conflict.message);
                setSaving(false);

                return;
            }

            return send(value, onSaved);
        });
    };

    return { error, setError, saving, save };
}
