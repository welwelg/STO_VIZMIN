import { Head, Link, router, usePage } from '@inertiajs/react';
import { Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { useEffect, useRef } from 'react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { DeleteUserDialog } from '@/components/users/delete-user-dialog';
import { UserFormDialog } from '@/components/users/user-form-dialog';
import { index } from '@/routes/admin/users';
import type { Branch, ManagedUser, Paginated } from '@/types';

type Props = {
    users: Paginated<ManagedUser>;
    filters: { search: string };
} & FormOptions;

/** What the user form needs to know, passed along to each row. */
type FormOptions = {
    roles: string[];
    canAssignRoles: boolean;
    branches: Branch[];
    passwordRules: string;
};

export default function UsersIndex({
    users,
    filters,
    roles,
    canAssignRoles,
    branches,
    passwordRules,
}: Props) {
    const formOptions = { roles, canAssignRoles, branches, passwordRules };

    return (
        <>
            <Head title="Users" />

            <div className="@container flex min-w-0 flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4 [&>header]:mb-0">
                    <Heading
                        title="Users"
                        description="Manage who can log in and what they can do"
                    />
                    <UserFormDialog
                        {...formOptions}
                        trigger={
                            <Button>
                                <Plus />
                                Add user
                            </Button>
                        }
                    />
                </div>

                <UserSearch initialValue={filters.search} />

                {users.data.length === 0 ? (
                    <p className="rounded-lg border border-dashed p-8 text-center text-sm wrap-anywhere text-muted-foreground">
                        {filters.search
                            ? `No users match “${filters.search}”.`
                            : 'No users yet.'}
                    </p>
                ) : (
                    <>
                        <ul className="grid gap-3 @4xl:hidden">
                            {users.data.map((user) => (
                                <li
                                    key={user.id}
                                    className="grid min-w-0 gap-3 rounded-lg border p-4"
                                >
                                    <UserIdentity user={user} />
                                    <dl className="grid grid-cols-[auto_1fr] items-center gap-x-4 gap-y-2 text-sm">
                                        <dt className="text-muted-foreground">
                                            Roles
                                        </dt>
                                        <dd>
                                            <UserRoles user={user} />
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            Branch
                                        </dt>
                                        <dd className="min-w-0 wrap-anywhere">
                                            <UserBranch user={user} />
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            Status
                                        </dt>
                                        <dd>
                                            <UserStatus user={user} />
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            Joined
                                        </dt>
                                        <dd>{user.joined}</dd>
                                    </dl>
                                    <UserActions user={user} {...formOptions} />
                                </li>
                            ))}
                        </ul>

                        <div className="hidden rounded-lg border @4xl:block">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead className="pl-4">
                                            User
                                        </TableHead>
                                        <TableHead>Roles</TableHead>
                                        <TableHead>Branch</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Joined</TableHead>
                                        <TableHead className="pr-4 text-right">
                                            Actions
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {users.data.map((user) => (
                                        <TableRow key={user.id}>
                                            <TableCell className="pl-4 whitespace-normal">
                                                <UserIdentity user={user} />
                                            </TableCell>
                                            <TableCell className="whitespace-normal">
                                                <UserRoles user={user} />
                                            </TableCell>
                                            <TableCell className="whitespace-normal">
                                                <UserBranch user={user} />
                                            </TableCell>
                                            <TableCell className="whitespace-normal">
                                                <UserStatus user={user} />
                                            </TableCell>
                                            <TableCell>{user.joined}</TableCell>
                                            <TableCell className="pr-4">
                                                <UserActions
                                                    user={user}
                                                    {...formOptions}
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        <Pagination users={users} />
                    </>
                )}
            </div>
        </>
    );
}

UsersIndex.layout = {
    breadcrumbs: [
        {
            title: 'Users',
            href: index(),
        },
    ],
};

function UserSearch({ initialValue }: { initialValue: string }) {
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    // Don't let a pending search pull the user back after they navigate away.
    useEffect(() => () => clearTimeout(timer.current), []);

    const search = (value: string) => {
        clearTimeout(timer.current);

        timer.current = setTimeout(() => {
            const term = value.trim();

            router.get(
                index.url(term ? { query: { search: term } } : undefined),
                {},
                {
                    only: ['users', 'filters'],
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                },
            );
        }, 300);
    };

    return (
        <div className="relative w-full max-w-sm">
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
                type="search"
                aria-label="Search users"
                placeholder="Search by name or email"
                defaultValue={initialValue}
                onChange={(event) => search(event.target.value)}
                className="pl-9"
            />
        </div>
    );
}

function UserIdentity({ user }: { user: ManagedUser }) {
    const { auth } = usePage().props;

    return (
        <div className="min-w-0 wrap-anywhere">
            <p className="font-medium">
                {user.name}
                {user.id === auth.user.id && (
                    <span className="font-normal text-muted-foreground">
                        {' '}
                        (you)
                    </span>
                )}
            </p>
            <p className="text-sm text-muted-foreground">{user.email}</p>
        </div>
    );
}

function UserRoles({ user }: { user: ManagedUser }) {
    if (user.roles.length === 0) {
        return <span className="text-muted-foreground">None</span>;
    }

    return (
        <div className="flex flex-wrap gap-1">
            {user.roles.map((role) => (
                <Badge
                    key={role}
                    variant="secondary"
                    className={role === 'admin' ? 'capitalize' : undefined}
                >
                    {role}
                </Badge>
            ))}
        </div>
    );
}

function UserBranch({ user }: { user: ManagedUser }) {
    return user.branch ? (
        user.branch.name
    ) : (
        <span className="text-muted-foreground">None</span>
    );
}

function UserStatus({ user }: { user: ManagedUser }) {
    return (
        <div className="flex flex-wrap gap-1">
            <Badge variant={user.active ? 'outline' : 'destructive'}>
                {user.active ? 'Active' : 'Inactive'}
            </Badge>
            {!user.verified && (
                <Badge variant="outline">Email not verified</Badge>
            )}
        </div>
    );
}

function UserActions({
    user,
    ...formOptions
}: { user: ManagedUser } & FormOptions) {
    if (!user.can.update) {
        return null;
    }

    return (
        <div className="flex gap-2 @4xl:justify-end">
            <UserFormDialog
                user={user}
                {...formOptions}
                trigger={
                    <Button
                        variant="outline"
                        className="flex-1 @4xl:flex-none"
                        aria-label={`Edit ${user.name}`}
                    >
                        <Pencil />
                        Edit
                    </Button>
                }
            />
            {user.can.delete && (
                <DeleteUserDialog
                    user={user}
                    trigger={
                        <Button
                            variant="outline"
                            className="flex-1 text-red-600 hover:text-red-600 @4xl:flex-none dark:text-red-400 dark:hover:text-red-400"
                            aria-label={`Delete ${user.name}`}
                        >
                            <Trash2 />
                            Delete
                        </Button>
                    }
                />
            )}
        </div>
    );
}

function Pagination({ users }: { users: Paginated<ManagedUser> }) {
    return (
        <nav
            aria-label="Pagination"
            className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground"
        >
            <p>
                Showing {users.from}–{users.to} of {users.total}
            </p>
            {users.last_page > 1 && (
                <div className="flex gap-2">
                    <PageLink href={users.prev_page_url}>Previous</PageLink>
                    <PageLink href={users.next_page_url}>Next</PageLink>
                </div>
            )}
        </nav>
    );
}

function PageLink({
    href,
    children,
}: {
    href: string | null;
    children: string;
}) {
    if (!href) {
        return (
            <Button variant="outline" disabled>
                {children}
            </Button>
        );
    }

    return (
        <Button variant="outline" asChild>
            <Link href={href} only={['users', 'filters']} preserveState>
                {children}
            </Link>
        </Button>
    );
}
