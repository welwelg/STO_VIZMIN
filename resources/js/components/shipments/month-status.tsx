import { Form } from '@inertiajs/react';
import { Lock, LockOpen } from 'lucide-react';
import { useState } from 'react';
import MonthController from '@/actions/App/Http/Controllers/MonthController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import type { MonthPeriod } from '@/types';

/** Whether the month is open, with the button of the one who decides it. */
export function MonthStatus({ period }: { period: MonthPeriod }) {
    const { status, isClosed, canClose } = period;

    return (
        <div className="flex min-h-9 flex-wrap items-center gap-2">
            <Badge variant={isClosed ? 'secondary' : 'outline'}>
                {isClosed && <Lock aria-hidden="true" />}
                <span className="sr-only">Month status: </span>
                {status}
            </Badge>
            {canClose && <ChangeMonthDialog period={period} />}
        </div>
    );
}

function ChangeMonthDialog({
    period: { month, label, isClosed },
}: {
    period: MonthPeriod;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    {isClosed ? <LockOpen /> : <Lock />}
                    {isClosed ? 'Reopen month' : 'Close month'}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {isClosed ? `Reopen ${label}?` : `Close ${label}?`}
                    </DialogTitle>
                    <DialogDescription>
                        {isClosed
                            ? 'Containers can be added, loaded, moved and deleted in this month again, so its totals can change.'
                            : 'Containers can no longer be added, loaded, moved or deleted in this month, so its number of trips and quantity stay the same. Dates and details can still be saved. The month moves to Closed months, where you can reopen it at any time, and stays in the Month filter until all its containers are delivered.'}
                    </DialogDescription>
                </DialogHeader>

                <Form
                    {...MonthController.form(month)}
                    transform={() => ({ closed: !isClosed })}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                >
                    {({ errors, processing }) => (
                        <div className="grid gap-4">
                            <InputError role="alert" message={errors.closed} />
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    {isClosed ? 'Reopen month' : 'Close month'}
                                </Button>
                            </DialogFooter>
                        </div>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
