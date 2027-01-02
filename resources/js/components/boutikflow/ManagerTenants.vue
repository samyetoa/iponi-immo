<script setup lang="ts">
import { tr } from '@/lib/locale';
import { trans } from 'laravel-vue-i18n';
import BulkDeleteButton from './BulkDeleteButton.vue';
import RowDeleteButton from './RowDeleteButton.vue';
import { dateLocale } from '@/lib/dateLocale';
import {
    Banknote,
    ArrowRight,
    LogIn,
    Monitor,
    Smartphone,
    ShieldAlert,
    ChevronDown,
    ChevronRight,
    FileText,
    Handshake,
    Download,
    Mail,
    Pencil,
    Phone,
    Search,
    Store,
    Tag,
} from '@lucide/vue';
import type { ApexOptions } from 'apexcharts';
import { computed, ref, watch } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import { C, baseOptions } from './chartTheme';
import EditTenantModal from './EditTenantModal.vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import InvoiceList from './InvoiceList.vue';
import PaymentsList from './PaymentsList.vue';
import PaginationComponent from './PaginationComponent.vue';
import {
    TODAY,
    btnGhost,
    btnPrimary,
    card,
    formatDate, formatStart,
    inputCls,
    invoiceBadge,
    leaseProgress,
    shopStatusStyle,
} from './shared';
import StatStrip from './StatStrip.vue';
import { sendStatement } from './staffActions';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const {
    navFilter,
    tenantDetailId,
    shopDetailId,
    managerTab,
    state,
    openPaymentDrawer,
    openReceiptModal,
    openRentShopModal,
    openShopDrawer,
    pushToast,
} = useBoutikFlowStore();

const editId = ref<string | null>(null);

// Sidebar "Tenants" always returns to the list
watch(navFilter, (n) => {
    if (n?.tab === 'tenants') tenantDetailId.value = null;
});

// ── Per-tenant figures ──
const figures = (id: string) => {
    const inv = state.invoices.filter((i) => i.tenantId === id);
    const billed = inv.reduce((a, i) => a + i.amountDue, 0);
    const paid = inv.reduce((a, i) => a + i.amountPaid, 0);
    const shops = state.shops.filter((s) => s.tenantId === id);
    return {
        billed,
        paid,
        balance: billed - paid,
        pct: billed ? Math.round((paid / billed) * 100) : 0,
        shops,
    };
};

// ═════════ LIST ═════════
/** Open a shop's full detail page (Shops page). */
const openShopPage = (id: string) => {
    shopDetailId.value = id;
    tenantDetailId.value = null;
    managerTab.value = 'shops';
};

const TABS = [
    ['All', 'All'],
    ['Arrears', 'In arrears'],
    ['Settled', 'Settled'],
] as const;
type Tab = (typeof TABS)[number][0];
const tab = ref<Tab>('All');
const q = ref('');
const page = ref(1);
const PER = 8;
const showFilters = ref(false);
const categoryF = ref('');
const shopsF = ref('');
const categories = computed(() =>
    [...new Set(state.tenants.map((t) => t.category))].sort(),
);
const activeFilterCount = computed(
    () => [categoryF.value, shopsF.value].filter(Boolean).length,
);

const inTab = (id: string, t: Tab) =>
    t === 'All' ||
    (t === 'Arrears' ? figures(id).balance > 0 : figures(id).balance <= 0);
const tabCount = (t: Tab) => state.tenants.filter((x) => inTab(x.id, t)).length;
const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return state.tenants.filter((t) => {
        const f = figures(t.id);
        return (
            inTab(t.id, tab.value) &&
            (!categoryF.value || t.category === categoryF.value) &&
            (!shopsF.value ||
                (shopsF.value === 'with'
                    ? f.shops.length > 0
                    : f.shops.length === 0)) &&
            (!s ||
                `${t.contactName} ${t.businessName} ${t.email} ${t.phone}`
                    .toLowerCase()
                    .includes(s))
        );
    });
});
const pages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / PER)),
);
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
watch([tab, q, categoryF, shopsF], () => {
    page.value = 1;
});
const resetFilters = () => {
    categoryF.value = shopsF.value = '';
    q.value = '';
    tab.value = 'All';
};

const totalBalance = computed(() =>
    state.tenants.reduce((a, t) => a + Math.max(0, figures(t.id).balance), 0),
);
const totalPaid = computed(() =>
    state.tenants.reduce((a, t) => a + figures(t.id).paid, 0),
);

const selected = ref<Set<string>>(new Set());
const allIds = computed(() => filtered.value.map((t) => t.id));
const isAll = computed(
    () =>
        allIds.value.length > 0 &&
        allIds.value.every((i) => selected.value.has(i)),
);
const toggleSel = (id: string) => {
    const n = new Set(selected.value);
    n.has(id) ? n.delete(id) : n.add(id);
    selected.value = n;
};
const toggleAll = () => {
    selected.value = isAll.value ? new Set() : new Set(allIds.value);
};

const exportCsv = (only = false) => {
    const src =
        only === true
            ? state.tenants.filter((t) => selected.value.has(t.id))
            : filtered.value;
    const csv = [
        [
            'Tenant',
            'Phone',
            'Email',
            'Category',
            'Since',
            'Balance',
            'Company',
        ],
        ...src.map((t) => [
            t.contactName,
            t.phone,
            t.email,
            t.category,
            t.joinedDate,
            figures(t.id).balance,
            t.businessName,
        ]),
    ]
        .map((r) => r.map((c) => `"${tr(c)}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = 'boutikflow-tenants.csv';
    a.click();
    pushToast('Tenants exported', 'boutikflow-tenants.csv', 'indigo');
};

// ═════════ DETAIL ═════════
const tenant = computed(
    () => state.tenants.find((t) => t.id === tenantDetailId.value) ?? null,
);
const fig = computed(() => (tenant.value ? figures(tenant.value.id) : null));
const DTABS = [
    ['overview', 'Activity'],
    ['shops', 'Shops'],
    ['invoices', 'Debts'],
    ['receipts', 'Payments'],
    ['logins', 'Login log'],
] as const;
const dtab = ref<(typeof DTABS)[number][0]>('overview');
watch(tenantDetailId, () => {
    dtab.value = 'overview';
});
const tInvoices = computed(() =>
    state.invoices.filter((i) => i.tenantId === tenant.value?.id),
);
const tReceipts = computed(() =>
    state.receipts.filter((r) => r.tenantId === tenant.value?.id),
);
const tLeases = computed(() =>
    state.leases.filter((l) => l.tenantId === tenant.value?.id),
);
const unpaidInvoices = computed(() =>
    tInvoices.value
        .filter((i) => i.amountDue > i.amountPaid)
        .sort((a, b) => a.dueDate.localeCompare(b.dueDate)),
);
const openCount = computed(() => unpaidInvoices.value.length);
const dcount = (k: string) =>
    k === 'overview'
        ? timeline.value.length
        : k === 'shops'
          ? fig.value?.shops.length
          : k === 'invoices'
            ? openCount.value
            : k === 'logins'
              ? loginLog.value.length
              : tReceipts.value.length;
const loginLog = computed(() =>
    (tenant.value?.logins ?? []).map((l) => {
        const d = new Date(l.at);
        const p = (n: number) => String(n).padStart(2, '0');
        return {
            at: `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`,
            time: `${p(d.getHours())}:${p(d.getMinutes())}`,
            device: l.device,
            kind: l.mobile ? 'mobile' : 'desktop',
            ip: l.ip,
        };
    }),
);
const timeline = computed(() => {
    const ev: { at: string; text: string; color: string; icon: unknown }[] = [];
    tReceipts.value.forEach((r) =>
        ev.push({
            at: r.paidAt,
            text: trans('Paid :a · :b', { a: formatFCFA(r.amountPaid), b: String(r.receiptNumber) }),
            color: '#34C759',
            icon: Banknote,
        }),
    );
    tLeases.value.filter((l) => !l.startUnknown).forEach((l) =>
        ev.push({
            at: l.startDate,
            text: trans('Lease started on :a', { a: String(l.shopCode) }),
            color: '#5856D6',
            icon: Handshake,
        }),
    );
    tInvoices.value.forEach((i) =>
        ev.push({
            at: i.dueDate,
            text: `${i.invoiceNumber} ${i.status === 'Overdue' ? 'overdue' : 'issued'} · ${formatFCFA(i.amountDue)}`,
            color: i.status === 'Overdue' ? '#FF3B30' : '#FF9500',
            icon: FileText,
        }),
    );
    return ev.sort((a, b) => (a.at < b.at ? 1 : -1)).slice(0, 12);
});
const timelineGroups = computed(() => {
    const g: { label: string; items: typeof timeline.value }[] = [];
    for (const e of timeline.value) {
        const label = new Date(e.at).toLocaleDateString(dateLocale(), {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        });
        const last = g[g.length - 1];
        last?.label === label
            ? last.items.push(e)
            : g.push({ label, items: [e] });
    }
    return g;
});
const openInvoices = computed(() =>
    tInvoices.value.filter((i) => i.amountDue > i.amountPaid).slice(0, 4),
);
const monthKeys = computed(() => {
    const [y, m] = TODAY.split('-').map(Number);
    return Array.from({ length: 6 }, (_, i) => {
        const d = new Date(y, m - 1 - (5 - i), 1);
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    });
});
const monthSeries = computed(() =>
    monthKeys.value.map((k) =>
        tReceipts.value
            .filter((r) => r.paidAt.slice(0, 7) === k)
            .reduce((a, r) => a + r.amountPaid, 0),
    ),
);
const payChartOptions = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'bar', height: 120 },
        plotOptions: {
            bar: {
                borderRadius: 4,
                borderRadiusApplication: 'end',
                columnWidth: '58%',
                distributed: true,
            },
        },
        colors: monthSeries.value.map((_, i) =>
            i === monthSeries.value.length - 1 ? C.accent : '#bfdbfe',
        ),
        legend: { show: false },
        xaxis: {
            categories: monthKeys.value.map((k) => k.slice(5)),
            labels: { show: false },
            axisBorder: { show: false },
            axisTicks: { show: false },
            tooltip: { enabled: false },
        },
        yaxis: { show: false, min: 0 },
        grid: {
            show: false,
            padding: { top: 4, right: 0, bottom: 0, left: 0 },
        },
        tooltip: { y: { formatter: (v: number) => formatFCFA(v) } },
    }),
);
</script>

<template>
    <!-- ═════════ DETAIL PAGE ═════════ -->
    <div v-if="tenant && fig" class="space-y-6">
        <!-- Header -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav
                :aria-label="$t('Breadcrumb')"
                class="flex min-w-0 items-center gap-2 text-[15px]"
            >
                <button
                    class="text-slate-500 transition hover:text-slate-900"
                    @click="tenantDetailId = null"
                >
                    {{ $t('Tenants') }}
                </button>
                <ChevronRight class="h-4 w-4 shrink-0 text-slate-300" />
                <span class="truncate font-semibold text-slate-900">{{
                    tenant.contactName
                }}</span>
            </nav>
            <div class="flex flex-wrap gap-2">
                <button
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="sendStatement(tenant.id)"
                >
                    <Mail class="h-4 w-4" />{{ $t('Send statement') }}
                </button>
                <button
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="editId = tenant.id"
                >
                    <Pencil class="h-4 w-4" />{{ $t('Edit') }}
                </button>
            </div>
        </div>

        <!-- Identity hero -->
        <section class="flex flex-wrap items-center gap-5 pt-1">
            <div class="relative shrink-0">
                <AvatarInitialsComponent
                    :name="tenant.contactName"
                    size="xl"
                    variant="solid"
                />
                <span
                    class="absolute right-0.5 bottom-0.5 h-3.5 w-3.5 rounded-full border-2 border-white"
                    :class="fig.balance > 0 ? 'bg-rose-500' : 'bg-emerald-500'"
                />
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1
                        class="text-[24px] leading-tight font-semibold tracking-[-0.02em] text-slate-900"
                    >
                        {{ tenant.contactName }}
                    </h1>
                    <span
                        class="inline-flex h-6 items-center gap-1.5 rounded-full bg-slate-100 px-2.5 text-[12px] font-medium text-slate-700"
                        ><Tag class="h-3 w-3" />{{ $tr(tenant.category) }}</span
                    >
                    <span
                        class="inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-medium"
                        :class="
                            fig.balance > 0
                                ? 'bg-rose-50 text-rose-700'
                                : 'bg-emerald-50 text-emerald-700'
                        "
                        ><i
                            class="h-1.5 w-1.5 rounded-full"
                            :class="
                                fig.balance > 0
                                    ? 'bg-rose-500'
                                    : 'bg-emerald-500'
                            "
                        />{{
                            fig.balance > 0 ? $t('In arrears') : $t('Settled')
                        }}</span
                    >
                </div>
                <p
                    class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-slate-500"
                >
                    <span v-if="tenant.businessName">{{ tenant.businessName }}</span>
                    <a
                        :href="`mailto:${tenant.email}`"
                        class="text-bf-accent hover:underline"
                        >{{ tenant.email }}</a
                    >
                    <span>{{ tenant.phone }}</span>
                    <span>{{
                        tenant.joinedUnknown ? $t('Before Iponi Immo') : $t('Customer since :a', { a: String(formatDate(tenant.joinedDate)) })
                    }}</span>
                </p>
            </div>
        </section>

        <!-- Key facts strip -->
        <dl
            class="grid grid-cols-2 border-y border-slate-200/70 lg:grid-cols-4"
        >
            <div class="py-4 pr-6">
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Outstanding') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold tabular-nums"
                    :class="
                        fig.balance > 0 ? 'text-rose-600' : 'text-emerald-600'
                    "
                >
                    {{ formatFCFA(Math.max(0, fig.balance)) }}
                </dd>
            </div>
            <div class="border-l border-slate-200/70 px-6 py-4">
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Total billed') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                >
                    {{ formatFCFA(fig.billed) }}
                </dd>
            </div>
            <div
                class="border-t border-slate-200/70 py-4 pr-6 lg:border-t-0 lg:border-l lg:px-6"
            >
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Total paid') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-bf-accent tabular-nums"
                >
                    {{ formatFCFA(fig.paid)
                    }}<span
                        class="ml-1.5 text-[12px] font-normal text-slate-400"
                        >{{ fig.pct }}%</span
                    >
                </dd>
            </div>
            <div
                class="border-t border-l border-slate-200/70 px-6 py-4 lg:border-t-0"
            >
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Shops') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                >
                    {{ fig.shops.length }}
                </dd>
            </div>
        </dl>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_310px]">
            <!-- LEFT: tabbed card -->
            <section :class="card" class="min-w-0 self-start overflow-hidden">
                <div
                    role="tablist"
                    class="flex flex-wrap items-center gap-1 border-b border-slate-100 px-3.5"
                >
                    <button
                        v-for="t in DTABS"
                        :key="t[0]"
                        role="tab"
                        class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                        :class="
                            dtab === t[0]
                                ? 'text-slate-900'
                                : 'text-slate-500 hover:text-slate-800'
                        "
                        @click="dtab = t[0]"
                    >
                        {{ $t(t[1]) }}
                        <span
                            class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                            >{{ dcount(t[0]) }}</span
                        >
                        <span
                            v-if="dtab === t[0]"
                            class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                        />
                    </button>
                </div>

                <!-- Activity -->
                <div v-if="dtab === 'overview'" class="px-6 pb-6">
                    <section
                        v-for="g in timelineGroups"
                        :key="g.label"
                        class="pt-5"
                    >
                        <h3
                            class="mb-3 text-[11.5px] font-semibold tracking-[0.06em] text-slate-400 uppercase"
                        >
                            {{ $tr(g.label) }}
                        </h3>
                        <ol>
                            <li
                                v-for="(e, i) in g.items"
                                :key="e.text + e.at"
                                class="relative flex gap-3 pb-3.5 last:pb-0"
                            >
                                <span
                                    v-if="i < g.items.length - 1"
                                    class="absolute top-9 left-4 h-[calc(100%-26px)] w-px bg-slate-200/80"
                                />
                                <span
                                    class="grid h-8 w-8 shrink-0 place-items-center rounded-full"
                                    :style="{
                                        background: e.color + '1f',
                                        color: e.color,
                                    }"
                                    ><component :is="e.icon" class="h-4 w-4"
                                /></span>
                                <div class="min-w-0 flex-1 pt-1.5">
                                    <p
                                        class="text-[13px] font-medium text-slate-800"
                                    >
                                        {{ $t(e.text) }}
                                    </p>
                                </div>
                            </li>
                        </ol>
                    </section>
                    <p
                        v-if="!timeline.length"
                        class="py-16 text-center text-[13px] text-slate-400"
                    >
                        {{ $t('Nothing recorded yet.') }}
                    </p>
                </div>

                <!-- Login log -->
                <div v-else-if="dtab === 'logins'" class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead
                            class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                        >
                            <tr>
                                <th class="p-3.5 pl-6 text-left">
                                    {{ $t('When') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Device') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('IP address') }}
                                </th>

                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="(l, i) in loginLog"
                                :key="i"
                                class="transition hover:bg-slate-50/70"
                            >
                                <td class="p-3.5 pl-6">
                                    <p class="font-semibold">
                                        {{ formatDate(l.at) }}
                                    </p>
                                    <p
                                        class="text-xs text-slate-400 tabular-nums"
                                    >
                                        {{ l.time }}
                                    </p>
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="inline-flex items-center gap-2 text-slate-700"
                                        ><component
                                            :is="
                                                l.kind === 'mobile'
                                                    ? Smartphone
                                                    : Monitor
                                            "
                                            class="h-4 w-4 text-slate-400"
                                        />{{ l.device }}</span
                                    >
                                </td>
                                <td
                                    class="p-3.5 font-mono text-xs text-slate-500"
                                >
                                    {{ l.ip }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Shops -->
                <div v-else-if="dtab === 'shops'" class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead
                            class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                        >
                            <tr>
                                <th class="p-3.5 pl-6 text-left">
                                    {{ $t('Shop') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Lease') }}
                                </th>
                                <th class="p-3.5 text-right">
                                    {{ $t('Rent / mo') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Status') }}
                                </th>
                                <th class="w-14 p-3.5 pr-6" />
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="s in fig.shops"
                                :key="s.id"
                                class="transition hover:bg-slate-50/70"
                            >
                                <td class="p-3.5 pl-6">
                                    <p
                                        class="text-[15px] font-bold tabular-nums"
                                    >
                                        {{ s.code }}
                                    </p>
                                    <p class="text-xs text-slate-400">
                                        {{ s.complexName }} · {{ $tr(s.floor) }}
                                    </p>
                                </td>
                                <td class="p-3.5">
                                    <template
                                        v-for="l in tLeases.filter(
                                            (x) => x.shopCode === s.code,
                                        )"
                                        :key="l.id"
                                        ><div
                                            class="h-1.5 w-28 rounded-full bg-slate-200"
                                        >
                                            <div
                                                class="h-full rounded-full bg-bf-accent"
                                                :style="{
                                                    width:
                                                        leaseProgress(l) + '%',
                                                }"
                                            />
                                        </div>
                                        <p
                                            class="mt-1 text-[11px] text-slate-400"
                                        >
                                            {{
                                                $t('ends :a', {
                                                    a: String(
                                                        formatDate(l.endDate),
                                                    ),
                                                })
                                            }}
                                        </p></template
                                    >
                                </td>
                                <td
                                    class="p-3.5 text-right font-medium tabular-nums"
                                >
                                    {{ formatFCFA(s.monthlyRent) }}
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                        :class="shopStatusStyle[s.status].badge"
                                        >{{
                                            $t(shopStatusStyle[s.status].label)
                                        }}</span
                                    >
                                </td>
                                <td class="p-3.5 pr-6">
                                    <button
                                        class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                        :aria-label="$t('Open shop')"
                                        @click="openShopPage(s.id)"
                                    >
                                        <ArrowRight class="h-4 w-4" />
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="!fig.shops.length">
                                <td
                                    colspan="5"
                                    class="p-10 text-center text-slate-500"
                                >
                                    {{ $t('This tenant has no shops yet.') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Debts: invoices the tenant still owes -->
                <InvoiceList
                    v-else-if="dtab === 'invoices'"
                    :invoices="unpaidInvoices"
                    show-shop
                    :empty="$t('No debts — this tenant has paid everything.')"
                />

                <!-- Payments made -->
                <PaymentsList v-else :receipts="tReceipts" />
            </section>

            <!-- RIGHT: rail -->
            <aside
                class="min-w-0 divide-y divide-slate-200/70 lg:sticky lg:top-0 lg:self-start"
            >
                <section class="pb-5">
                    <div class="mb-2 flex items-baseline justify-between gap-2">
                        <div>
                            <h2
                                class="text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                            >
                                {{ $t('Payments') }}
                            </h2>
                            <p class="mt-0.5 text-[11.5px] text-slate-500">
                                {{ $t('Last 6 months') }}
                            </p>
                        </div>
                        <span
                            class="text-[12.5px] font-semibold text-bf-accent tabular-nums"
                            >{{
                                formatFCFA(
                                    monthSeries.reduce((a, b) => a + b, 0),
                                )
                            }}</span
                        >
                    </div>
                    <VueApexCharts
                        type="bar"
                        height="120"
                        :options="payChartOptions"
                        :series="[{ name: $t('Paid'), data: monthSeries }]"
                    />
                </section>
                <section class="py-5">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2
                            class="text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                        >
                            {{ $t('Open invoices') }}
                            <span class="ml-1 text-slate-500 tabular-nums">{{
                                openCount
                            }}</span>
                        </h2>
                        <button
                            class="text-[12px] font-medium text-bf-accent hover:underline"
                            @click="dtab = 'invoices'"
                        >
                            {{ $t('All →') }}
                        </button>
                    </div>
                    <div
                        v-if="openInvoices.length"
                        class="divide-y divide-slate-200/70"
                    >
                        <button
                            v-for="i in openInvoices"
                            :key="i.id"
                            class="flex w-full items-start justify-between gap-3 py-2.5 text-left first:pt-0 last:pb-0 hover:text-bf-accent"
                            @click="openPaymentDrawer(i.id)"
                        >
                            <div class="min-w-0">
                                <p
                                    class="truncate text-[12.5px] font-medium text-slate-800"
                                >
                                    {{ i.invoiceNumber }}
                                </p>
                                <p class="mt-0.5 text-[11px] text-slate-400">
                                    {{ $tr(i.periodLabel) }} · {{ i.shopCode }}
                                </p>
                            </div>
                            <span
                                class="shrink-0 text-[12px] font-semibold tabular-nums"
                                :class="
                                    i.status === 'Overdue'
                                        ? 'text-rose-600'
                                        : 'text-slate-700'
                                "
                                >{{
                                    formatFCFA(i.amountDue - i.amountPaid)
                                }}</span
                            >
                        </button>
                    </div>
                    <p v-else class="py-1 text-[12.5px] text-slate-500">
                        {{ $t('Nothing left to pay.') }}
                    </p>
                </section>
                <section class="pt-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Rent roll') }}
                    </h2>
                    <dl class="space-y-2 text-[12.5px]">
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Monthly rent') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{
                                    formatFCFA(
                                        fig.shops.reduce(
                                            (a, s) => a + s.monthlyRent,
                                            0,
                                        ),
                                    )
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Active leases') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ tLeases.length }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Receipts') }}</dt>
                            <dd class="font-medium tabular-nums">
                                {{ tReceipts.length }}
                            </dd>
                        </div>
                    </dl>
                    <div class="mt-3 h-1.5 rounded-full bg-slate-200">
                        <div
                            class="h-full rounded-full bg-bf-accent"
                            :style="{ width: fig.pct + '%' }"
                        />
                    </div>
                    <p class="mt-1.5 text-[11px] text-slate-400">
                        {{
                            $t(':a% of billed amount collected', {
                                a: String(fig.pct),
                            })
                        }}
                    </p>
                </section>
            </aside>
        </div>
    </div>

    <!-- ═════════ LIST PAGE ═════════ -->
    <div v-else class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
                >
                    {{ $t('Directory') }}
                </p>
                <h1
                    class="text-[28px] font-semibold tracking-tight text-slate-900"
                >
                    {{ $t('Tenants') }}
                </h1>
                <p class="text-sm text-slate-500">
                    {{ $t('Directory of all shop tenants') }}
                </p>
            </div>
            <div class="flex gap-2">
                <button
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="exportCsv()"
                >
                    <Download class="h-4 w-4" />{{ $t('Export') }}
                </button>
                <button
                    :class="btnPrimary"
                    class="!rounded-xl"
                    @click="openRentShopModal()"
                >
                    {{ $t('Rent a shop') }}
                </button>
            </div>
        </div>

        <StatStrip
            :lead="{
                label: 'Outstanding across tenants',
                value: formatFCFA(totalBalance),
                tone: 'text-rose-600',
            }"
            :items="[
                { label: 'Total tenants', value: state.tenants.length },
                {
                    label: 'In arrears',
                    value: tabCount('Arrears'),
                    tone: 'text-rose-600',
                    onClick: () => (tab = 'Arrears'),
                },
                {
                    label: 'Settled',
                    value: tabCount('Settled'),
                    tone: 'text-emerald-600',
                    onClick: () => (tab = 'Settled'),
                },
                { label: 'Collected to date', value: formatFCFA(totalPaid) },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{ $t('All tenants') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{ $t('Click a tenant to open their page.') }}
                </p>
            </div>
            <div class="relative w-full sm:w-80">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                />
                <input
                    v-model="q"
                    :class="inputCls"
                    class="!pl-9"
                    :placeholder="$t('Name, phone, email…')"
                />
            </div>
        </div>

        <section :class="card" class="w-full overflow-hidden">
            <div
                class="flex flex-wrap items-center gap-1 border-b border-slate-100 px-3.5"
            >
                <button
                    v-for="t in TABS"
                    :key="t[0]"
                    class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                    :class="
                        tab === t[0]
                            ? 'text-slate-900'
                            : 'text-slate-500 hover:text-slate-800'
                    "
                    @click="tab = t[0]"
                >
                    {{ $t(t[1])
                    }}<span
                        class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                        >{{ tabCount(t[0]) }}</span
                    >
                    <span
                        v-if="tab === t[0]"
                        class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                    />
                </button>
                <button
                    type="button"
                    class="ml-auto flex h-8 items-center gap-1.5 px-1 text-[12.5px] font-medium whitespace-nowrap transition"
                    :class="
                        showFilters
                            ? 'text-bf-accent'
                            : 'text-slate-600 hover:text-slate-900'
                    "
                    @click="showFilters = !showFilters"
                >
                    {{ $t('Sort & filter') }}
                    <span
                        v-if="activeFilterCount"
                        class="grid h-[18px] min-w-[18px] place-items-center rounded-full bg-bf-accent px-1 text-[10.5px] font-semibold text-white"
                        >{{ activeFilterCount }}</span
                    >
                    <ChevronDown
                        class="h-4 w-4 transition-transform duration-300"
                        :class="showFilters ? 'rotate-180' : ''"
                    />
                </button>
            </div>

            <Transition name="bf-fade">
                <div
                    v-if="showFilters"
                    class="border-b border-slate-100 bg-slate-50/70 px-6 py-4"
                >
                    <div class="flex flex-wrap items-end gap-x-5 gap-y-4">
                        <div class="w-56">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('Category') }}</label
                            >
                            <div class="relative">
                                <Tag
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><select
                                    v-model="categoryF"
                                    :class="inputCls"
                                    class="!pl-9"
                                >
                                    <option value="">
                                        {{ $t('All categories') }}
                                    </option>
                                    <option
                                        v-for="c in categories"
                                        :key="c"
                                        :value="c"
                                    >
                                        {{ $tr(c) }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div class="w-48">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('Shops') }}</label
                            >
                            <div class="relative">
                                <Store
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><select
                                    v-model="shopsF"
                                    :class="inputCls"
                                    class="!pl-9"
                                >
                                    <option value="">{{ $t('Any') }}</option>
                                    <option value="with">
                                        {{ $t('Has shops') }}
                                    </option>
                                    <option value="none">
                                        {{ $t('No shop') }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <button
                            v-if="activeFilterCount || q || tab !== 'All'"
                            type="button"
                            class="ml-auto h-[38px] rounded-xl px-3 text-[12px] font-medium text-slate-500 transition hover:bg-slate-200/60 hover:text-slate-800"
                            @click="resetFilters"
                        >
                            {{ $t('Reset filters') }}
                        </button>
                    </div>
                </div>
            </Transition>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead
                        class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                    >
                        <tr>
                            <th class="w-12 p-3.5 pl-6">
                                <input
                                    type="checkbox"
                                    class="bf-check"
                                    :checked="isAll"
                                    :indeterminate="selected.size > 0 && !isAll"
                                    :disabled="!filtered.length"
                                    :aria-label="$t('Select all')"
                                    @change="toggleAll"
                                />
                            </th>
                            <th class="p-3.5 text-left">
                                {{ $t('Tenant') }}
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Contact') }}</th>
                            <th class="p-3.5 text-left">
                                {{ $t('Category') }}
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Shops') }}</th>
                            <th class="p-3.5 text-right">
                                {{ $t('Balance') }}
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Since') }}</th>
                            <th class="w-28 p-3.5 pr-6" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="t in rows"
                            :key="t.id"
                            class="cursor-pointer transition"
                            :class="
                                selected.has(t.id)
                                    ? 'bg-bf-accent/[0.04]'
                                    : 'hover:bg-slate-50/70'
                            "
                            @click="tenantDetailId = t.id"
                        >
                            <td class="w-12 p-3.5 pl-6" @click.stop>
                                <input
                                    type="checkbox"
                                    class="bf-check"
                                    :checked="selected.has(t.id)"
                                    :aria-label="$t('Select :a', { a: String(t.contactName) })"
                                    @change="toggleSel(t.id)"
                                />
                            </td>
                            <td class="p-3.5">
                                <div class="flex items-center gap-3">
                                    <AvatarInitialsComponent
                                        :name="t.contactName"
                                        size="sm"
                                        variant="soft"
                                    /><span
                                        class="font-medium text-slate-900"
                                        >{{ t.contactName }}</span
                                    >
                                </div>
                            </td>
                            <td class="p-3.5">
                                <p class="text-slate-700 tabular-nums">
                                    {{ t.phone }}
                                </p>
                                <p class="text-xs text-slate-400">
                                    {{ t.email.endsWith('.invalid') ? '' : t.email }}
                                </p>
                            </td>
                            <td class="p-3.5 text-slate-600">
                                {{ $t(t.category) }}
                            </td>
                            <td class="p-3.5">
                                <div class="flex flex-wrap gap-1">
                                    <span
                                        v-for="s in figures(t.id).shops"
                                        :key="s.id"
                                        class="rounded-lg bg-slate-100 px-2 py-0.5 text-xs font-semibold tabular-nums"
                                        >{{ s.code }}</span
                                    ><span
                                        v-if="!figures(t.id).shops.length"
                                        class="text-slate-400"
                                        >—</span
                                    >
                                </div>
                            </td>
                            <td
                                class="p-3.5 text-right font-medium tabular-nums"
                                :class="
                                    figures(t.id).balance > 0
                                        ? 'text-rose-600'
                                        : 'text-emerald-600'
                                "
                            >
                                {{
                                    figures(t.id).balance > 0
                                        ? formatFCFA(figures(t.id).balance)
                                        : $t('Settled')
                                }}
                            </td>
                            <td class="p-3.5 text-slate-500 tabular-nums">
                                {{ formatStart(t.joinedDate, t.joinedUnknown) }}
                            </td>
                            <td class="p-3.5 pr-6" @click.stop>
                                <div
                                    class="flex items-center justify-end gap-2"
                                >
                                    <button
                                        class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                        :aria-label="$t('Edit :a', { a: String(t.contactName) })"
                                        :title="$t('Edit tenant')"
                                        @click="editId = t.id"
                                    >
                                        <Pencil class="h-4 w-4" /></button
                                    ><button
                                        class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                        :aria-label="$t('Open :a', { a: String(t.contactName) })"
                                        :title="$t('Open tenant')"
                                        @click="tenantDetailId = t.id"
                                    >
                                        <ArrowRight class="h-4 w-4" />
                                    </button>
                                    <RowDeleteButton type="tenant" :id="t.id" :name="t.contactName" />
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!rows.length">
                            <td
                                colspan="8"
                                class="p-10 text-center text-slate-500"
                            >
                                {{ $t('No tenants match your filters.') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationComponent
                :current-page="page"
                :total-pages="pages"
                :total-items="filtered.length"
                :items-per-page="PER"
                @change-page="page = $event"
            />
        </section>

        <Teleport to="body">
            <Transition name="bf-fade">
                <div
                    v-if="selected.size"
                    class="pointer-events-none fixed inset-x-0 bottom-8 z-40 flex justify-center px-5"
                >
                    <div
                        class="pointer-events-auto flex items-center gap-3 rounded-full bg-slate-900 py-1.5 pr-1.5 pl-5 text-white shadow-2xl"
                    >
                        <p class="text-[13px] tabular-nums">
                            <b>{{ selected.size }}</b> {{ $t('selected') }}
                        </p>
                        <div class="h-5 w-px bg-white/15" />
                        <button
                            class="h-8 rounded-full bg-white px-4 text-[12.5px] font-medium text-slate-900 transition hover:bg-slate-100"
                            @click="exportCsv(true)"
                        >
                            {{ $t('Export selected') }}
                        </button>
                        <BulkDeleteButton type="tenant" :ids="selected" @done="selected = new Set()" />
                        <button
                            class="grid h-8 w-8 place-items-center rounded-full text-white/60 transition hover:bg-white/10 hover:text-white"
                            :aria-label="$t('Clear selection')"
                            @click="selected = new Set()"
                        >
                            ✕
                        </button>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
    <EditTenantModal :tenant-id="editId" @close="editId = null" />
</template>
