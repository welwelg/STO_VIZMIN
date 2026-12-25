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
    date,
    today,
    onChange,
}: {
    date: string;
    today: string;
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
        <div className="grid min-w-0 gap-2">
            <Label htmlFor="date">Dispatch date</Label>
            <div className="flex gap-1">
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Day before"
                    onClick={() => onChange(moveDay(date, -1))}
                >
                    <ChevronLeft />
                </Button>
                <Input
                    id="date"
                    type="date"
                    value={draft}
                    onChange={(event) => type(event.target.value)}
                    className="min-w-0"
                />
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Day after"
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
