import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import MasterDataController from '@/actions/App/Http/Controllers/Admin/MasterDataController';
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
import type { MasterDataList, MasterRecord } from '@/types';

type Props = {
    list: MasterDataList;
    record: MasterRecord;
    /** What the record is called on screen. */
    name: string;
    trigger: ReactNode;
};

export function DeleteRecordDialog({ list, record, name, trigger }: Props) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <DialogHeader className="min-w-0">
                    <DialogTitle>
                        {record.usage
                            ? `This ${list.singular} is still in use`
                            : `Delete this ${list.singular}?`}
                    </DialogTitle>
                    <DialogDescription className="wrap-anywhere">
                        {record.usage
                            ? `${name} is used by ${record.usage}, so it cannot be deleted. Edit it and untick Active to hide it from new forms.`
                            : `${name} will be permanently deleted. Nothing uses it.`}
                    </DialogDescription>
                </DialogHeader>

                <Form
                    {...MasterDataController.destroy.form({
                        list: list.key,
                        record: record.id,
                    })}
                    options={{ preserveScroll: true, preserveState: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <InputError role="alert" message={errors.record} />
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        {record.usage ? 'Close' : 'Cancel'}
                                    </Button>
                                </DialogClose>
                                {!record.usage && (
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                    >
                                        {processing && <Spinner />}
                                        Delete {list.singular}
                                    </Button>
                                )}
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
