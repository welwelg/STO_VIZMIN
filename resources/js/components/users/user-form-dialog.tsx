import { Form, usePage } from '@inertiajs/react';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Branch, ManagedUser } from '@/types';

type Props = {
    /** The user to edit. Leave out to create one. */
    user?: ManagedUser;
    roles: string[];
    canAssignRoles: boolean;
    branches: Branch[];
    passwordRules: string;
    trigger: ReactNode;
};

export function UserFormDialog({
    user,
    roles,
    canAssignRoles,
    branches,
    passwordRules,
    trigger,
}: Props) {
    const { auth } = usePage().props;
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
                            ? 'Update their details, access or password.'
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

                            {canAssignRoles && (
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
                                                className={
                                                    role === 'admin'
                                                        ? 'font-normal capitalize'
                                                        : 'font-normal'
                                                }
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
                            )}

                            <BranchField
                                id={`${id}-branch`}
                                branches={branches}
                                initialBranch={user?.branch ?? null}
                                error={errors.branch_id}
                            />

                            <ActiveField
                                id={`${id}-active`}
                                initialActive={user?.active ?? true}
                                isSelf={user?.id === auth.user.id}
                                error={errors.is_active}
                            />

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

const NO_BRANCH = 'none';

function BranchField({
    id,
    branches,
    initialBranch,
    error,
}: {
    id: string;
    branches: Branch[];
    initialBranch: Branch | null;
    error?: string;
}) {
    const [value, setValue] = useState(
        initialBranch ? String(initialBranch.id) : NO_BRANCH,
    );

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>Branch</Label>
            {/* Select items cannot be blank, so the form sends this instead. */}
            <input
                type="hidden"
                name="branch_id"
                value={value === NO_BRANCH ? '' : value}
            />
            <Select value={value} onValueChange={setValue}>
                <SelectTrigger
                    id={id}
                    className="w-full"
                    aria-invalid={!!error}
                    aria-describedby={`${id}-help ${id}-error`}
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={NO_BRANCH}>No branch</SelectItem>
                    {branches.map((branch) => (
                        <SelectItem key={branch.id} value={String(branch.id)}>
                            {branch.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <p id={`${id}-help`} className="text-sm text-muted-foreground">
                Needed for anyone who enters arrival dates.
            </p>
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

function ActiveField({
    id,
    initialActive,
    isSelf,
    error,
}: {
    id: string;
    initialActive: boolean;
    isSelf: boolean;
    error?: string;
}) {
    const [active, setActive] = useState(initialActive);

    return (
        <div className="grid gap-2">
            {/* An unticked checkbox sends nothing, so the form sends this. */}
            <input type="hidden" name="is_active" value={active ? '1' : '0'} />
            <div className="flex items-center gap-2">
                <Checkbox
                    id={id}
                    checked={active}
                    onCheckedChange={(checked) => setActive(checked === true)}
                    disabled={isSelf}
                    aria-invalid={!!error}
                    aria-describedby={`${id}-help ${id}-error`}
                />
                <Label htmlFor={id}>Active</Label>
            </div>
            <p id={`${id}-help`} className="text-sm text-muted-foreground">
                {isSelf
                    ? 'You cannot deactivate your own account.'
                    : 'Untick to log them out and stop them from logging in.'}
            </p>
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
