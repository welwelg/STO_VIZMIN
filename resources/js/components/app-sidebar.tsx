import { Link, usePage } from '@inertiajs/react';
import {
    Anchor,
    ClipboardList,
    Container,
    Database,
    FileSpreadsheet,
    FolderClosed,
    History,
    LayoutGrid,
    ShieldCheck,
    Table2,
    Truck,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as historyIndex } from '@/routes/admin/history';
import { index as masterDataIndex } from '@/routes/admin/master-data';
import { index as rolesIndex } from '@/routes/admin/roles';
import { index as usersIndex } from '@/routes/admin/users';
import { index as arrivalsIndex } from '@/routes/arrivals';
import { index as closedMonthsIndex } from '@/routes/closed-months';
import { index as dispatchIndex } from '@/routes/dispatch';
import { index as sapIndex } from '@/routes/sap';
import {
    index as shipmentsIndex,
    table as shipmentsTable,
} from '@/routes/shipments';
import { index as stosIndex } from '@/routes/stos';
import type { NavItem } from '@/types';

/** Leave out the permissions for pages that everyone may open. */
type GuardedNavItem = NavItem & {
    permission?: string;
    /** For pages that this permission opens too. */
    orPermission?: string;
    /** For pages that need one more. */
    alsoPermission?: string;
    /** For a page that this permission already reaches another way. */
    withoutPermission?: string;
};

const mainNavItems: GuardedNavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'STO monitoring',
        href: shipmentsIndex(),
        icon: Container,
        permission: 'shipments.view',
    },
    {
        title: 'Full table',
        href: shipmentsTable(),
        icon: Table2,
        permission: 'reports.view',
        withoutPermission: 'shipments.view',
    },
    {
        title: 'Dispatch plan',
        href: dispatchIndex(),
        icon: Truck,
        permission: 'shipments.view',
    },
    {
        title: 'Closed months',
        href: closedMonthsIndex(),
        icon: FolderClosed,
        permission: 'shipments.view',
        orPermission: 'reports.view',
    },
    {
        title: 'Branch arrivals',
        href: arrivalsIndex(),
        icon: Anchor,
        permission: 'arrivals.update',
    },
    {
        title: 'STOs',
        href: stosIndex(),
        icon: ClipboardList,
        permission: 'shipments.view',
    },
    {
        title: 'SAP upload',
        href: sapIndex(),
        icon: FileSpreadsheet,
        permission: 'sap.import',
        alsoPermission: 'branches.view_all',
    },
    {
        title: 'Master data',
        href: masterDataIndex(),
        icon: Database,
        permission: 'master_data.manage',
    },
    {
        title: 'Users',
        href: usersIndex(),
        icon: Users,
        permission: 'users.manage',
    },
    {
        title: 'Roles',
        href: rolesIndex(),
        icon: ShieldCheck,
        permission: 'roles.manage',
    },
    {
        title: 'History',
        href: historyIndex(),
        icon: History,
        permission: 'activity.view',
    },
];

export function AppSidebar() {
    const { permissions } = usePage().props.auth;

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain
                    items={mainNavItems.filter(
                        ({
                            permission,
                            orPermission,
                            alsoPermission,
                            withoutPermission,
                        }) =>
                            (!permission ||
                                permissions.includes(permission) ||
                                (!!orPermission &&
                                    permissions.includes(orPermission))) &&
                            (!alsoPermission ||
                                permissions.includes(alsoPermission)) &&
                            (!withoutPermission ||
                                !permissions.includes(withoutPermission)),
                    )}
                />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
