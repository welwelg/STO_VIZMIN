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
import type { ManagedUser, Paginated } from '@/types';

type Props = {
    users: Paginated<ManagedUser>;
    filters: { search: string };
    roles: string[];
    passwordRules: string;
};

type RowProps = {
    user: ManagedUser;
    roles: string[];
    passwordRules: string;
};

export default function UsersIndex({
    users,
    filters,
    roles,
    passwordRules,
}: Props) {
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
                        roles={roles}
                        passwordRules={passwordRules}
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
                        <ul className="grid gap-3 @3xl:hidden">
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
                                            Email
                                        </dt>
                                        <dd>
                                            <EmailStatus user={user} />
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            Joined
                                        </dt>
                                        <dd>{user.joined}</dd>
                                    </dl>
                                    <UserActions
                                        user={user}
                                        roles={roles}
                                        passwordRules={passwordRules}
                                    />
                                </li>
                            ))}
                        </ul>

                        <div className="hidden rounded-lg border @3xl:block">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead className="pl-4">
                                            User
                                        </TableHead>
                                        <TableHead>Roles</TableHead>
                                        <TableHead>Email</TableHead>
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
                                            <TableCell>
                                                <EmailStatus user={user} />
                                            </TableCell>
                                            <TableCell>{user.joined}</TableCell>
                                            <TableCell className="pr-4">
                                                <UserActions
                                                    user={user}
                                                    roles={roles}
                                                    passwordRules={
                                                        passwordRules
                                                    }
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
                <Badge key={role} variant="secondary" className="capitalize">
                    {role}
                </Badge>
            ))}
        </div>
    );
}

function EmailStatus({ user }: { user: ManagedUser }) {
    return (
        <Badge variant="outline">
            {user.verified ? 'Verified' : 'Unverified'}
        </Badge>
    );
}

function UserActions({ user, roles, passwordRules }: RowProps) {
    const { auth } = usePage().props;

    return (
        <div className="flex gap-2 @3xl:justify-end">
            <UserFormDialog
                user={user}
                roles={roles}
                passwordRules={passwordRules}
                trigger={
                    <Button
                        variant="outline"
                        className="flex-1 @3xl:flex-none"
                        aria-label={`Edit ${user.name}`}
                    >
                        <Pencil />
                        Edit
                    </Button>
                }
            />
            {user.id !== auth.user.id && (
                <DeleteUserDialog
                    user={user}
                    trigger={
                        <Button
                            variant="outline"
                            className="flex-1 text-red-600 hover:text-red-600 @3xl:flex-none dark:text-red-400 dark:hover:text-red-400"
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
