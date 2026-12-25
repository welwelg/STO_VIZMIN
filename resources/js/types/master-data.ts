export type MasterDataList = {
    key: string;
    title: string;
    /** One record in lower case, such as "shipping line". */
    singular: string;
    description: string;
    /** Its records can be moved up and down. */
    isOrdered: boolean;
};

export type MasterDataField = {
    name: string;
    label: string;
    max: number | null;
    required: boolean;
    /** Null for free text. */
    choices: Choice[] | null;
};

/** An inactive choice is only offered to a record that already has it. */
export type Choice = {
    value: string;
    label: string;
    active: boolean;
};

export type MasterRecord = {
    id: number;
    values: Record<string, string>;
    active: boolean;
    /** Used by the program itself, so it cannot be deleted or deactivated. */
    builtIn: boolean;
    /** What uses it, such as "2 users and 1 destination". */
    usage: string | null;
};
