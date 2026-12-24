export type ManagedUser = {
    id: number;
    name: string;
    email: string;
    verified: boolean;
    roles: string[];
    branch: Branch | null;
    active: boolean;
    joined: string | null;
    can: { update: boolean; delete: boolean };
};

export type Branch = {
    id: number;
    name: string;
};

export type ManagedRole = {
    id: number;
    name: string;
    isAdmin: boolean;
    usersCount: number;
    permissions: string[];
};

export type PermissionGroup = {
    label: string;
    permissions: { name: string; label: string }[];
};

export type Paginated<T> = {
    data: T[];
    from: number | null;
    to: number | null;
    total: number;
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
