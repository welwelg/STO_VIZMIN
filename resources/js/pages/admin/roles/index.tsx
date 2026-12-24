import { Head } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import Heading from '@/components/heading';
import { DeleteRoleDialog } from '@/components/roles/delete-role-dialog';
import { RoleFormDialog } from '@/components/roles/role-form-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/admin/roles';
import type { ManagedRole, PermissionGroup } from '@/types';

type Props = {
    roles: ManagedRole[];
    permissionGroups: PermissionGroup[];
};

export default function RolesIndex({ roles, permissionGroups }: Props) {
    return (
        <>
            <Head title="Roles" />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4 [&>header]:mb-0">
                    <Heading
                        title="Roles"
                        description="Decide what each role can do. A user with several roles gets the permissions of all of them."
                    />
                    <RoleFormDialog
                        permissionGroups={permissionGroups}
                        trigger={
                            <Button>
                                <Plus />
                                Add role
                            </Button>
                        }
                    />
                </div>

                <ul className="divide-y rounded-lg border">
                    {roles.map((role) => (
                        <li
                            key={role.id}
                            className="grid min-w-0 gap-3 p-4 @xl:grid-cols-[minmax(0,1fr)_auto] @xl:gap-6"
                        >
                            <div className="grid min-w-0 gap-3">
                                <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                    <h3
                                        className={
                                            role.isAdmin
                                                ? 'font-medium capitalize'
                                                : 'min-w-0 font-medium wrap-anywhere'
                                        }
                                    >
                                        {role.name}
                                    </h3>
                                    <p className="text-sm text-muted-foreground">
                                        {role.usersCount === 1
                                            ? '1 user'
                                            : `${role.usersCount} users`}
                                    </p>
                                </div>
                                <RolePermissions
                                    role={role}
                                    permissionGroups={permissionGroups}
                                />
                            </div>
                            {!role.isAdmin && (
                                <RoleActions
                                    role={role}
                                    permissionGroups={permissionGroups}
                                />
                            )}
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}

RolesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Roles',
            href: index(),
        },
    ],
};

type RoleProps = {
    role: ManagedRole;
    permissionGroups: PermissionGroup[];
};

function RolePermissions({ role, permissionGroups }: RoleProps) {
    if (role.isAdmin) {
        return (
            <p className="text-sm text-muted-foreground">
                Has every permission and cannot be changed.
            </p>
        );
    }

    if (role.permissions.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">No permissions yet.</p>
        );
    }

    return (
        <ul className="flex flex-wrap gap-1">
            {permissionGroups
                .flatMap((group) => group.permissions)
                .filter(({ name }) => role.permissions.includes(name))
                .map(({ name, label }) => (
                    <li key={name}>
                        <Badge variant="secondary">{label}</Badge>
                    </li>
                ))}
        </ul>
    );
}

function RoleActions({ role, permissionGroups }: RoleProps) {
    return (
        <div className="flex items-start gap-2">
            <RoleFormDialog
                role={role}
                permissionGroups={permissionGroups}
                trigger={
                    <Button
                        variant="outline"
                        className="flex-1 @xl:flex-none"
                        aria-label={`Edit ${role.name}`}
                    >
                        <Pencil />
                        Edit
                    </Button>
                }
            />
            <DeleteRoleDialog
                role={role}
                trigger={
                    <Button
                        variant="outline"
                        className="flex-1 text-red-600 hover:text-red-600 @xl:flex-none dark:text-red-400 dark:hover:text-red-400"
                        aria-label={`Delete ${role.name}`}
                    >
                        <Trash2 />
                        Delete
                    </Button>
                }
            />
        </div>
    );
}
