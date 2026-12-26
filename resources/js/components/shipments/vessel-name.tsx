import { Ship } from 'lucide-react';

/** The vessel of a container, for below its CV No. */
export function VesselName({ name }: { name: string }) {
    return (
        <span className="flex min-w-0 items-start gap-1 text-xs text-muted-foreground">
            <Ship aria-hidden="true" className="mt-0.5 size-3 shrink-0" />
            <span className="min-w-0 wrap-anywhere">
                <span className="sr-only">Vessel </span>
                {name}
            </span>
        </span>
    );
}
