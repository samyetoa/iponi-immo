import { trans, transChoice } from 'laravel-vue-i18n';
import { tr } from '@/lib/locale';
import { router } from '@inertiajs/vue3';
import { dbMode } from './dbMode';
import { computed, reactive, ref } from 'vue';
import { actingUser, actingUserId, inScope, isAdmin } from './access';
import { users } from './usersData';
import { TODAY } from './shared';
import { zones } from './zonesData';
import type {
    BillingCycle,
    Complex,
    ComplexId,
    Invoice,
    Lease,
    ManagerTab,
    PaymentMethod,
    Receipt,
    ShopUnit,
    Tenant,
    TenantTab,
    ToastMessage,
    UserRole,
} from './types';

/** Zones as the phone layout lists them; filled from the database by hydrateCatalog. */
export const COMPLEXES = reactive<Complex[]>([]);

/** The tenant whose portal is open; the server sets it to the signed-in tenant. */
export const activeTenantId = ref('');

const initialTenants: Tenant[] = [];
const initialShops: ShopUnit[] = [];
const initialLeases: Lease[] = [];
const initialInvoices: Invoice[] = [];
const initialReceipts: Receipt[] = [];

// Singleton reactive state so all components share live updates
const role = ref<UserRole>('manager');
const managerTab = ref<ManagerTab>('overview');
const tenantTab = ref<TenantTab>('dashboard');
const selectedComplex = ref<ComplexId>('all');

/** The real data. Only hydrateCatalog writes to it from outside: the store's `state` returns filtered copies to non-admins. */
export const rawState = reactive({
    tenants: initialTenants,
    shops: initialShops,
    leases: initialLeases,
    invoices: initialInvoices,
    receipts: initialReceipts,
    receiptSequence: 842,
    invoiceSequence: 1225,
});

const state = rawState;

// Zone scoping: a zone manager only sees (and so only manages) the data of their own zones.
// Administrators see everything. The items are the same reactive objects, so edits still land in `state`.
/** Split a payment over invoices, oldest due date first. Each entry says how much goes to which invoice. */
export const allocatePayment = <
    T extends {
        id: string;
        dueDate: string;
        amountDue: number;
        amountPaid: number;
    },
>(
    invoices: T[],
    amount: number,
) => {
    let left = Math.max(0, Math.floor(amount) || 0);
    const plan: { invoice: T; apply: number }[] = [];
    for (const inv of [...invoices].sort((a, b) =>
        a.dueDate < b.dueDate ? -1 : a.dueDate > b.dueDate ? 1 : 0,
    )) {
        if (left <= 0) break;
        const owed = Math.max(0, inv.amountDue - inv.amountPaid);
        if (!owed) continue;
        const apply = Math.min(owed, left);
        plan.push({ invoice: inv, apply });
        left -= apply;
    }
    return plan;
};

/** Automatic invoicing, as saved on the server (see automation.ts). The server also bills every night. */
export const billingSettings = reactive({ auto: true, dueInDays: 5 });

const scopedState = {
    get tenants() {
        if (isAdmin.value) return state.tenants;
        return state.tenants.filter(
            (t) =>
                (t.zoneId ? inScope(t.zoneId) : false) ||
                state.shops.some(
                    (s) => s.tenantId === t.id && inScope(s.complexId),
                ) ||
                state.leases.some(
                    (l) => l.tenantId === t.id && inScope(l.complexId),
                ),
        );
    },
    get shops() {
        return isAdmin.value
            ? state.shops
            : state.shops.filter((s) => inScope(s.complexId));
    },
    get leases() {
        return isAdmin.value
            ? state.leases
            : state.leases.filter((l) => inScope(l.complexId));
    },
    get invoices() {
        return isAdmin.value
            ? state.invoices
            : state.invoices.filter((i) => inScope(i.complexId));
    },
    get receipts() {
        if (isAdmin.value) return state.receipts;
        const names = new Set(
            state.shops
                .filter((s) => inScope(s.complexId))
                .map((s) => s.complexName),
        );
        return state.receipts.filter((r) => names.has(r.complexName));
    },
    get receiptSequence() {
        return state.receiptSequence;
    },
    get invoiceSequence() {
        return state.invoiceSequence;
    },
};
/** Zones the acting user can work in, shaped like complexes (zones added in the UI show up here too). */
export const visibleComplexes = computed(() =>
    zones
        .filter((z) => inScope(z.id))
        .map((z) => ({
            id: z.id,
            name: z.name,
            district: z.location,
            blocks: [] as string[],
        })),
);
export { actingUserId };

// Interactive overlays
const activeShopDrawerId = ref<string | null>(null);
const activePaymentInvoiceId = ref<string | null>(null);
const activeReceiptId = ref<string | null>(null);
const isAddShopModalOpen = ref(false);
const editingShopId = ref<string | null>(null);
const tenantDetailId = ref<string | null>(null);
const leaseDetailId = ref<string | null>(null);
/** Shop whose full detail page is open on the Shops page. */
const shopDetailId = ref<string | null>(null);
const isRentShopModalOpen = ref(false);
const rentShopPreselectedId = ref<string | null>(null);
const toasts = ref<ToastMessage[]>([]);
// Sidebar deep-links: opens a view with a preset filter
const navFilter = ref<{ tab: string; value: string; n: number } | null>(null);

let toastCounter = 1;

export function formatFCFA(amount: number): string {
    return `${new Intl.NumberFormat('fr-FR').format(Math.round(amount))} FCFA`;
}

export function formatShortFCFA(amount: number): string {
    if (amount >= 1_000_000) {
        return `${(amount / 1_000_000).toFixed(2).replace('.', ',')}M FCFA`;
    }
    return formatFCFA(amount);
}

export function useBoutikFlowStore() {
    const pushToast = (
        title: string,
        description?: string,
        tone: ToastMessage['tone'] = 'emerald',
    ) => {
        const id = toastCounter++;
        // Callers pass plain English or an already translated text; both end up in the reader's language.
        toasts.value.push({ id, title: tr(title), description: tr(description), tone });
        setTimeout(() => {
            toasts.value = toasts.value.filter((t) => t.id !== id);
        }, 4200);
    };

    /** Save to the database; on a validation error show it and re-sync the screen with the stored data. */
    const persist = (
        method: 'post' | 'patch',
        url: string,
        data: Record<string, unknown>,
    ) =>
        router[method](url, data as never, {
            preserveScroll: true,
            async: true,
            onError: (e) => {
                pushToast(
                    'Could not save',
                    Object.values(e)[0] ?? 'Something went wrong',
                    'amber',
                );
                router.reload();
            },
        });

    /** Saves one after another, so a new customer exists before their second shop is rented. */
    let saveChain: Promise<unknown> = Promise.resolve();
    const queueSave = (url: string, data: Record<string, unknown>) => {
        saveChain = saveChain.then(
            () =>
                new Promise<void>((done) => {
                    router.post(url, data as never, {
                        preserveScroll: true,
                        async: true,
                        onFinish: () => done(),
                        onError: (e) => {
                            pushToast(
                                'Could not save',
                                Object.values(e)[0] ?? 'Something went wrong',
                                'amber',
                            );
                            router.reload();
                        },
                    });
                }),
        );
    };

    /** Save an invoice or payment to the database (only once those screens run on database data). */
    const persistFinance = (url: string, data: Record<string, unknown>) =>
        dbMode.finance && persist('post', url, data);

    const getTenantById = (tenantId: string | null) =>
        tenantId
            ? (state.tenants.find((t) => t.id === tenantId) ?? null)
            : null;

    const getLeaseByShopId = (shopId: string) =>
        state.leases.find((l) => l.shopId === shopId) ?? null;

    const getLatestInvoiceForShop = (shopId: string) =>
        state.invoices.find((inv) => inv.shopId === shopId) ?? null;

    // Complex-filtered collections
    const filteredShops = computed(() =>
        selectedComplex.value === 'all'
            ? scopedState.shops
            : scopedState.shops.filter(
                  (s) => s.complexId === selectedComplex.value,
              ),
    );

    const filteredLeases = computed(() =>
        selectedComplex.value === 'all'
            ? scopedState.leases
            : scopedState.leases.filter(
                  (l) => l.complexId === selectedComplex.value,
              ),
    );

    const filteredInvoices = computed(() =>
        selectedComplex.value === 'all'
            ? scopedState.invoices
            : scopedState.invoices.filter(
                  (i) => i.complexId === selectedComplex.value,
              ),
    );

    // Manager KPIs
    const kpis = computed(() => {
        const shops = filteredShops.value;
        const occupiedShops = shops.filter((s) => s.status !== 'available');
        const totalExpected = occupiedShops.reduce(
            (sum, s) => sum + s.monthlyRent,
            0,
        );

        const currentPeriodInvoices = filteredInvoices.value.filter(
            (inv) =>
                inv.periodLabel.includes('December') ||
                inv.periodLabel.includes('Nov – Dec'),
        );

        const totalCollected = currentPeriodInvoices.reduce(
            (sum, inv) => sum + inv.amountPaid,
            0,
        );

        const collectionRate =
            totalExpected > 0
                ? Math.min(
                      100,
                      Math.round((totalCollected / totalExpected) * 100),
                  )
                : 0;

        const overdueInvoices = filteredInvoices.value.filter(
            (inv) => inv.status === 'Overdue' && inv.amountDue > inv.amountPaid,
        );
        const totalArrears = overdueInvoices.reduce(
            (sum, inv) => sum + (inv.amountDue - inv.amountPaid),
            0,
        );

        const uniqueTenantIds = new Set(
            occupiedShops
                .map((s) => s.tenantId)
                .filter((id): id is string => Boolean(id)),
        );

        const newLeasesThisMonth = filteredLeases.value.filter(
            (l) => l.isNewThisMonth,
        ).length;

        return {
            totalShops: shops.length,
            occupiedCount: occupiedShops.length,
            availableCount: shops.length - occupiedShops.length,
            occupancyPercent:
                shops.length > 0
                    ? Math.round((occupiedShops.length / shops.length) * 100)
                    : 0,
            totalExpected,
            totalCollected,
            collectionRate,
            overdueCount: overdueInvoices.length,
            totalArrears,
            activeTenantCount: uniqueTenantIds.size,
            newLeasesThisMonth,
            paidCount: shops.filter((s) => s.status === 'paid').length,
            dueSoonCount: shops.filter((s) => s.status === 'due_soon').length,
            overdueShopCount: shops.filter((s) => s.status === 'overdue')
                .length,
        };
    });

    // Global badge count for Billing & Debtors nav item
    const debtorBadgeCount = computed(
        () =>
            state.invoices.filter(
                (inv) =>
                    (inv.status === 'Overdue' || inv.status === 'Partial') &&
                    inv.amountDue > inv.amountPaid,
            ).length,
    );

    // Ranked debtors watchlist
    const priorityDebtors = computed(() =>
        filteredInvoices.value
            .filter(
                (inv) =>
                    inv.amountDue > inv.amountPaid &&
                    (inv.status === 'Overdue' || inv.status === 'Partial'),
            )
            .map((inv) => ({
                invoice: inv,
                tenant: getTenantById(inv.tenantId),
                balance: inv.amountDue - inv.amountPaid,
            }))
            .sort((a, b) => {
                if (b.invoice.daysLate !== a.invoice.daysLate) {
                    return b.invoice.daysLate - a.invoice.daysLate;
                }
                return b.balance - a.balance;
            }),
    );

    const availableShops = computed(() =>
        state.shops.filter((s) => s.status === 'available'),
    );

    // Active Shop Drawer target
    const activeShopForDrawer = computed(() =>
        activeShopDrawerId.value
            ? (state.shops.find((s) => s.id === activeShopDrawerId.value) ??
              null)
            : null,
    );

    // Active Payment Drawer target
    const activeInvoiceForPayment = computed(() =>
        activePaymentInvoiceId.value
            ? (state.invoices.find(
                  (i) => i.id === activePaymentInvoiceId.value,
              ) ?? null)
            : null,
    );

    // Active Receipt Modal target
    const activeReceiptForModal = computed(() =>
        activeReceiptId.value
            ? (state.receipts.find((r) => r.id === activeReceiptId.value) ??
              null)
            : null,
    );

    // Tenant Portal computed data (Maison Élégance)
    // Never null: a blank placeholder keeps the portal rendering while the signed-in tenant loads.
    const NO_TENANT: Tenant = { id: '', businessName: '', contactName: '', phone: '', email: '', category: '', language: 'en', joinedDate: '', avatarInitials: '', accentColor: '#0071E3' };
    const currentTenant = computed(() => getTenantById(activeTenantId.value) ?? NO_TENANT);

    const tenantShops = computed(() =>
        state.shops.filter((s) => s.tenantId === activeTenantId.value),
    );

    const tenantLeases = computed(() =>
        state.leases.filter((l) => l.tenantId === activeTenantId.value),
    );

    const tenantInvoices = computed(() =>
        state.invoices.filter((i) => i.tenantId === activeTenantId.value),
    );

    const tenantReceipts = computed(() =>
        state.receipts.filter((r) => r.tenantId === activeTenantId.value),
    );

    const tenantBalanceOwed = computed(() =>
        tenantInvoices.value.reduce(
            (sum, inv) => sum + Math.max(0, inv.amountDue - inv.amountPaid),
            0,
        ),
    );

    const tenantNextUnpaidInvoice = computed(
        () =>
            tenantInvoices.value.find(
                (inv) => inv.amountDue > inv.amountPaid,
            ) ?? null,
    );

    // Actions
    const openShopDrawer = (shopId: string) => {
        activeShopDrawerId.value = shopId;
    };

    const closeShopDrawer = () => {
        activeShopDrawerId.value = null;
    };

    const openPaymentDrawer = (invoiceId: string) => {
        activePaymentInvoiceId.value = invoiceId;
    };

    const closePaymentDrawer = () => {
        activePaymentInvoiceId.value = null;
    };

    const openReceiptModal = (receiptId: string) => {
        activeReceiptId.value = receiptId;
    };

    const closeReceiptModal = () => {
        activeReceiptId.value = null;
    };

    const openRentShopModal = (preselectedShopId?: string) => {
        rentShopPreselectedId.value = preselectedShopId ?? null;
        isRentShopModalOpen.value = true;
    };

    const closeRentShopModal = () => {
        isRentShopModalOpen.value = false;
        rentShopPreselectedId.value = null;
    };

    const addShop = (payload: {
        code: string;
        complexId: Exclude<ComplexId, 'all'>;
        block: string;
        floor: string;
        areaSqm: number;
        monthlyRent: number;
        minMonths?: number;
        cautionMonths?: number;
        category?: ShopUnit['category'];
    }) => {
        const complex = zones.find((c) => c.id === payload.complexId)!;
        const newShop: ShopUnit = {
            id: `shop-${payload.code.trim().toLowerCase().replace(/-/g, '')}`,
            code: payload.code.trim().toUpperCase(),
            complexId: payload.complexId,
            complexName: complex.name,
            block: payload.block,
            floor: payload.floor,
            areaSqm: Number(payload.areaSqm),
            monthlyRent: Number(payload.monthlyRent),
            minMonths: Number(payload.minMonths ?? 3),
            cautionMonths: Number(payload.cautionMonths ?? 0),
            category: payload.category ?? 'shop',
            status: 'available',
            tenantId: null,
            leaseId: null,
            amenities: ['Fiber Optic Ready', 'Smart Meter', 'Glass Frontage'],
        };
        state.shops.push(newShop);
        state.shops.sort((a, b) => a.code.localeCompare(b.code, undefined, { numeric: true, sensitivity: 'base' }));
        persist('post', '/shops', {
            code: newShop.code,
            complexId: newShop.complexId,
            block: newShop.block,
            floor: newShop.floor,
            areaSqm: newShop.areaSqm,
            monthlyRent: newShop.monthlyRent,
            minMonths: newShop.minMonths,
            cautionMonths: newShop.cautionMonths,
            category: newShop.category,
        });
        // The desktop panel stays open so the next shop can be typed straight away (it shows what was added);
        // the phone sheet closes itself.
        pushToast(
            trans('Shop :a added', { a: String(newShop.code) }),
            trans(':a · :b m² listed at :c/mo', { a: String(newShop.complexName), b: String(newShop.areaSqm), c: formatFCFA(newShop.monthlyRent) }),
            'emerald',
        );
    };

    const openEditShop = (id: string) => {
        editingShopId.value = id;
        isAddShopModalOpen.value = true;
    };

    /** Re-home a shop (and its lease, invoices and receipts) into another zone. */
    const moveShopToZone = (
        shop: ShopUnit,
        zone: { id: string; name: string },
    ) => {
        shop.complexId = zone.id;
        shop.complexName = zone.name;
        state.leases
            .filter((l) => l.shopId === shop.id)
            .forEach((l) => {
                l.complexId = zone.id;
                l.complexName = zone.name;
            });
        state.invoices
            .filter((i) => i.shopId === shop.id)
            .forEach((i) => {
                i.complexId = zone.id;
                i.complexName = zone.name;
            });
        state.receipts
            .filter((r) => r.shopCode === shop.code)
            .forEach((r) => {
                r.complexName = zone.name;
            });
        const t = shop.tenantId
            ? state.tenants.find((x) => x.id === shop.tenantId)
            : null;
        if (t) t.zoneId = zone.id;
    };

    const assignShopsToZone = (shopIds: string[], zoneId: string) => {
        const zone = zones.find((z) => z.id === zoneId);
        if (!zone) return;
        let n = 0;
        for (const id of shopIds) {
            const shop = state.shops.find((s) => s.id === id);
            if (shop && shop.complexId !== zoneId) {
                persist('patch', `/shops/${shop.code}`, {
                    code: shop.code,
                    complexId: zoneId,
                    block: shop.block,
                    floor: shop.floor,
                    areaSqm: shop.areaSqm,
                    monthlyRent: shop.monthlyRent,
                    minMonths: shop.minMonths,
                });
                moveShopToZone(shop, zone);
                n++;
            }
        }
        pushToast(
            n
                ? transChoice(':a shop assigned to :b|:a shops assigned to :b', n, { a: String(n), b: String(zone.name) })
                : 'Nothing to move',
            n
                ? 'Tenants, invoices and receipts followed their shop'
                : 'Those shops are already in this zone',
            n ? 'emerald' : 'indigo',
        );
    };

    const updateShop = (
        id: string,
        payload: {
            code: string;
            complexId: Exclude<ComplexId, 'all'>;
            block: string;
            floor: string;
            areaSqm: number;
            monthlyRent: number;
            minMonths?: number;
            cautionMonths?: number;
        category?: ShopUnit['category'];
        },
    ) => {
        const shop = state.shops.find((s) => s.id === id);
        if (!shop) return;
        const complex = zones.find((c) => c.id === payload.complexId)!;
        const oldCode = shop.code;
        if (shop.complexId !== payload.complexId) moveShopToZone(shop, complex);
        Object.assign(shop, {
            code: payload.code.trim().toUpperCase(),
            complexId: payload.complexId,
            complexName: complex.name,
            block: payload.block,
            floor: payload.floor,
            areaSqm: Number(payload.areaSqm),
            monthlyRent: Number(payload.monthlyRent),
            minMonths: Number(payload.minMonths ?? shop.minMonths ?? 3),
            cautionMonths: Number(payload.cautionMonths ?? shop.cautionMonths ?? 0),
            category: payload.category ?? shop.category ?? 'shop',
        });
        persist('patch', `/shops/${oldCode}`, {
            code: shop.code,
            complexId: shop.complexId,
            block: shop.block,
            floor: shop.floor,
            areaSqm: shop.areaSqm,
            monthlyRent: shop.monthlyRent,
            minMonths: shop.minMonths,
            cautionMonths: shop.cautionMonths,
            category: shop.category,
        });
        editingShopId.value = null;
        isAddShopModalOpen.value = false;
        pushToast(
            trans('Shop :a updated', { a: String(shop.code) }),
            trans(':a · :b/mo', { a: String(shop.complexName), b: formatFCFA(shop.monthlyRent) }),
            'emerald',
        );
    };

    // ── Invoice creation ────────────────────────────────────────────
    const MONTHS = [
        'January',
        'February',
        'March',
        'April',
        'May',
        'June',
        'July',
        'August',
        'September',
        'October',
        'November',
        'December',
    ];
    const CYCLE_MONTHS: Record<BillingCycle, number> = {
        Monthly: 1,
        Quarterly: 3,
        Yearly: 12,
    };
    /** Label of the billing period that contains TODAY for a billing cycle, e.g. "December 2026 Rent". */
    const currentPeriodLabel = (cycle: BillingCycle) => {
        const y = Number(TODAY.slice(0, 4));
        const m = Number(TODAY.slice(5, 7)) - 1;
        if (cycle === 'Quarterly') return `Q${Math.floor(m / 3) + 1} ${y} Rent`;
        if (cycle === 'Yearly') return `${y} Rent`;
        return `${MONTHS[m]} ${y} Rent`;
    };
    const cycleAmount = (lease: Lease) =>
        lease.monthlyRent * CYCLE_MONTHS[lease.billingCycle];
    const defaultDueDate = () => {
        const d = new Date(`${TODAY}T00:00:00`);
        d.setDate(d.getDate() + billingSettings.dueInDays);
        return d.toISOString().slice(0, 10);
    };

    /** First and last day (yyyy-mm-dd) of the billing period that contains TODAY. */
    const periodRange = (cycle: BillingCycle) => {
        const y = Number(TODAY.slice(0, 4));
        const m = Number(TODAY.slice(5, 7)) - 1;
        const n = CYCLE_MONTHS[cycle];
        const start = cycle === 'Yearly' ? 0 : Math.floor(m / n) * n;
        const iso = (d: Date) => d.toISOString().slice(0, 10);
        return {
            from: iso(new Date(Date.UTC(y, start, 1))),
            to: iso(new Date(Date.UTC(y, start + n, 0))),
        };
    };

    const issueInvoice = (
        lease: Lease,
        periodLabel: string,
        dueDate: string,
        items: { description: string; amount: number }[],
        by = actingUser.value.name,
    ) => {
        const amount = items.reduce((a, i) => a + i.amount, 0);
        const inv: Invoice = {
            id: `inv-${Date.now()}-${state.invoiceSequence}`,
            invoiceNumber: `INV-2026-${state.invoiceSequence++}`,
            leaseId: lease.id,
            shopId: lease.shopId,
            shopCode: lease.shopCode,
            complexId: lease.complexId,
            complexName: lease.complexName,
            tenantId: lease.tenantId,
            periodLabel,
            dueDate,
            amountDue: amount,
            amountPaid: 0,
            status: dueDate < TODAY ? 'Overdue' : 'Due Soon',
            daysLate:
                dueDate < TODAY
                    ? Math.round(
                          (Date.parse(TODAY) - Date.parse(dueDate)) / 86400000,
                      )
                    : 0,
            createdBy: by,
            createdAt: TODAY,
            items,
        };
        state.invoices.unshift(inv);
        persistFinance('/invoices', {
            leaseId: lease.id,
            periodLabel,
            dueDate,
            items,
        });
        const shop = state.shops.find((s) => s.id === lease.shopId);
        if (shop && shop.status === 'paid')
            shop.status = inv.status === 'Overdue' ? 'overdue' : 'due_soon';
        return inv;
    };

    /** Subscriptions the acting user can bill that have no invoice yet for the current period. */
    const leasesToBill = () =>
        scopedState.leases.filter((l) => {
            const { from, to } = periodRange(l.billingCycle);
            return !state.invoices.some(
                (i) =>
                    i.leaseId === l.id &&
                    (i.periodLabel.startsWith(
                        currentPeriodLabel(l.billingCycle),
                    ) ||
                        (i.dueDate >= from && i.dueDate <= to)),
            );
        });

    const createInvoice = (payload: {
        leaseId: string;
        periodLabel: string;
        dueDate: string;
        items: { description: string; amount: number }[];
    }) => {
        const lease = state.leases.find((l) => l.id === payload.leaseId);
        const items = payload.items
            .filter((i) => i.description.trim() && Number(i.amount) > 0)
            .map((i) => ({
                description: i.description.trim(),
                amount: Number(i.amount),
            }));
        if (!lease || !items.length) return null;
        const inv = issueInvoice(
            lease,
            payload.periodLabel.trim() ||
                currentPeriodLabel(lease.billingCycle),
            payload.dueDate || defaultDueDate(),
            items,
        );
        pushToast(
            trans('Invoice :a created', { a: String(inv.invoiceNumber) }),
            trans(':a · :b due :c', { a: String(lease.shopCode), b: formatFCFA(inv.amountDue), c: String(inv.dueDate) }),
            'emerald',
        );
        return inv;
    };

    const generateInvoices = (
        leaseIds: string[],
        by = actingUser.value.name,
        silent = false,
    ) => {
        const due = defaultDueDate();
        let n = 0;
        for (const id of leaseIds) {
            const lease = state.leases.find((l) => l.id === id);
            if (!lease) continue;
            issueInvoice(
                lease,
                currentPeriodLabel(lease.billingCycle),
                due,
                [
                    {
                        description: `Base Rent — Shop ${lease.shopCode} (${lease.billingCycle})`,
                        amount: cycleAmount(lease),
                    },
                ],
                by,
            );
            n++;
        }
        if (!silent || n)
            pushToast(
                n
                    ? transChoice(silent ? ':a invoice generated automatically|:a invoices generated automatically' : ':a invoice generated|:a invoices generated', n, { a: String(n) })
                    : 'Nothing to generate',
                n
                    ? silent
                        ? 'New billing period: every active subscription has its invoice'
                        : trans('Issued by :a', { a: String(by) })
                    : 'Every subscription is already billed for this period',
                n ? 'emerald' : 'indigo',
            );
        return n;
    };

    /** Bills every subscription that has no invoice for the current period (no-op when automation is off). */
    const runAutoBilling = () => {
        if (!billingSettings.auto) return 0;
        const ids = leasesToBill().map((l) => l.id);
        return ids.length
            ? generateInvoices(ids, 'Automatic billing', true)
            : 0;
    };

    const createLease = (payload: {
        shopId: string;
        existingTenantId: string | null;
        newTenant?: {
            businessName: string;
            contactName: string;
            phone: string;
            email: string;
            category: string;
            /** Language notifications (SMS, email, in-app) are sent to this tenant in. */
            language: 'en' | 'fr';
        };
        monthlyRent: number;
        billingCycle: BillingCycle;
        startDate: string;
        securityDeposit: number;
        /** Business the tenant will run in the shop. */
        activity: string;
        /** Months of rent paid up front (negotiated; the shop's own minimum is the default). */
        monthsUpfront?: number;
        /** Batch mode (several shops in one go): no toast, modal stays open. */
        silent?: boolean;
    }): string | null => {
        const shop = state.shops.find((s) => s.id === payload.shopId);
        if (!shop) return null;

        let tenantId = payload.existingTenantId;
        let tenantName = '';

        if (!tenantId && payload.newTenant) {
            const words = payload.newTenant.contactName
                .trim()
                .split(/\s+/)
                .slice(0, 2);
            const initials = words
                .map((w) => w[0]?.toUpperCase() ?? '')
                .join('');
            const created: Tenant = {
                id: `ten-${payload.newTenant.contactName
                    .trim()
                    .toLowerCase()
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '')
                    .replace(/[^a-z0-9]+/g, '-')
                    .replace(/^-|-$/g, '')}-${Date.now().toString(36)}`,
                businessName: payload.newTenant.businessName.trim(),
                contactName: payload.newTenant.contactName.trim(),
                phone: payload.newTenant.phone.trim() || '+237 699 00 11 22',
                email: payload.newTenant.email.trim() || 'contact@boutique.cm',
                category: payload.newTenant.category.trim() || 'Retail',
                language: payload.newTenant.language,
                joinedDate: payload.startDate,
                avatarInitials: initials || 'BT',
                accentColor: '#0071E3',
                zoneId: shop.complexId,
            };
            state.tenants.unshift(created);
            tenantId = created.id;
            tenantName = created.contactName;
        } else if (tenantId) {
            tenantName = getTenantById(tenantId)?.contactName ?? 'Tenant';
        }

        if (!tenantId) return null;

        const leaseId = shop.id.replace(/^shop-/, 'lease-');
        const start = new Date(payload.startDate);
        const end = new Date(start);
        end.setFullYear(end.getFullYear() + 2);

        const newLease: Lease = {
            id: leaseId,
            shopId: shop.id,
            shopCode: shop.code,
            complexId: shop.complexId,
            complexName: shop.complexName,
            tenantId,
            monthlyRent: Number(payload.monthlyRent),
            billingCycle: payload.billingCycle,
            startDate: payload.startDate,
            endDate: end.toISOString().slice(0, 10),
            securityDeposit: Number(payload.securityDeposit),
            activity: payload.activity.trim(),
            status: 'Active',
            isNewThisMonth: true,
        };

        state.leases.unshift(newLease);
        if (dbMode.finance) {
            const nt = payload.newTenant;
            queueSave('/subscriptions', {
                shopId: shop.id,
                tenantId,
                monthlyRent: newLease.monthlyRent,
                billingCycle: newLease.billingCycle,
                startDate: newLease.startDate,
                securityDeposit: newLease.securityDeposit,
                activity: newLease.activity,
                monthsUpfront: payload.monthsUpfront ?? shop.minMonths ?? 1,
                newTenant:
                    nt && !payload.existingTenantId
                        ? {
                              businessName: nt.businessName.trim(),
                              contactName: nt.contactName.trim(),
                              phone: nt.phone.trim(),
                              email: nt.email.trim() || null,
                              category: nt.category,
                              language: nt.language,
                          }
                        : null,
            });
        }

        // Update shop status
        shop.status = 'due_soon';
        shop.tenantId = tenantId;
        shop.leaseId = leaseId;
        shop.monthlyRent = Number(payload.monthlyRent);

        // Create initial invoice: the months the tenant pays before entering
        const months = Math.max(
            1,
            Math.round(Number(payload.monthsUpfront ?? shop.minMonths ?? 1)),
        );
        const invNum = `INV-2026-${state.invoiceSequence++}`;
        const newInvoice: Invoice = {
            id: `inv-${Date.now()}-${shop.id}`,
            invoiceNumber: invNum,
            leaseId,
            shopId: shop.id,
            shopCode: shop.code,
            complexId: shop.complexId,
            complexName: shop.complexName,
            tenantId,
            periodLabel: 'December 2026 Rent (Initial)',
            dueDate: '2026-12-20',
            amountDue: Number(payload.monthlyRent) * months + Number(payload.securityDeposit || 0),
            amountPaid: 0,
            status: 'Due Soon',
            daysLate: 0,
            createdBy: actingUser.value.name,
            createdAt: TODAY,
            items: [
                {
                    description: `Base Rent — Shop ${shop.code} (${months} month${months === 1 ? '' : 's'} upfront)`,
                    amount: Number(payload.monthlyRent) * months,
                },
                ...(Number(payload.securityDeposit) > 0
                    ? [
                          {
                              description: `Caution deposit — Shop ${shop.code} (refundable)`,
                              amount: Number(payload.securityDeposit),
                          },
                      ]
                    : []),
            ],
        };
        state.invoices.unshift(newInvoice);

        if (payload.silent) return tenantId;

        closeRentShopModal();
        closeShopDrawer();

        pushToast(
            trans('Lease activated for :a', { a: String(shop.code) }),
            trans(':a subscribed at :b/mo. Invoice :c issued.', { a: String(tenantName), b: formatFCFA(newLease.monthlyRent), c: String(invNum) }),
            'indigo',
        );
        return tenantId;
    };

    const recordPayment = (payload: {
        invoiceId: string;
        amount: number;
        paymentMethod: PaymentMethod;
        referenceId: string;
        /** Mobile Money only: number that paid. */
        payerPhone?: string;
        /** Used when one payment is split over several invoices: no receipt modal, no toast. */
        silent?: boolean;
        /** Administrators only: the staff member who received the money. */
        collectorId?: string;
    }): Receipt | null => {
        const invoice = state.invoices.find((i) => i.id === payload.invoiceId);
        if (!invoice) return null;

        const tenant = getTenantById(invoice.tenantId);
        const previousBalance = Math.max(
            0,
            invoice.amountDue - invoice.amountPaid,
        );
        if (previousBalance === 0) {
            if (!payload.silent)
                pushToast('Already paid', trans(':a has no balance left', { a: String(invoice.invoiceNumber) }), 'amber');
            return null;
        }
        const appliedAmount = Math.min(
            previousBalance,
            Math.max(1, Number(payload.amount)),
        );
        invoice.amountPaid += appliedAmount;

        const remainingBalance = Math.max(
            0,
            invoice.amountDue - invoice.amountPaid,
        );

        if (remainingBalance === 0) {
            invoice.status = 'Paid';
            invoice.daysLate = 0;
        } else {
            invoice.status = invoice.daysLate > 0 ? 'Overdue' : 'Partial';
        }

        // Sync shop status
        const shop = state.shops.find((s) => s.id === invoice.shopId);
        if (shop) {
            const shopUnpaid = state.invoices.filter(
                (i) => i.shopId === shop.id && i.amountDue > i.amountPaid,
            );
            if (shopUnpaid.length === 0) {
                shop.status = 'paid';
            } else if (shopUnpaid.some((i) => i.status === 'Overdue')) {
                shop.status = 'overdue';
            } else {
                shop.status = 'due_soon';
            }
        }

        const now = new Date();
        const pad = (n: number) => String(n).padStart(2, '0');
        const paidAt = `2026-12-09 ${pad(now.getHours())}:${pad(now.getMinutes())}`;
        const receiptNumber = `REC-2026-0${state.receiptSequence++}`;

        const newReceipt: Receipt = {
            id: `rec-${Date.now()}`,
            receiptNumber,
            invoiceId: invoice.id,
            invoiceNumber: invoice.invoiceNumber,
            shopCode: invoice.shopCode,
            complexName: invoice.complexName,
            tenantId: invoice.tenantId,
            tenantBusinessName: tenant?.businessName ?? '',
            tenantContactName: tenant?.contactName ?? 'Tenant',
            periodLabel: invoice.periodLabel,
            amountPaid: appliedAmount,
            previousBalance,
            remainingBalance,
            paymentMethod: payload.paymentMethod,
            referenceId:
                payload.referenceId.trim() ||
                `BF-${Math.floor(100000 + Math.random() * 900000)}`,
            payerPhone:
                payload.paymentMethod === 'Mobile Money'
                    ? payload.payerPhone?.trim() || undefined
                    : undefined,
            paidAt,
            issuedById:
                role.value === 'manager'
                    ? (payload.collectorId ?? actingUser.value.id)
                    : undefined,
            issuedBy:
                role.value === 'manager'
                    ? (users.find((u) => u.id === payload.collectorId)?.name ?? actingUser.value.name)
                    : 'BoutikFlow Auto-Clearing',
        };

        state.receipts.unshift(newReceipt);
        persistFinance(`/invoices/${invoice.id}/payments`, {
            amount: appliedAmount,
            paymentMethod: payload.paymentMethod,
            referenceId: newReceipt.referenceId,
            payerPhone: newReceipt.payerPhone,
            collectorId: payload.collectorId,
        });
        if (payload.silent) return newReceipt;
        closePaymentDrawer();
        activeReceiptId.value = newReceipt.id;

        pushToast(
            trans('Payment recorded · :a', { a: String(receiptNumber) }),
            trans(':a received from :b', { a: formatFCFA(appliedAmount), b: String(newReceipt.tenantContactName) }),
            'emerald',
        );

        return newReceipt;
    };

    /** One payment from a tenant, spread over their open invoices, oldest due date first. */
    const recordTenantPayment = (payload: {
        tenantId: string;
        shopId?: string;
        amount: number;
        paymentMethod: PaymentMethod;
        referenceId: string;
        payerPhone?: string;
        collectorId?: string;
    }) => {
        const open = scopedState.invoices.filter(
            (i) =>
                i.tenantId === payload.tenantId &&
                (!payload.shopId || i.shopId === payload.shopId) &&
                i.amountDue > i.amountPaid,
        );
        const plan = allocatePayment(open, Number(payload.amount));
        if (!plan.length) return [];
        const ref =
            payload.referenceId.trim() ||
            `BF-${Math.floor(100000 + Math.random() * 900000)}`;
        const receipts = plan
            .map((p) =>
                recordPayment({
                    invoiceId: p.invoice.id,
                    amount: p.apply,
                    paymentMethod: payload.paymentMethod,
                    referenceId: ref,
                    payerPhone: payload.payerPhone,
                    collectorId: payload.collectorId,
                    silent: true,
                }),
            )
            .filter((r): r is Receipt => !!r);
        const total = receipts.reduce((a, r) => a + r.amountPaid, 0);
        const settled = receipts.filter((r) => r.remainingBalance === 0).length;
        pushToast(
            trans('Payment recorded · :a', { a: formatFCFA(total) }),
            `${receipts[0]?.tenantContactName}${payload.shopId ? ` · ${receipts[0]?.shopCode}` : ''}: ${transChoice('applied to :a invoice, :b fully settled|applied to :a invoices, :b fully settled', receipts.length, { a: String(receipts.length), b: String(settled) })}`,
            'emerald',
        );
        return receipts;
    };

    return {
        role,
        managerTab,
        tenantTab,
        selectedComplex,
        state: scopedState,
        kpis,
        debtorBadgeCount,
        filteredShops,
        filteredLeases,
        filteredInvoices,
        priorityDebtors,
        availableShops,
        activeShopDrawerId,
        activeShopForDrawer,
        activePaymentInvoiceId,
        activeInvoiceForPayment,
        activeReceiptId,
        activeReceiptForModal,
        isAddShopModalOpen,
        editingShopId,
        tenantDetailId,
        leaseDetailId,
        shopDetailId,
        openEditShop,
        updateShop,
        assignShopsToZone,
        isRentShopModalOpen,
        rentShopPreselectedId,
        toasts,
        navFilter,
        currentTenant,
        tenantShops,
        tenantLeases,
        tenantInvoices,
        tenantReceipts,
        tenantBalanceOwed,
        tenantNextUnpaidInvoice,
        getTenantById,
        getLeaseByShopId,
        getLatestInvoiceForShop,
        openShopDrawer,
        closeShopDrawer,
        openPaymentDrawer,
        closePaymentDrawer,
        openReceiptModal,
        closeReceiptModal,
        openRentShopModal,
        closeRentShopModal,
        addShop,
        createLease,
        createInvoice,
        generateInvoices,
        runAutoBilling,
        leasesToBill,
        currentPeriodLabel,
        cycleAmount,
        defaultDueDate,
        recordPayment,
        recordTenantPayment,
        pushToast,
    };
}
