import { useHttp } from '@inertiajs/react';
import type { KeyboardEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { products } from '@/routes/stos';
import type { StoProduct } from '@/types';

type Props = {
    id: string;
    value: StoProduct | null;
    onChange: (product: StoProduct | null) => void;
    invalid: boolean;
    autoFocus?: boolean;
};

const describe = (product: StoProduct | null) =>
    product ? `${product.code} – ${product.description}` : '';

/**
 * Finds a product on the server while typing, because the list is too long to
 * send to the page. Expects its error message in `${id}-error`.
 */
export function ProductCombobox({
    id,
    value,
    onChange,
    invalid,
    autoFocus,
}: Props) {
    const http = useHttp<Record<string, never>, { products: StoProduct[] }>({});
    const [text, setText] = useState(describe(value));
    const [open, setOpen] = useState(false);
    const [results, setResults] = useState<StoProduct[] | null>(null);
    const [failed, setFailed] = useState(false);
    const [active, setActive] = useState(0);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const optionId = (position: number) => `${id}-option-${position}`;

    const search = (term: string, delay: number) => {
        clearTimeout(timer.current);
        http.cancel();

        timer.current = setTimeout(() => {
            setFailed(false);
            http.get(products.url({ query: { search: term.trim() } }), {
                onSuccess: (response) => {
                    setResults(response.products);
                    setActive(0);
                },
                onHttpException: () => setFailed(true),
                onNetworkError: () => setFailed(true),
            }).catch(() => undefined);
        }, delay);
    };

    const choose = (product: StoProduct) => {
        onChange(product);
        setText(describe(product));
        setOpen(false);
    };

    const close = () => {
        clearTimeout(timer.current);
        setOpen(false);

        // An emptied field clears the product. Other leftover text is undone.
        if (text.trim() === '') {
            onChange(null);
            setText('');
        } else {
            setText(describe(value));
        }
    };

    const moveTo = (position: number) => {
        if (results?.length) {
            const next = (position + results.length) % results.length;
            setActive(next);
            document
                .getElementById(optionId(next))
                ?.scrollIntoView({ block: 'nearest' });
        }
    };

    const onKeyDown = (event: KeyboardEvent) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();

            if (!open) {
                setOpen(true);
                search('', 0);
            } else {
                moveTo(active + (event.key === 'ArrowDown' ? 1 : -1));
            }
        } else if (event.key === 'Enter' && open) {
            // Choose the product instead of submitting the form.
            event.preventDefault();

            if (results?.[active]) {
                choose(results[active]);
            }
        } else if (event.key === 'Escape' && open) {
            event.preventDefault();
            close();
        }
    };

    return (
        <div className="relative min-w-0">
            <Input
                id={id}
                role="combobox"
                aria-expanded={open}
                aria-controls={`${id}-options`}
                aria-autocomplete="list"
                aria-activedescendant={
                    open && results?.[active] ? optionId(active) : undefined
                }
                aria-invalid={invalid}
                aria-describedby={`${id}-error`}
                placeholder="Search by code or description"
                autoComplete="off"
                autoFocus={autoFocus}
                value={text}
                onFocus={(event) => event.target.select()}
                onClick={() => {
                    if (!open) {
                        setOpen(true);
                        search('', 0);
                    }
                }}
                onChange={(event) => {
                    setText(event.target.value);
                    setOpen(true);
                    search(event.target.value, 250);
                }}
                onBlur={close}
                onKeyDown={onKeyDown}
            />
            {open && (
                <div className="absolute inset-x-0 top-full z-20 mt-1 max-h-64 overflow-y-auto rounded-md border bg-popover p-1 text-sm text-popover-foreground shadow-md">
                    <ul
                        id={`${id}-options`}
                        role="listbox"
                        aria-label="Products"
                    >
                        {results?.map((product, position) => (
                            <li
                                key={product.id}
                                id={optionId(position)}
                                role="option"
                                aria-selected={position === active}
                                className={cn(
                                    'cursor-pointer rounded-sm px-2 py-2 wrap-anywhere',
                                    position === active &&
                                        'bg-accent text-accent-foreground',
                                )}
                                onMouseEnter={() => setActive(position)}
                                // Keep the focus, so choosing is not a blur.
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => choose(product)}
                            >
                                <span className="font-medium">
                                    {product.code}
                                </span>{' '}
                                {product.description}
                            </li>
                        ))}
                    </ul>
                    <p role="status" className="px-2 text-muted-foreground">
                        {failed
                            ? 'Could not load the products. Type again to retry.'
                            : results === null
                              ? 'Loading…'
                              : results.length === 0
                                ? 'No active products match.'
                                : null}
                    </p>
                </div>
            )}
        </div>
    );
}
