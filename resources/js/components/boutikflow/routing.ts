import type { ManagerTab, TenantTab, UserRole } from './types';

/** URL of every manager sidebar tab (mirrors routes/web.php). */
export const MANAGER_PATHS: Record<ManagerTab, string> = {
    overview: '/dashboard',
    agenda: '/agenda',
    activity: '/activity',
    shops: '/shops',
    tenants: '/tenants',
    zones: '/zones',
    collections: '/collections',
    reminders: '/reminders',
    operations: '/operations',
    issues: '/issues',
    leases: '/subscriptions',
    billing: '/invoices',
    receipts: '/receipts',
    reports: '/reports/collection',
    'rep-collection': '/reports/collection',
    'rep-aging': '/reports/aging',
    'rep-statement': '/reports/statement',
    'rep-commission': '/reports/commission',
    stats: '/stats',
    commissions: '/commissions',
    settings: '/configuration/general',
    'commission-rates': '/configuration/commission-rates',
    'existing-tenants': '/configuration/existing-tenants',
    profile: '/configuration/profile',
    roles: '/configuration/users',
};

/** URL of every tenant-portal tab. */
export const TENANT_PATHS: Record<TenantTab, string> = {
    dashboard: '/tenant',
    'my-shops': '/tenant/shops',
    invoices: '/tenant/invoices',
    receipts: '/tenant/receipts',
    issues: '/tenant/issues',
    subscriptions: '/tenant/subscriptions',
    profile: '/tenant/profile',
};

/** Build the URL for a persona/tab, with an optional preset list filter (?filter=Overdue). */
export type Detail = {
    tenant?: string | null;
    shop?: string | null;
    receipt?: string | null;
    invoice?: string | null;
};

export function urlFor(
    role: UserRole,
    tab: string,
    filter?: string | null,
    detail: Detail = {},
): string {
    const prefix = role === 'tenant' ? '/tenant' : '';
    const id = (v: string) => encodeURIComponent(v);
    if (role === 'manager' && tab === 'tenants' && detail.tenant)
        return `/tenants/${id(detail.tenant)}`;
    if (role === 'manager' && tab === 'shops' && detail.shop)
        return `/shops/${id(detail.shop)}`;
    if (tab === 'receipts' && detail.receipt)
        return `${prefix}/receipts/${id(detail.receipt)}`;
    if (tab === 'billing' && role === 'manager' && detail.invoice)
        return `/invoices/${id(detail.invoice)}/pay`;
    if (tab === 'invoices' && role === 'tenant' && detail.invoice)
        return `/tenant/invoices/${id(detail.invoice)}/pay`;

    const path =
        role === 'manager'
            ? MANAGER_PATHS[tab as ManagerTab]
            : TENANT_PATHS[tab as TenantTab];
    const base = path ?? (role === 'manager' ? '/dashboard' : '/tenant');

    return filter && filter !== 'All'
        ? `${base}?filter=${encodeURIComponent(filter)}`
        : base;
}
