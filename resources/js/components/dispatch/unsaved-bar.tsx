import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

/** Saves or cancels everything that was changed in the list. */
export function UnsavedBar({
    count,
    problems,
    saving,
    onSave,
    onCancel,
}: {
    /** The number of containers with changes. */
    count: number;
    problems: { key: string; name: string; message: string }[];
    saving: boolean;
    onSave: () => void;
    onCancel: () => void;
}) {
    return (
        <div className="grid gap-3 p-4">
            {problems.length > 0 && (
                <div role="alert" className="text-sm text-destructive">
                    <p className="font-medium">
                        Nothing is saved yet. Correct this first:
                    </p>
                    <ul className="max-h-28 overflow-y-auto">
                        {problems.map(({ key, name, message }) => (
                            <li key={key} className="wrap-anywhere">
                                {name && `${name}: `}
                                {message}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p role="status" className="text-sm font-medium">
                    {count} {count === 1 ? 'container' : 'containers'} not saved
                    yet
                </p>
                <div className="flex gap-2">
                    <Button
                        variant="outline"
                        disabled={saving}
                        onClick={onCancel}
                    >
                        Cancel changes
                    </Button>
                    <Button disabled={saving} onClick={onSave}>
                        {saving && <Spinner />}
                        Save changes
                    </Button>
                </div>
            </div>
        </div>
    );
}
