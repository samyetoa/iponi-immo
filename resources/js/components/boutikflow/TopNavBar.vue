<script setup lang="ts">
import {
    Bell,
    CalendarDays,
    KeyRound,
    Plus,
    Receipt,
    Search,
    Wallet,
    X,
} from '@lucide/vue';
import { router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import { actingUser, initialsOf, isZoneManager } from './access';
import { urlFor } from './routing';
import { TODAY, daysBetween, formatDate, shopStatusStyle } from './shared';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const {
    role,
    managerTab,
    tenantTab,
    navFilter,
    state,
    currentTenant,
    tenantNextUnpaidInvoice,
    isAddShopModalOpen,
    openRentShopModal,
    openShopDrawer,
    openPaymentDrawer,
    openReceiptModal,
    getTenantById,
} = useBoutikFlowStore();

const MIN_CHARS = 2;

// ── Page title (left) ───────────────────────────────────────────────
const titles: Record<string, string> = {
    overview: 'Dashboard',
    shops: 'Shops',
    leases: 'Subscriptions',
    billing: 'Invoices',
    receipts: 'Payments',
    reports: 'Reports',
    'rep-collection': 'Rent Collection',
    'rep-aging': 'Arrears Ageing',
    'rep-statement': 'Tenant Statements',
    'rep-commission': 'Commission Report',
    stats: 'Stats',
    commissions: 'Commissions',
    activity: 'Activity Log',
    agenda: 'Agenda',
    settings: 'General Settings',
    'commission-rates': 'Commission Rates',
    'existing-tenants': 'Existing Tenants',
    zones: 'Zones',
    reminders: 'Reminders',
    operations: 'Shop Operations',
    issues: 'Shop Issues',
    collections: 'Collections by Collector',
    profile: 'My Profile',
    roles: 'Users & User Roles',
    tenants: 'Tenants',
    dashboard: 'My Dashboard',
    'my-shops': 'My Subscribed Shops',
    invoices: 'Invoices & Bills',
    subscriptions: 'My Subscriptions',
};
// Follows the page that is on screen (sent by the server), not the sidebar click: the title changes together with the content.
const shownPage = usePage();
const pageTitle = computed(
    () =>
        titles[
            (shownPage.props as { tab?: string }).tab ??
                (role.value === 'manager' ? managerTab.value : tenantTab.value)
        ] ?? 'Dashboard',
);

// ── Search with ghost-text autocomplete ─────────────────────────────
type Hit = {
    key: string;
    title: string;
    sub: string;
    kind: string;
    run: () => void;
};

const searchInput = ref<HTMLInputElement | null>(null);
const searchBox = ref<HTMLElement | null>(null);
const query = ref('');
const searchOpen = ref(false);
const activeIndex = ref(0);

const trimmed = computed(() => query.value.trim());
const meetsMin = computed(() => trimmed.value.length >= MIN_CHARS);
const expanded = computed(() => searchOpen.value || !!query.value);
const dropdownVisible = computed(
    () => searchOpen.value && trimmed.value.length > 0,
);

const hits = computed<Hit[]>(() => {
    const q = trimmed.value.toLowerCase();
    if (q.length < MIN_CHARS) return [];
    const out: Hit[] = [];
    const tenantId = currentTenant.value.id;
    if (role.value === 'manager') {
        for (const s of state.shops) {
            const t = getTenantById(s.tenantId)?.businessName ?? '';
            if (
                s.code.toLowerCase().includes(q) ||
                t.toLowerCase().includes(q)
            ) {
                out.push({
                    key: s.id,
                    title: `Shop ${s.code}`,
                    sub: t || 'Available to rent',
                    kind: shopStatusStyle[s.status].label,
                    run: () => openShopDrawer(s.id),
                });
            }
        }
    }
    for (const i of state.invoices) {
        if (role.value === 'tenant' && i.tenantId !== tenantId) continue;
        if (
            i.invoiceNumber.toLowerCase().includes(q) ||
            i.shopCode.toLowerCase().includes(q)
        ) {
            out.push({
                key: i.id,
                title: i.invoiceNumber,
                sub: `${i.periodLabel} · ${formatFCFA(i.amountDue - i.amountPaid)} due`,
                kind: i.status,
                run: () =>
                    i.amountDue > i.amountPaid
                        ? openPaymentDrawer(i.id)
                        : void 0,
            });
        }
    }
    for (const r of state.receipts) {
        if (role.value === 'tenant' && r.tenantId !== tenantId) continue;
        if (
            r.receiptNumber.toLowerCase().includes(q) ||
            r.tenantBusinessName.toLowerCase().includes(q)
        ) {
            out.push({
                key: r.id,
                title: r.receiptNumber,
                sub: `${r.tenantBusinessName} · ${formatFCFA(r.amountPaid)}`,
                kind: 'Receipt',
                run: () => openReceiptModal(r.id),
            });
        }
    }
    return out.slice(0, 8);
});
watch(hits, () => (activeIndex.value = 0));

const active = computed(() => hits.value[activeIndex.value] ?? null);
const ghostSuffix = computed(() => {
    const t = active.value?.title;
    return searchOpen.value &&
        t &&
        t.toLowerCase().startsWith(query.value.toLowerCase())
        ? t.slice(query.value.length)
        : '';
});

const parts = (text: string) => {
    const q = trimmed.value;
    const idx = q ? text.toLowerCase().indexOf(q.toLowerCase()) : -1;
    if (idx === -1) return [{ text, match: false }];
    return [
        { text: text.slice(0, idx), match: false },
        { text: text.slice(idx, idx + q.length), match: true },
        { text: text.slice(idx + q.length), match: false },
    ].filter((p) => p.text);
};

const closeSearch = () => {
    searchOpen.value = false;
    searchInput.value?.blur();
};
const clearQuery = () => {
    query.value = '';
    searchInput.value?.focus();
};
const pick = (h: Hit | null) => {
    if (!h) return;
    h.run();
    query.value = '';
    closeSearch();
};
const moveActive = (d: number) => {
    if (hits.value.length)
        activeIndex.value =
            (activeIndex.value + d + hits.value.length) % hits.value.length;
};
const acceptGhost = (e: Event) => {
    if (ghostSuffix.value) {
        e.preventDefault();
        query.value = active.value!.title;
    }
};
const openSearch = async () => {
    searchOpen.value = true;
    await nextTick();
    searchInput.value?.focus();
};

const onKey = (e: KeyboardEvent) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        openSearch();
    }
};
const onDocDown = (e: MouseEvent) => {
    const t = e.target as Node;
    if (searchOpen.value && searchBox.value && !searchBox.value.contains(t))
        searchOpen.value = false;
};
onMounted(() => {
    window.addEventListener('keydown', onKey);
    document.addEventListener('mousedown', onDocDown);
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    document.removeEventListener('mousedown', onDocDown);
});

// ── Quick actions ───────────────────────────────────────────────────
const quickOpen = ref(false);
const overdueCount = computed(
    () =>
        state.invoices.filter(
            (i) =>
                i.amountDue > i.amountPaid &&
                (i.status === 'Overdue' || i.status === 'Partial'),
        ).length,
);
const agendaCount = computed(
    () =>
        state.invoices.filter(
            (i) =>
                i.amountDue > i.amountPaid &&
                daysBetween(TODAY, i.dueDate) >= 0 &&
                daysBetween(TODAY, i.dueDate) <= 7,
        ).length,
);
const goBilling = (filter?: string) => {
    if (role.value === 'manager') {
        managerTab.value = 'billing';
        navFilter.value = filter
            ? { tab: 'billing', value: filter, n: Date.now() }
            : null;
    } else tenantTab.value = 'invoices';
};
const goReceipts = () =>
    role.value === 'manager'
        ? (managerTab.value = 'receipts')
        : (tenantTab.value = 'receipts');
const goIssues = () =>
    role.value === 'manager'
        ? (managerTab.value = 'issues')
        : (tenantTab.value = 'issues');
const goAgenda = () => {
    if (role.value === 'manager') managerTab.value = 'agenda';
};
// The page buttons are real links (address on hover, Ctrl/middle-click opens a new tab); a plain click stays in the app.
const hrefTo = (tab: string) => urlFor(role.value, tab);
const follow = (e: MouseEvent, go: () => void) => {
    if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button !== 0) return;
    e.preventDefault();
    go();
};
const goProfile = () =>
    role.value === 'manager'
        ? (managerTab.value = 'profile')
        : (tenantTab.value = 'profile');
const goBell = () => (notifOpen.value = !notifOpen.value);

// ── Notifications (derived from invoices & receipts) ────────────────
type Notif = {
    id: string;
    title: string;
    detail: string;
    at: string;
    tone: string;
    run: () => void;
    serverRead?: boolean;
};
const notifOpen = ref(false);
const read = reactive(new Set<string>());

// In-app notifications stored by the server (invoices, reminders, payments, subscriptions).
type DbNotif = { id: string; kind: string; title: string; detail: string; tone: 'red' | 'orange' | 'green'; read: boolean; at: string };
const page = usePage();
const dbNotifs = computed(() => (page.props.dbNotifications as { unread: number; items: DbNotif[] } | null)?.items ?? []);
const TONE_CLASS = { red: 'bg-rose-50 text-rose-600', orange: 'bg-amber-50 text-amber-600', green: 'bg-emerald-50 text-emerald-600' } as const;
const isRead = (n: Notif) => read.has(n.id) || !!n.serverRead;
const notifs = computed<Notif[]>(() => {
    const mine = (tid: string) =>
        role.value === 'manager' || tid === currentTenant.value.id;
    const out: Notif[] = [];
    state.invoices
        .filter(
            (i) =>
                mine(i.tenantId) &&
                i.amountDue > i.amountPaid &&
                (i.status === 'Overdue' || daysBetween(TODAY, i.dueDate) <= 7),
        )
        .forEach((i) =>
            out.push({
                id: `inv-${i.id}`,
                title:
                    i.status === 'Overdue'
                        ? trans(':a is :b days overdue', { a: i.invoiceNumber, b: String(i.daysLate) })
                        : trans(':a due soon', { a: i.invoiceNumber }),
                detail: `${role.value === 'manager' ? getTenantById(i.tenantId)?.businessName + ' · ' : ''}${trans('Shop :a', { a: i.shopCode })} · ${formatFCFA(i.amountDue - i.amountPaid)}`,
                at: i.dueDate,
                tone:
                    i.status === 'Overdue'
                        ? 'bg-rose-50 text-rose-600'
                        : 'bg-amber-50 text-amber-600',
                run: () => openPaymentDrawer(i.id),
            }),
        );
    state.receipts
        .filter((r) => mine(r.tenantId))
        .slice(0, 3)
        .forEach((r) =>
            out.push({
                id: `rec-${r.id}`,
                title: trans('Payment received · :receipt', { receipt: r.receiptNumber }),
                detail: `${r.tenantBusinessName} · ${formatFCFA(r.amountPaid)}`,
                at: r.paidAt,
                tone: 'bg-emerald-50 text-emerald-600',
                run: () => openReceiptModal(r.id),
            }),
        );
    dbNotifs.value.forEach((n) =>
        out.push({
            id: `db-${n.id}`,
            title: n.title,
            detail: n.detail,
            at: n.at.slice(0, 10),
            tone: TONE_CLASS[n.tone] ?? TONE_CLASS.green,
            serverRead: n.read,
            run: () => {
                if (!n.read) router.post(`/notifications/${n.id}/read`, {}, { preserveScroll: true, preserveState: true });
                if (n.kind === 'payment') goReceipts();
                else if (n.kind === 'issue') goIssues();
                else goBilling();
            },
        }),
    );
    return out.sort((a, b) => (a.at < b.at ? 1 : -1));
});
const unread = computed(
    () => notifs.value.filter((n) => !isRead(n)).length,
);
const openNotif = (n: Notif) => {
    read.add(n.id);
    notifOpen.value = false;
    n.run();
};
const markAll = () => {
    notifs.value.forEach((n) => read.add(n.id));
    if (dbNotifs.value.some((n) => !n.read)) router.post('/notifications/read-all', {}, { preserveScroll: true, preserveState: true });
};
const ago = (iso: string) => {
    const d = daysBetween(iso, TODAY);
    return d <= 0 ? trans('today') : d === 1 ? trans('yesterday') : trans(':a days ago', { a: String(d) });
};

const iconBtn =
    'relative grid h-9 w-9 place-items-center rounded-full text-slate-600 transition-colors hover:bg-slate-900/[0.06] active:scale-95';
const countBadge =
    'absolute -top-1 -right-1 grid h-4 min-w-4 place-items-center rounded-full border-2 border-bf-canvas bg-[#FF3B30] px-1 text-[9px] leading-none font-semibold text-white tabular-nums';
</script>

<template>
    <header
        class="sticky top-0 z-20 shrink-0 bg-bf-canvas/70 backdrop-blur-xl backdrop-saturate-150"
    >
        <div class="flex h-14 items-center justify-between gap-2 px-5">
            <h1
                class="min-w-0 flex-1 truncate text-[18px] font-semibold tracking-[-0.015em] text-slate-900"
            >
                {{ trans(pageTitle) }}
            </h1>
            <LanguageSwitcher />

            <div class="-mr-1.5 flex shrink-0 items-center justify-end gap-0.5">
                <!-- Expandable search -->
                <div ref="searchBox" class="relative mr-1">
                    <label
                        class="group flex h-9 items-center overflow-hidden text-[13.5px] transition-[width,background-color,border-color,box-shadow] duration-200"
                        :title="$t('Search (Ctrl K)')"
                        :class="
                            expanded
                                ? 'w-[270px] cursor-text gap-2.5 rounded-xl border border-slate-200 bg-slate-900/[0.04] px-3.5 text-slate-500 focus-within:border-bf-accent focus-within:shadow-[0_0_0_3px_rgba(0,113,227,0.12)] hover:border-slate-300 xl:w-[330px]'
                                : 'w-9 cursor-pointer justify-center rounded-full border border-transparent text-slate-600 hover:bg-slate-900/[0.06]'
                        "
                    >
                        <Search
                            class="h-[18px] w-[18px] shrink-0 transition-colors group-focus-within:text-bf-accent"
                        />
                        <div
                            class="relative flex min-w-0 items-center overflow-hidden"
                            :class="expanded ? 'flex-1' : 'w-0 flex-none'"
                        >
                            <span
                                v-if="ghostSuffix"
                                aria-hidden="true"
                                class="pointer-events-none absolute inset-0 flex items-center text-[13px] whitespace-pre"
                            >
                                <span class="invisible">{{ query }}</span
                                ><span class="truncate text-slate-400/80">{{
                                    ghostSuffix
                                }}</span>
                            </span>
                            <input
                                ref="searchInput"
                                v-model="query"
                                type="text"
                                autocomplete="off"
                                spellcheck="false"
                                role="combobox"
                                :aria-expanded="dropdownVisible"
                                :placeholder="
                                    role === 'manager'
                                        ? 'Search shops, tenants, invoices…'
                                        : 'Search my invoices & receipts…'
                                "
                                class="relative z-10 min-w-0 flex-1 bg-transparent text-[13px] text-slate-900 placeholder:text-slate-500 focus:outline-none"
                                @focus="searchOpen = true"
                                @keydown.down.prevent="moveActive(1)"
                                @keydown.up.prevent="moveActive(-1)"
                                @keydown.tab="acceptGhost"
                                @keydown.enter.prevent="pick(active)"
                                @keydown.esc="closeSearch"
                            />
                        </div>
                        <button
                            v-if="query"
                            type="button"
                            class="rounded p-0.5 text-slate-400 hover:text-slate-600"
                            :aria-label="$t('Clear search')"
                            @click.prevent="clearQuery"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                        <kbd
                            v-else-if="expanded"
                            class="shrink-0 rounded-md border border-slate-200 px-1.5 py-0.5 font-sans text-[10px] group-focus-within:hidden"
                            >{{ $t('Ctrl K') }}</kbd
                        >
                    </label>

                    <Transition name="bf-fade">
                        <div
                            v-if="dropdownVisible"
                            role="listbox"
                            class="absolute top-full right-0 z-50 mt-2 w-[340px] overflow-hidden rounded-2xl border border-slate-100 bg-bf-surface shadow-xl sm:w-[410px]"
                        >
                            <div
                                v-if="!meetsMin"
                                class="px-4 py-3 text-[12px] text-slate-500"
                            >
                                {{
                                    $t('Type :a more character to search…', {
                                        a: String(MIN_CHARS - trimmed.length),
                                    })
                                }}
                            </div>
                            <template v-else>
                                <div
                                    class="flex items-center justify-between border-b border-slate-100 px-3.5 py-2 text-[11px] font-medium tracking-[0.06em] text-slate-400 uppercase"
                                >
                                    <span>{{ $t('Suggestions') }}</span
                                    ><span class="tabular-nums">{{
                                        hits.length
                                    }}</span>
                                </div>
                                <ul
                                    v-if="hits.length"
                                    class="max-h-80 divide-y divide-slate-50 overflow-y-auto p-1.5"
                                >
                                    <li v-for="(h, idx) in hits" :key="h.key">
                                        <button
                                            type="button"
                                            role="option"
                                            :aria-selected="idx === activeIndex"
                                            class="flex w-full items-center justify-between gap-3 rounded-xl px-2.5 py-2 text-left transition-colors"
                                            :class="
                                                idx === activeIndex
                                                    ? 'bg-blue-50'
                                                    : 'hover:bg-slate-50'
                                            "
                                            @mouseenter="activeIndex = idx"
                                            @mousedown.prevent="pick(h)"
                                        >
                                            <div class="min-w-0">
                                                <p
                                                    class="truncate text-[13px] font-medium text-slate-900 tabular-nums"
                                                >
                                                    <template
                                                        v-for="(p, pi) in parts(
                                                            h.title,
                                                        )"
                                                        :key="pi"
                                                        ><mark
                                                            v-if="p.match"
                                                            class="rounded-xs bg-blue-100 px-0.5 font-semibold text-bf-accent"
                                                            >{{ p.text }}</mark
                                                        ><template v-else>{{
                                                            p.text
                                                        }}</template></template
                                                    >
                                                </p>
                                                <p
                                                    class="truncate text-[11.5px] text-slate-400"
                                                >
                                                    {{ h.sub }}
                                                </p>
                                            </div>
                                            <span
                                                class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600"
                                                >{{ h.kind }}</span
                                            >
                                        </button>
                                    </li>
                                </ul>
                                <div v-else class="px-4 py-7 text-center">
                                    <p
                                        class="text-[13px] font-medium text-slate-800"
                                    >
                                        {{
                                            $t('No results for “:a”', {
                                                a: String(trimmed),
                                            })
                                        }}
                                    </p>
                                    <p
                                        class="mt-0.5 text-[11.5px] text-slate-400"
                                    >
                                        {{
                                            $t(
                                                'Try a shop code, tenant, invoice or receipt number.',
                                            )
                                        }}
                                    </p>
                                </div>
                                <div
                                    class="border-t border-slate-100 bg-slate-50/60 px-3.5 py-2 text-[11px] text-slate-400"
                                >
                                    {{ ghostSuffix ? $t('Tab complete · ') : ''
                                    }}{{ $t('↑↓ navigate · Enter open') }}
                                </div>
                            </template>
                        </div>
                    </Transition>
                </div>

                <!-- Quick actions -->
                <div
                    class="mx-1 flex items-center gap-0.5 border-x border-slate-200 px-2"
                >
                    <div class="relative">
                        <button
                            type="button"
                            :class="iconBtn"
                            :title="$t('Quick Create')"
                            :aria-label="$t('Quick Create')"
                            @click="quickOpen = !quickOpen"
                        >
                            <Plus class="h-[18px] w-[18px]" />
                        </button>
                        <div
                            v-if="quickOpen"
                            class="fixed inset-0 z-40"
                            @click="quickOpen = false"
                        />
                        <Transition name="bf-fade">
                            <div
                                v-if="quickOpen"
                                class="absolute top-full right-0 z-50 mt-2 w-60 overflow-hidden rounded-2xl border border-slate-100 bg-bf-surface p-1.5 shadow-xl"
                            >
                                <template v-if="role === 'manager'">
                                    <button
                                        v-if="!isZoneManager"
                                        class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-left text-[13px] font-medium hover:bg-slate-50"
                                        @click="
                                            quickOpen = false;
                                            isAddShopModalOpen = true;
                                        "
                                    >
                                        <Plus
                                            class="h-4 w-4 text-bf-accent"
                                        />{{ $t('Add New Shop') }}
                                    </button>
                                    <button
                                        class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-left text-[13px] font-medium hover:bg-slate-50"
                                        @click="
                                            quickOpen = false;
                                            openRentShopModal();
                                        "
                                    >
                                        <KeyRound
                                            class="h-4 w-4 text-[#5856D6]"
                                        />{{ $t('Rent Shop (New Lease)') }}
                                    </button>
                                    <button
                                        class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-left text-[13px] font-medium hover:bg-slate-50"
                                        @click="
                                            quickOpen = false;
                                            goBilling('Overdue');
                                        "
                                    >
                                        <Wallet
                                            class="h-4 w-4 text-[#FF9500]"
                                        />{{ $t('Record Payment') }}
                                    </button>
                                </template>
                                <button
                                    v-else-if="tenantNextUnpaidInvoice"
                                    class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-left text-[13px] font-medium hover:bg-slate-50"
                                    @click="
                                        quickOpen = false;
                                        openPaymentDrawer(
                                            tenantNextUnpaidInvoice.id,
                                        );
                                    "
                                >
                                    <Wallet class="h-4 w-4 text-[#FF9500]" />{{
                                        $t('Pay next bill')
                                    }}
                                </button>
                                <p
                                    v-else
                                    class="px-3 py-2 text-[13px] text-slate-500"
                                >
                                    {{ $t('Nothing to pay right now 🎉') }}
                                </p>
                            </div>
                        </Transition>
                    </div>
                    <a
                        v-if="role === 'manager'"
                        :href="hrefTo('agenda')"
                        :class="iconBtn"
                        :title="$t('Agenda')"
                        @click="follow($event, goAgenda)"
                    >
                        <CalendarDays class="h-[18px] w-[18px]" /><span
                            v-if="agendaCount"
                            :class="countBadge"
                            class="!bg-[#FF9500]"
                            >{{ agendaCount }}</span
                        >
                    </a>
                    <a
                        :href="hrefTo(role === 'manager' ? 'billing' : 'invoices')"
                        :class="iconBtn"
                        :title="
                            role === 'manager'
                                ? 'Billing & Debtors'
                                : 'Invoices & Bills'
                        "
                        @click="follow($event, () => goBilling())"
                    >
                        <Wallet class="h-[18px] w-[18px]" /><span
                            v-if="role === 'manager' && overdueCount"
                            :class="countBadge"
                            >{{ overdueCount > 9 ? '9+' : overdueCount }}</span
                        >
                    </a>
                    <a
                        :href="hrefTo('receipts')"
                        :class="iconBtn"
                        :title="$t('Receipts')"
                        @click="follow($event, goReceipts)"
                    >
                        <Receipt class="h-[18px] w-[18px]" />
                    </a>
                </div>

                <!-- Notifications -->
                <div class="relative">
                    <button
                        type="button"
                        :class="iconBtn"
                        :title="$t('Notifications')"
                        :aria-label="`Notifications, ${unread} new`"
                        :aria-expanded="notifOpen"
                        @click="goBell"
                    >
                        <Bell class="h-[18px] w-[18px]" /><span
                            v-if="unread"
                            :class="countBadge"
                            >{{ unread > 9 ? '9+' : unread }}</span
                        >
                    </button>
                    <div
                        v-if="notifOpen"
                        class="fixed inset-0 z-40"
                        @click="notifOpen = false"
                    />
                    <Transition name="bf-fade">
                        <div
                            v-if="notifOpen"
                            role="dialog"
                            :aria-label="$t('Notifications')"
                            class="absolute top-full right-0 z-50 mt-2 w-[360px] overflow-hidden rounded-2xl border border-slate-100 bg-bf-surface shadow-xl"
                        >
                            <div
                                class="flex items-center justify-between border-b border-slate-100 px-4 py-3"
                            >
                                <p
                                    class="text-[14px] font-semibold text-slate-900"
                                >
                                    {{ $t('Notifications') }}
                                </p>
                                <button
                                    v-if="unread"
                                    class="text-[12px] font-medium text-bf-accent hover:underline"
                                    @click="markAll"
                                >
                                    {{ $t('Mark all as read') }}
                                </button>
                            </div>
                            <ul class="max-h-[420px] overflow-y-auto py-1">
                                <li
                                    v-if="!notifs.length"
                                    class="px-4 py-10 text-center"
                                >
                                    <p
                                        class="text-[13px] font-medium text-slate-700"
                                    >
                                        {{ $t("You're all caught up") }}
                                    </p>
                                </li>
                                <li v-for="n in notifs" :key="n.id">
                                    <button
                                        class="flex w-full items-start gap-3 px-4 py-3 text-left transition-colors hover:bg-slate-50"
                                        @click="openNotif(n)"
                                    >
                                        <span
                                            class="mt-0.5 grid size-8 shrink-0 place-items-center rounded-full"
                                            :class="n.tone"
                                            ><Bell class="size-4"
                                        /></span>
                                        <span class="min-w-0 flex-1">
                                            <span
                                                class="block text-[13px] leading-snug"
                                                :class="
                                                    isRead(n)
                                                        ? 'text-slate-600'
                                                        : 'font-medium text-slate-900'
                                                "
                                                >{{ n.title }}</span
                                            >
                                            <span
                                                class="mt-0.5 block truncate text-[12px] text-slate-500"
                                                >{{ n.detail }}</span
                                            >
                                            <span
                                                class="mt-0.5 block text-[11px] text-slate-400 tabular-nums"
                                                >{{ formatDate(n.at) }} ·
                                                {{ ago(n.at) }}</span
                                            >
                                        </span>
                                        <span
                                            v-if="!isRead(n)"
                                            class="mt-2 size-2 shrink-0 rounded-full bg-bf-accent"
                                            :aria-label="$t('Unread')"
                                        />
                                    </button>
                                </li>
                            </ul>
                        </div>
                    </Transition>
                </div>

                <!-- Signed-in user -->
                <a
                    :href="hrefTo('profile')"
                    class="ml-1 grid h-8 w-8 place-items-center rounded-full bg-gradient-to-br from-bf-accent to-[#5856D6] text-[11px] font-bold text-white transition active:scale-95"
                    :title="
                        role === 'manager'
                            ? 'My Profile'
                            : currentTenant.businessName
                    "
                    @click="follow($event, goProfile)"
                >
                    {{
                        role === 'manager'
                            ? initialsOf(actingUser.name)
                            : currentTenant.avatarInitials
                    }}
                </a>
            </div>
        </div>
    </header>
</template>
