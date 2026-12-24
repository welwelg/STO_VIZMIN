import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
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
import type { ManagedRole } from '@/types';

type Props = {
    role: ManagedRole;
    trigger: ReactNode;
};

export function DeleteRoleDialog({ role, trigger }: Props) {
    const [open, setOpen] = useState(false);
    const inUse = role.usersCount > 0;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <DialogHeader className="min-w-0">
                    <DialogTitle>
                        {inUse
                            ? 'This role is still in use'
                            : 'Delete this role?'}
                    </DialogTitle>
                    <DialogDescription className="wrap-anywhere">
                        {inUse
                            ? `${role.usersCount === 1 ? '1 user has' : `${role.usersCount} users have`} the ${role.name} role. Remove it from them on the Users page before you delete it.`
                            : `The ${role.name} role will be permanently deleted. No users have it.`}
                    </DialogDescription>
                </DialogHeader>

                <Form
                    {...RoleController.destroy.form(role.id)}
                    options={{ preserveScroll: true, preserveState: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <InputError role="alert" message={errors.role} />
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        {inUse ? 'Close' : 'Cancel'}
                                    </Button>
                                </DialogClose>
                                {!inUse && (
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                    >
                                        {processing && <Spinner />}
                                        Delete role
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
