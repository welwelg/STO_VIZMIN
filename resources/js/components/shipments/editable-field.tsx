import type { FormEvent, KeyboardEvent } from 'react';
import { useEffect, useId, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useHoldUpdates } from '@/hooks/use-hold-updates';
import { useQueuedSave } from '@/hooks/use-queued-save';
import type { Choice } from '@/types';

type Props = {
    label: string;
    value: string;
    /** What to show when it is not being edited. */
    text: string | null;
    type?: 'text' | 'date' | 'time' | 'number' | 'textarea';
    /** Makes it a select field. */
    choices?: Choice[];
    /** A select field that cannot be blank. */
    required?: boolean;
    editable: boolean;
    /** Asks why, for corrections of a saved branch date. */
    needsReason?: boolean;
    url: string;
    /** The request body for a new value. */
    body: (value: string) => Record<string, unknown>;
    /** The name of this field in the server's error messages. */
    errorKey: string;
};

/** A select item cannot be blank, so this stands in for no choice. */
const NONE = 'none';

/**
 * A value that saves by itself: click it, change it, then press Enter or leave
 * the field. Escape cancels. When the save is stopped, the typed text stays.
 */
export function EditableField(props: Props) {
    if (!props.editable) {
        return (
            <p className="py-1.5 text-sm wrap-anywhere whitespace-pre-wrap">
                {props.text ?? (
                    <span className="text-muted-foreground">Not yet</span>
                )}
            </p>
        );
    }

    return props.choices ? (
        <SelectField {...props} choices={props.choices} />
    ) : (
        <TypedField {...props} />
    );
}

function SelectField(props: Props & { choices: Choice[] }) {
    const { label, value, choices, required } = props;
    const { error, setError, saving, save } = useQueuedSave(props);
    const [shown, setShown] = useState(value);
    const [open, setOpen] = useState(false);
    const errorId = useId();

    useHoldUpdates(open || saving);

    // Another field can change this one, which settles an earlier error.
    if (value !== shown) {
        setShown(value);
        setError(undefined);
    }

    return (
        <div className="grid gap-1">
            <Select
                value={value || NONE}
                disabled={saving}
                onOpenChange={setOpen}
                onValueChange={(next) => save(next === NONE ? '' : next)}
            >
                <SelectTrigger
                    aria-label={label}
                    aria-invalid={!!error}
                    aria-describedby={errorId}
                    className="w-full min-w-0 bg-editable dark:bg-editable"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {!required && <SelectItem value={NONE}>None</SelectItem>}
                    {choices
                        .filter(
                            (choice) => choice.active || choice.value === value,
                        )
                        .map((choice) => (
                            <SelectItem key={choice.value} value={choice.value}>
                                {choice.label}
                                {!choice.active && ' (inactive)'}
                            </SelectItem>
                        ))}
                </SelectContent>
            </Select>
            <InputError id={errorId} role="alert" message={error} />
        </div>
    );
}

function TypedField(props: Props) {
    const { label, value, text, type = 'text', needsReason, body } = props;
    const [draft, setDraft] = useState<string | null>(null);
    const [reason, setReason] = useState('');
    const { error, setError, saving, save } = useQueuedSave<string>({
        ...props,
        body: (next) => ({
            ...body(next),
            ...(needsReason ? { reason } : {}),
        }),
    });
    const button = useRef<HTMLButtonElement>(null);
    const focusButton = useRef(false);
    const input = useRef<HTMLInputElement & HTMLTextAreaElement>(null);
    /** The last value sent, so leaving the field does not send it again. */
    const sent = useRef<string>(null);
    const id = useId();
    const editing = draft !== null;

    useHoldUpdates(editing);

    // Longer texts, such as CRITICAL-RDD, keep the exact words and spaces.
    const clean = (text: string) => (type === 'textarea' ? text : text.trim());

    useEffect(() => {
        if (editing) {
            input.current?.focus();
        } else if (focusButton.current) {
            focusButton.current = false;
            button.current?.focus();
        }
    }, [editing]);

    const close = (returnFocus: boolean) => {
        setDraft(null);
        setReason('');
        setError(undefined);
        sent.current = null;
        focusButton.current = returnFocus;
    };

    const submit = (returnFocus: boolean) => {
        const next = clean(draft ?? '');

        if (saving) {
            return;
        }

        if (next === value) {
            close(returnFocus);

            return;
        }

        sent.current = next;
        save(next, () => close(returnFocus));
    };

    if (!editing) {
        return (
            <button
                ref={button}
                type="button"
                aria-label={`Edit ${label}, ${text ?? 'blank'}`}
                onClick={() => setDraft(value)}
                className="min-h-9 w-full rounded-md bg-editable px-2.5 py-1.5 text-left text-sm wrap-anywhere whitespace-pre-wrap hover:ring-1 hover:ring-ring data-[type=number]:text-right"
                data-type={type}
            >
                {text ?? <span className="text-muted-foreground">Add</span>}
            </button>
        );
    }

    const field = {
        ref: input,
        value: draft,
        readOnly: saving,
        'aria-label': label,
        'aria-invalid': !!error,
        'aria-describedby': `${id}-error`,
        onChange: (event: { target: { value: string } }) =>
            setDraft(event.target.value),
        onKeyDown: (event: KeyboardEvent<HTMLElement>) => {
            if (event.key === 'Escape') {
                close(true);
            }

            // Chrome does not always submit a date field on Enter.
            if (event.key === 'Enter' && type !== 'textarea') {
                event.preventDefault();
                event.currentTarget.closest('form')?.requestSubmit();
            }
        },
        onBlur: () => {
            // A correction waits for its reason and the Save button.
            if (!needsReason && clean(draft) !== sent.current) {
                submit(false);
            }
        },
    };

    return (
        <form
            className="grid gap-2"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                submit(true);
            }}
        >
            {type === 'textarea' ? (
                <Textarea {...field} rows={3} />
            ) : (
                <Input
                    {...field}
                    type={type}
                    min={type === 'number' ? 0 : undefined}
                />
            )}
            {needsReason && (
                <>
                    <Input
                        aria-label={`Reason for correcting ${label}`}
                        placeholder="Reason for the correction"
                        required
                        maxLength={300}
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                    />
                    <div className="flex gap-2">
                        <Button type="submit" size="sm" disabled={saving}>
                            Save
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => close(true)}
                        >
                            Cancel
                        </Button>
                    </div>
                </>
            )}
            <InputError id={`${id}-error`} role="alert" message={error} />
        </form>
    );
}
