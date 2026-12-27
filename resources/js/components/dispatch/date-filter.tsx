import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** The day before or after, without the time zone moving the date. */
const moveDay = (date: string, days: number) => {
    const day = new Date(`${date}T00:00:00Z`);
    day.setUTCDate(day.getUTCDate() + days);

    return day.toISOString().slice(0, 10);
};

export function DateFilter({
    label,
    date,
    today,
    past = false,
    onChange,
}: {
    label: string;
    /** Blank when no date is chosen. */
    date: string;
    today: string;
    /** Only for days that already happened. */
    past?: boolean;
    onChange: (date: string) => void;
}) {
    const [draft, setDraft] = useState(date);
    const [shown, setShown] = useState(date);

    // Follow the page when the date changes in another way.
    if (date !== shown) {
        setShown(date);
        setDraft(date);
    }

    const type = (next: string) => {
        setDraft(next);

        // While a year is typed, it is a date too: 0002, then 0020.
        if (/^2\d{3}-/.test(next)) {
            onChange(next);
        }
    };

    return (
        <div className="col-span-full grid min-w-0 gap-2 @5xl:col-span-1">
            <Label htmlFor="date">{label}</Label>
            <div className="flex min-w-0 flex-wrap gap-1 @5xl:flex-nowrap">
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Day before"
                    onClick={() => onChange(date ? moveDay(date, -1) : today)}
                >
                    <ChevronLeft />
                </Button>
                <Input
                    id="date"
                    type="date"
                    max={past ? today : undefined}
                    value={draft}
                    onChange={(event) => type(event.target.value)}
                    className="w-auto min-w-0 flex-1 basis-36"
                />
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Day after"
                    disabled={past && (!date || date >= today)}
                    onClick={() => onChange(moveDay(date, 1))}
                >
                    <ChevronRight />
                </Button>
                <Button
                    variant="outline"
                    disabled={date === today}
                    onClick={() => onChange(today)}
                >
                    Today
                </Button>
            </div>
        </div>
    );
}
