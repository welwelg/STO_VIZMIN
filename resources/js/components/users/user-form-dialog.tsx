import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useId, useState } from 'react';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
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
import type { ManagedUser } from '@/types';

type Props = {
    /** The user to edit. Leave out to create one. */
    user?: ManagedUser;
    roles: string[];
    passwordRules: string;
    trigger: ReactNode;
};

export function UserFormDialog({ user, roles, passwordRules, trigger }: Props) {
    const [open, setOpen] = useState(false);
    const id = useId();

    const form = user
        ? UserController.update.form(user.id)
        : UserController.store.form();

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{user ? 'Edit user' : 'Add user'}</DialogTitle>
                    <DialogDescription>
                        {user
                            ? 'Update their details, roles or password.'
                            : 'They can log in straight away with this email and password.'}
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
                                    defaultValue={user?.name}
                                    required
                                    maxLength={255}
                                    autoComplete="off"
                                    aria-invalid={!!errors.name}
                                    aria-describedby={`${id}-name-error`}
                                />
                                <InputError
                                    id={`${id}-name-error`}
                                    message={errors.name}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor={`${id}-email`}>
                                    Email address
                                </Label>
                                <Input
                                    id={`${id}-email`}
                                    name="email"
                                    type="email"
                                    defaultValue={user?.email}
                                    required
                                    maxLength={255}
                                    autoComplete="off"
                                    aria-invalid={!!errors.email}
                                    aria-describedby={`${id}-email-error`}
                                />
                                <InputError
                                    id={`${id}-email-error`}
                                    message={errors.email}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor={`${id}-password`}>
                                    {user ? 'New password' : 'Password'}
                                </Label>
                                <PasswordInput
                                    id={`${id}-password`}
                                    name="password"
                                    required={!user}
                                    autoComplete="new-password"
                                    passwordrules={passwordRules}
                                    aria-invalid={!!errors.password}
                                    aria-describedby={`${id}-password-help ${id}-password-error`}
                                />
                                {user && (
                                    <p
                                        id={`${id}-password-help`}
                                        className="text-sm text-muted-foreground"
                                    >
                                        Leave blank to keep the current
                                        password.
                                    </p>
                                )}
                                <InputError
                                    id={`${id}-password-error`}
                                    message={errors.password}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor={`${id}-password-confirmation`}>
                                    Confirm password
                                </Label>
                                <PasswordInput
                                    id={`${id}-password-confirmation`}
                                    name="password_confirmation"
                                    required={!user}
                                    autoComplete="new-password"
                                    passwordrules={passwordRules}
                                />
                            </div>

                            <fieldset
                                className="grid gap-3"
                                aria-describedby={`${id}-roles-error`}
                            >
                                <legend className="mb-3 text-sm font-medium">
                                    Roles
                                </legend>
                                {roles.map((role) => (
                                    <div
                                        key={role}
                                        className="flex items-center gap-2"
                                    >
                                        <Checkbox
                                            id={`${id}-role-${role}`}
                                            name="roles[]"
                                            value={role}
                                            defaultChecked={user?.roles.includes(
                                                role,
                                            )}
                                        />
                                        <Label
                                            htmlFor={`${id}-role-${role}`}
                                            className="font-normal capitalize"
                                        >
                                            {role}
                                        </Label>
                                    </div>
                                ))}
                                <InputError
                                    id={`${id}-roles-error`}
                                    message={errors.roles}
                                />
                            </fieldset>

                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    {user ? 'Save changes' : 'Add user'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
