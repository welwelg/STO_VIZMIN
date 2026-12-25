import { useState } from 'react';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

type Props = {
    id: string;
    initialActive: boolean;
    disabled?: boolean;
    help: string;
    error?: string;
};

export function ActiveField({
    id,
    initialActive,
    disabled,
    help,
    error,
}: Props) {
    const [active, setActive] = useState(initialActive);

    return (
        <div className="grid gap-2">
            {/* An unticked checkbox sends nothing, so the form sends this. */}
            <input type="hidden" name="is_active" value={active ? '1' : '0'} />
            <div className="flex items-center gap-2">
                <Checkbox
                    id={id}
                    checked={active}
                    onCheckedChange={(checked) => setActive(checked === true)}
                    disabled={disabled}
                    aria-invalid={!!error}
                    aria-describedby={`${id}-help ${id}-error`}
                />
                <Label htmlFor={id}>Active</Label>
            </div>
            <p id={`${id}-help`} className="text-sm text-muted-foreground">
                {help}
            </p>
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
