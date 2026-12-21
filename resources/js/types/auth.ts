export type User = {
    id: number;
    name: string;
    username: string;
    is_admin: boolean;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
};
