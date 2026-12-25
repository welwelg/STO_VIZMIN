import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { Input } from '@/components/ui/input';

type Props = {
    label: string;
    placeholder: string;
    initialValue: string;
    /** The page address for a search term, or for no search. */
    url: (options?: { query: { search: string } }) => string;
    /** The props to reload with the results. */
    only: string[];
};

export function SearchInput({
    label,
    placeholder,
    initialValue,
    url,
    only,
}: Props) {
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    // Don't let a pending search pull the user back after they navigate away.
    useEffect(() => () => clearTimeout(timer.current), []);

    const search = (value: string) => {
        clearTimeout(timer.current);

        timer.current = setTimeout(() => {
            const term = value.trim();

            router.get(
                url(term ? { query: { search: term } } : undefined),
                {},
                {
                    only,
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                },
            );
        }, 300);
    };

    return (
        <div className="relative w-full max-w-sm">
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
                type="search"
                aria-label={label}
                placeholder={placeholder}
                defaultValue={initialValue}
                onChange={(event) => search(event.target.value)}
                className="pl-9"
            />
        </div>
    );
}
