import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useId, useState } from 'react';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { ManagedRole, PermissionGroup } from '@/types';

type Props = {
    /** The role to edit. Leave out to create one. */
    role?: ManagedRole;
    permissionGroups: PermissionGroup[];
    trigger: ReactNode;
};

export function RoleFormDialog({ role, permissionGroups, trigger }: Props) {
    const [open, setOpen] = useState(false);
    const id = useId();

    const form = role
        ? RoleController.update.form(role.id)
        : RoleController.store.form();

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{role ? 'Edit role' : 'Add role'}</DialogTitle>
                    <DialogDescription>
                        {role
                            ? 'Changes apply straight away to everyone with this role.'
                            : 'Name the role and tick what it can do.'}
                    </DialogDescription>
                </DialogHeader>

                <Form
                    {...form}
                    options={{ preserveScroll: true, preserveState: true }}
                    onSuccess={() => setOpen(false)}
                    disableWhileProcessing
                    className="grid min-w-0 gap-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor={`${id}-name`}>Name</Label>
                                <Input
                                    id={`${id}-name`}
                                    name="name"
                                    defaultValue={role?.name}
                                    required
                                    maxLength={50}
                                    autoComplete="off"
                                    aria-invalid={!!errors.name}
                                    aria-describedby={`${id}-name-error`}
                                />
                                <InputError
                                    id={`${id}-name-error`}
                                    message={errors.name}
                                />
                            </div>

                            <div className="grid gap-5 sm:grid-cols-2">
                                {permissionGroups.map((group) => (
                                    <fieldset
                                        key={group.label}
                                        className="grid min-w-0 content-start gap-3"
                                        aria-describedby={`${id}-permissions-error`}
                                    >
                                        <legend className="mb-3 text-sm font-medium">
                                            {group.label}
                                        </legend>
                                        {group.permissions.map(
                                            ({ name, label }) => (
                                                <div
                                                    key={name}
                                                    className="flex items-center gap-2"
                                                >
                                                    <Checkbox
                                                        id={`${id}-${name}`}
                                                        name="permissions[]"
                                                        value={name}
                                                        defaultChecked={role?.permissions.includes(
                                                            name,
                                                        )}
                                                    />
                                                    <Label
                                                        htmlFor={`${id}-${name}`}
                                                        className="font-normal"
                                                    >
                                                        {label}
                                                    </Label>
                                                </div>
                                            ),
                                        )}
                                    </fieldset>
                                ))}
                            </div>
                            <InputError
                                id={`${id}-permissions-error`}
                                message={errors.permissions}
                            />

                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    {role ? 'Save changes' : 'Add role'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
