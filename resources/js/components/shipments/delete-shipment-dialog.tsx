import { Form } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import ShipmentController from '@/actions/App/Http/Controllers/ShipmentController';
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
import type { ShipmentDetails } from '@/types';

export function DeleteShipmentDialog({
    shipment,
}: {
    shipment: ShipmentDetails;
}) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    variant="outline"
                    className="text-red-600 hover:text-red-600 dark:text-red-400 dark:hover:text-red-400"
                >
                    <Trash2 />
                    Delete
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader className="min-w-0">
                    <DialogTitle>Delete this container?</DialogTitle>
                    <DialogDescription className="wrap-anywhere">
                        {shipment.cvRef ?? `Trip ${shipment.id}`} and its dates
                        will be permanently deleted. Its STOs stay, and their
                        items can be loaded again.
                    </DialogDescription>
                </DialogHeader>

                <Form {...ShipmentController.destroy.form(shipment.id)}>
                    {({ processing }) => (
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
                                Delete container
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
