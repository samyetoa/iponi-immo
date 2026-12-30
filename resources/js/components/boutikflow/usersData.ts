import { reactive } from 'vue';

export const perms = [
    'Manage shops',
    'Manage leases',
    'Record payments',
    'View reports',
    'Manage users',
];

/** Filled from the server (Users and Profile pages). */
export const roles = reactive<RoleRow[]>([]);

export const ROLE_COLOR: Record<string, string> = {
    Administrator: '#5856D6',
    'Property Manager': '#0071E3',
    Accountant: '#FF9500',
    Viewer: '#8e8e93',
    Tenant: '#34C759',
};

/** A role row as sent by the server: `on[i]` says whether the role has permission `perms[i]`. */
export type RoleRow = {
    name: string;
    desc: string;
    color: string | null;
    on: boolean[];
    /** Same order: whether the signed-in user may switch it. */
    editable?: boolean[];
};

export type AppUser = {
    id: string;
    name: string;
    title: string;
    email: string;
    phone: string;
    role: string;
    active: boolean;
    /** Administrators: texted about payments, new subscriptions and reported issues. */
    smsAlerts?: boolean;
    last: string;
    joined: string;
};

/** Staff accounts known to the page; filled from the server. */
export const users = reactive<AppUser[]>([]);


/** One recorded action of a user (from the activity log). */
export type ActivityEntry = {
    kind: 'payments' | 'leases' | 'invoices' | 'shops' | 'issues';
    action: string;
    title: string;
    detail: string;
    at: string;
};
