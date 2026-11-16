export type CompanyUserRow = {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    roles: string[];
    establishments: number[];
    last_login_at: string | null;
    is_current: boolean;
};

export type RoleRow = {
    id: number;
    name: string;
    is_system: boolean;
    permissions: string[];
    users_count: number;
};

export type PermissionGroup = {
    key: string;
    label: string;
    permissions: { name: string; label: string }[];
};

export type ActivityRow = {
    id: number;
    log: string | null;
    event: string | null;
    description: string;
    causer: string | null;
    subject_type: string | null;
    properties: Record<string, unknown>;
    created_at: string | null;
};
