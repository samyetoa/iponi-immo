import { actingUserId } from './access';
import { COMPLEXES, activeTenantId, rawState } from './useBoutikFlowStore';
import { dbMode } from './dbMode';
import { reminderLog, type ReminderEntry } from './reminders';
import { hydrateCollectorLog, hydrateReports, type CollectorStint, type ShopReport } from './shopLogs';
import { reactive } from 'vue';
import type { Invoice, Lease, Receipt, Tenant } from './types';
import type { AppUser } from './usersData';
import { users } from './usersData';
import type { Zone } from './zonesData';
import { zones } from './zonesData';

/** Account facts of the signed-in tenant (profile page). */
export const tenantAccount = reactive<{
    active: boolean;
    lastSeen: string | null;
    activeLeases: number;
}>({ active: true, lastSeen: null, activeLeases: 0 });

/** What the server sends: everything the manager screens are built from. */
export type CatalogProps = {
    dbZones: Zone[];
    dbShops: Record<string, unknown>[];
    dbCollectors?: AppUser[];
    dbTenants?: Tenant[];
    dbLeases?: Lease[];
    dbInvoices?: Invoice[];
    dbReceipts?: Receipt[];
    dbReminders?: ReminderEntry[];
    dbIssues?: ShopReport[];
    /** The signed-in staff member (manager screens). */
    dbActingUser?: AppUser | null;
    /** Collector history per zone. */
    dbCollectorLog?: Record<string, CollectorStint[]> | null;
    /** Tenant portal only: the signed-in tenant. */
    activeTenantId?: string;
    tenantAccount?: typeof tenantAccount;
};

/**
 * Replace the sample zones, shops, tenants, leases and invoices with the ones from the database.
 *
 */
export function hydrateCatalog(p: CatalogProps) {
    // The real arrays, not the store's filtered view: writing to a filtered copy would lose the data.
    const state = rawState;

    zones.splice(0, zones.length, ...p.dbZones);
    COMPLEXES.splice(
        0,
        COMPLEXES.length,
        ...p.dbZones.map((z) => ({
            id: z.id,
            name: z.name,
            district: z.location,
            blocks: [
                ...new Set(
                    p.dbShops
                        .filter((s) => s.complexId === z.id && s.block)
                        .map((s) => String(s.block)),
                ),
            ],
        })),
    );

    const shops = p.dbShops.map(
        (s) =>
            ({
                ...s,
                minMonths: (s.minMonths as number | null) ?? undefined,
                cautionMonths: (s.cautionMonths as number | null) ?? 0,
                category: (s.category as string | null) ?? 'shop',
            }) as (typeof state.shops)[number],
    );
    state.shops.splice(0, state.shops.length, ...shops);

    if (p.dbTenants)
        state.tenants.splice(0, state.tenants.length, ...p.dbTenants);
    if (p.dbLeases) state.leases.splice(0, state.leases.length, ...p.dbLeases);
    if (p.dbInvoices)
        state.invoices.splice(0, state.invoices.length, ...p.dbInvoices);
    if (p.dbReceipts)
        state.receipts.splice(0, state.receipts.length, ...p.dbReceipts);
    if (p.dbReminders)
        reminderLog.splice(0, reminderLog.length, ...p.dbReminders);
    if (p.activeTenantId) activeTenantId.value = p.activeTenantId;
    if (p.tenantAccount) Object.assign(tenantAccount, p.tenantAccount);
    if (p.dbIssues) hydrateReports(p.dbIssues);
    if (p.dbInvoices && p.dbReceipts) dbMode.finance = true;

    if (p.dbCollectorLog) hydrateCollectorLog(p.dbCollectorLog);
    if (p.dbActingUser) {
        if (!users.some((u) => u.id === p.dbActingUser!.id))
            users.push(p.dbActingUser);
        actingUserId.value = p.dbActingUser.id;
    }

    // Zone managers are picked from real staff accounts.
    const known = new Set(users.map((u) => u.id));
    (p.dbCollectors ?? [])
        .filter((c) => !known.has(c.id))
        .forEach((c) => users.push(c));
}
