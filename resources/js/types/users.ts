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

/** An inactive branch is only offered to a user who already has it. */
export type BranchChoice = Branch & { active: boolean };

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

export type HistoryEntry = {
    id: number;
    date: string;
    /** The names as they were when the change was made. */
    user: string | null;
    branch: string | null;
    event: string | null;
    type: string | null;
    record: string | null;
    /** Came from the old monthly Excel files. */
    isOldData: boolean;
    /** A secret field, such as a password, has no old value. */
    changes: { field: string; old?: string | null; new: string | null }[];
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
