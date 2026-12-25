import type { ComponentProps } from 'react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Choice } from '@/types';

type Props = {
    id: string;
    choices: Choice[];
    /** What the saved record has. It stays available when it is inactive. */
    savedValue: string;
    invalid: boolean;
} & Pick<
    ComponentProps<typeof Select>,
    'name' | 'value' | 'defaultValue' | 'onValueChange' | 'required'
>;

/** Expects its error message in an element with the id `${id}-error`. */
export function ChoiceSelect({
    id,
    choices,
    savedValue,
    invalid,
    ...props
}: Props) {
    return (
        <Select {...props}>
            <SelectTrigger
                id={id}
                className="w-full min-w-0"
                aria-invalid={invalid}
                aria-describedby={`${id}-error`}
            >
                <SelectValue placeholder="Choose one" />
            </SelectTrigger>
            <SelectContent>
                {choices
                    .filter(
                        ({ value, active }) => active || value === savedValue,
                    )
                    .map(({ value, label, active }) => (
                        <SelectItem key={value} value={value}>
                            {label}
                            {!active && ' (inactive)'}
                        </SelectItem>
                    ))}
            </SelectContent>
        </Select>
    );
}
