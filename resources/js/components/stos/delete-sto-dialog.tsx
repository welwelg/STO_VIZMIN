import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import StoController from '@/actions/App/Http/Controllers/StoController';
import InputError from '@/components/input-error';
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
import type { StoDetails } from '@/types';

type Props = {
    sto: StoDetails;
    trigger: ReactNode;
};

export function DeleteStoDialog({ sto, trigger }: Props) {
    return (
        <Dialog>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <DialogHeader className="min-w-0">
                    <DialogTitle>Delete this STO?</DialogTitle>
                    <DialogDescription className="wrap-anywhere">
                        STO {sto.number} will be permanently deleted with all
                        its DRs and items. The history keeps a record of it.
                    </DialogDescription>
                </DialogHeader>

                <Form {...StoController.destroy.form(sto.id)}>
                    {({ errors, processing }) => (
                        <>
                            <InputError role="alert" message={errors.sto} />
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    {processing && <Spinner />}
                                    Delete STO
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
