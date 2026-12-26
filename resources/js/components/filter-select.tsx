import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type FilterOption = { value: string; label: string };

type Props = {
    id: string;
    label: string;
    /** The choice that turns this filter off. Leave out when one is needed. */
    everything?: string;
    options: FilterOption[];
    /** Blank when the filter is off. */
    value: string;
    onChange: (value: string) => void;
};

/** Select items cannot be blank, so this stands in for no filter. */
const EVERYTHING = 'all';

export function FilterSelect({
    id,
    label,
    everything,
    options,
    value,
    onChange,
}: Props) {
    return (
        <div className="grid min-w-0 gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Select
                value={value || EVERYTHING}
                onValueChange={(next) =>
                    onChange(everything && next === EVERYTHING ? '' : next)
                }
            >
                <SelectTrigger id={id} className="w-full min-w-0">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {everything && (
                        <SelectItem value={EVERYTHING}>{everything}</SelectItem>
                    )}
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
