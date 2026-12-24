export type ManagedUser = {
    id: number;
    name: string;
    email: string;
    verified: boolean;
    roles: string[];
    joined: string | null;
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
