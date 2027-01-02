<script setup lang="ts">
import { tr } from '@/lib/locale';
import { trans } from 'laravel-vue-i18n';
import { dateLocale } from '@/lib/dateLocale';
import {
    Banknote,
    ChevronRight,
    ClipboardList,
    DoorOpen,
    FileText,
    Flag,
    Mail,
    MapPin,
    Pencil,
    Phone,
    Plus,
    TriangleAlert,
    UserCheck,
    UserRound,
    X,
} from '@lucide/vue';
import type { ApexOptions } from 'apexcharts';
import { computed, reactive, ref } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import { C, baseOptions } from './chartTheme';
import {
    TODAY,
    btnGhost,
    btnPrimary,
    card,
    daysBetween,
    formatDate, formatStart,
    invoiceBadge,
    shopStatusStyle,
} from './shared';
import { actingUser, isZoneManager } from './access';
import {
    collectorsOf,
    reports,
    type Category,
    type ReportStatus,
    type Severity,
} from './shopLogs';
import { inputCls } from './shared';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';
import { users } from './usersData';
import { zones } from './zonesData';

const props = defineProps<{ shopId: string }>();
const emit = defineEmits<{ back: [] }>();

const {
    state,
    getTenantById,
    getLeaseByShopId,
    openEditShop,
    openRentShopModal,
    tenantDetailId,
    managerTab,
} = useBoutikFlowStore();

const shop = computed(
    () => state.shops.find((s) => s.id === props.shopId) ?? null,
);
const zone = computed(
    () => zones.find((z) => z.id === shop.value?.complexId) ?? null,
);
const manager = computed(
    () => users.find((u) => u.id === zone.value?.managerId) ?? null,
);
const lease = computed(() =>
    shop.value ? getLeaseByShopId(shop.value.id) : null,
);
const tenant = computed(() =>
    shop.value ? getTenantById(shop.value.tenantId) : null,
);
const invoices = computed(() =>
    state.invoices
        .filter((i) => i.shopId === props.shopId)
        .sort((a, b) => b.dueDate.localeCompare(a.dueDate)),
);
const receipts = computed(() => {
    const ids = new Set(invoices.value.map((i) => i.id));
    return state.receipts.filter((r) => ids.has(r.invoiceId));
});

// ── Dates ──
const shift = (d: string, days: number) => {
    const x = new Date(`${d}T00:00:00`);
    x.setDate(x.getDate() + days);
    return x.toISOString().slice(0, 10);
};
const human = (days: number) => {
    const y = Math.floor(days / 365),
        m = Math.floor((days % 365) / 30),
        d = days % 30;
    const parts = [
        y && `${y} ${trans('yr')}`,
        m && `${m} ${trans('mo')}`,
        !y && !m && `${d} ${trans('d')}`,
    ].filter(Boolean);
    return parts.join(' ') || `0 ${trans('d')}`;
};

// ── Occupants history ──
// The shop's lease history from the database; otherwise just the current occupant.
type Occupant = {
    key: string;
    name: string;
    contact: string;
    tenantId: string | null;
    from: string;
    startUnknown?: boolean;
    to: string | null;
    rent: number;
    reason: string;
    current: boolean;
};
// Shops loaded from the database carry their real lease history.
const dbLeases = computed(
    () => (shop.value as { leases?: Occupant[] } | null)?.leases,
);
const occupants = computed<Occupant[]>(() => {
    if (!shop.value) return [];
    if (dbLeases.value?.length) return dbLeases.value;
    const list: Occupant[] = [];
    if (lease.value && tenant.value) {
        list.push({
            key: lease.value.id,
            name: tenant.value.contactName,
            contact: tenant.value.contactName,
            tenantId: tenant.value.id,
            from: lease.value.startDate,
            startUnknown: lease.value.startUnknown,
            to: null,
            rent: lease.value.monthlyRent,
            reason: 'Current occupant',
            current: true,
        });
    }
    return list;
});
const occupiedDays = computed(() =>
    occupants.value.reduce(
        (a, o) => a + Math.max(0, daysBetween(o.from, o.to ?? TODAY)),
        0,
    ),
);
const currentStay = computed(() =>
    lease.value ? Math.max(0, daysBetween(lease.value.startDate, TODAY)) : 0,
);
const longest = computed(() =>
    Math.max(
        0,
        ...occupants.value.map((o) => daysBetween(o.from, o.to ?? TODAY)),
    ),
);

// ── Occupancy timeline chart (one bar per occupant, gaps = vacant) ──
const spanStart = computed(() =>
    occupants.value.reduce((m, o) => (o.from < m ? o.from : m), TODAY),
);
const occupancyRate = computed(() => {
    const span = Math.max(1, daysBetween(spanStart.value, TODAY));
    return Math.min(100, Math.round((occupiedDays.value / span) * 100));
});
const PAST = ['#93c5fd', '#a5b4fc', '#cbd5e1', '#fcd34d'];
// Donut: share of the shop's life spent with each occupant, plus vacant time.
const shares = computed(() => {
    const span = Math.max(1, daysBetween(spanStart.value, TODAY));
    const rows = [...occupants.value]
        .reverse()
        .map((o, i) => ({
            label: o.name,
            days: Math.max(0, daysBetween(o.from, o.to ?? TODAY)),
            color: o.current ? C.accent : PAST[i % PAST.length],
        }));
    const vacant = Math.max(0, span - rows.reduce((a, r) => a + r.days, 0));
    if (vacant > 0)
        rows.push({ label: 'Vacant', days: vacant, color: '#e2e8f0' });
    return rows;
});
const donutSeries = computed(() => shares.value.map((r) => r.days));
const donutOptions = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'donut', height: 150 },
        labels: shares.value.map((r) => trans(r.label)),
        colors: shares.value.map((r) => r.color),
        stroke: { width: 2, colors: ['#fff'] },
        legend: { show: false },
        dataLabels: { enabled: false },
        plotOptions: {
            pie: {
                donut: {
                    size: '72%',
                    labels: {
                        show: true,
                        name: { show: false },
                        value: {
                            show: true,
                            fontSize: '20px',
                            fontWeight: 600,
                            offsetY: 7,
                            formatter: () => `${occupancyRate.value}%`,
                        },
                        total: {
                            show: true,
                            showAlways: true,
                            label: trans('Occupied'),
                            fontSize: '10px',
                            formatter: () => `${occupancyRate.value}%`,
                        },
                    },
                },
            },
        },
        tooltip: { y: { formatter: (v: number) => human(v) } },
    }),
);

// ── Money ──
const billed = computed(() =>
    invoices.value.reduce((a, i) => a + i.amountDue, 0),
);
const paid = computed(() =>
    invoices.value.reduce((a, i) => a + i.amountPaid, 0),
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
        receipts.value
            .filter((r) => r.paidAt.slice(0, 7) === k)
            .reduce((a, r) => a + r.amountPaid, 0),
    ),
);
const chartOptions = computed<ApexOptions>(() =>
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

// ── Rent history: the price charged for this shop over time ──
type Price = {
    at: string;
    rent: number;
    reason: string;
    delta: number;
    pct: number;
};
const priceHistory = computed<Price[]>(() => {
    if (!shop.value) return [];
    const pts = [...occupants.value]
        .sort((a, b) => a.from.localeCompare(b.from))
        .map((o) => ({
            at: o.from,
            rent: o.rent,
            reason: trans('New tenant · :a', { a: String(o.name) }),
        }));
    // the shop's current list price, when it differs from what the occupant signed at
    const last = pts.at(-1);
    if (!last || last.rent !== shop.value.monthlyRent)
        pts.push({
            at: last && last.at > TODAY ? last.at : shift(TODAY, -30),
            rent: shop.value.monthlyRent,
            reason: 'Rent revision',
        });
    return pts
        .map((p, i) => ({
            ...p,
            delta: i ? p.rent - pts[i - 1].rent : 0,
            pct:
                i && pts[i - 1].rent
                    ? Math.round(
                          ((p.rent - pts[i - 1].rent) / pts[i - 1].rent) * 1000,
                      ) / 10
                    : 0,
        }))
        .reverse();
});
const priceChange = computed(() => {
    const a = priceHistory.value.at(-1)?.rent ?? 0;
    return a ? Math.round(((shop.value!.monthlyRent - a) / a) * 100) : 0;
});
const priceSeries = computed(() => [
    {
        name: trans('Rent / month'),
        data: [...priceHistory.value]
            .reverse()
            .map((p) => [new Date(`${p.at}T00:00:00`).getTime(), p.rent])
            .concat([
                [
                    new Date(`${TODAY}T00:00:00`).getTime(),
                    shop.value!.monthlyRent,
                ],
            ]),
    },
]);
const priceOptions = computed<ApexOptions>(() =>
    baseOptions({
        chart: {
            type: 'area',
            height: 170,
            toolbar: { show: false },
            zoom: { enabled: false },
        },
        stroke: { curve: 'stepline', width: 2.5 },
        colors: [C.accent],
        fill: {
            type: 'gradient',
            gradient: {
                shadeIntensity: 1,
                opacityFrom: 0.25,
                opacityTo: 0.02,
                stops: [0, 100],
            },
        },
        dataLabels: { enabled: false },
        markers: { size: 4, strokeWidth: 2, strokeColors: '#fff' },
        legend: { show: false },
        xaxis: {
            type: 'datetime',
            labels: { datetimeUTC: false, style: { fontSize: '11px' } },
            axisBorder: { show: false },
            axisTicks: { show: false },
            tooltip: { enabled: false },
        },
        yaxis: {
            labels: {
                formatter: (v: number) =>
                    v >= 1000 ? `${Math.round(v / 1000)}k` : String(v),
            },
        },
        tooltip: {
            x: { format: 'dd MMM yyyy' },
            y: { formatter: (v: number) => trans(':a / month', { a: formatFCFA(v) }) },
        },
    }),
);

// ── Collectors log (follows the zone's rent-collection manager) ──
const userName = (id: string) =>
    users.find((u) => u.id === id)?.name ?? trans('Unassigned');
const collectors = computed(() =>
    zone.value ? collectorsOf(zone.value.id) : [],
);

// ── Problem reports ──
const shopReports = computed(() =>
    reports
        .filter((x) => x.shopId === props.shopId)
        .sort((a, b) => b.at.localeCompare(a.at)),
);
const openReports = computed(
    () => shopReports.value.filter((x) => x.status !== 'Resolved').length,
);
const SEV: Record<Severity, string> = {
    Low: 'bg-slate-100 text-slate-600',
    Medium: 'bg-amber-50 text-amber-800',
    High: 'bg-rose-50 text-rose-700',
};
const STAT: Record<ReportStatus, string> = {
    Open: 'bg-rose-50 text-rose-700',
    'In progress': 'bg-amber-50 text-amber-800',
    Resolved: 'bg-emerald-50 text-emerald-700',
};

// ── Activity log: everything that happened to this shop ──
type Log = {
    at: string;
    text: string;
    sub: string;
    color: string;
    icon: unknown;
};
const log = computed<Log[]>(() => {
    const out: Log[] = [];
    occupants.value.forEach((o) => {
        out.push({
            at: o.from,
            text: trans(':a moved in', { a: String(o.name) }),
            sub: trans(':a / month', { a: formatFCFA(o.rent) }),
            color: '#0071E3',
            icon: DoorOpen,
        });
        if (o.to)
            out.push({
                at: o.to,
                text: trans(':a moved out', { a: String(o.name) }),
                sub: o.reason,
                color: '#FF9500',
                icon: Flag,
            });
    });
    priceHistory.value
        .filter((p) => p.delta !== 0)
        .forEach((p) =>
            out.push({
                at: p.at,
                text: trans(p.delta > 0 ? 'Rent raised to :a' : 'Rent lowered to :a', { a: formatFCFA(p.rent) }),
                sub: `${p.delta > 0 ? '+' : ''}${formatFCFA(p.delta)} (${p.pct > 0 ? '+' : ''}${p.pct}%) · ${p.reason}`,
                color: '#FF9500',
                icon: Banknote,
            }),
        );
    collectors.value.forEach((c) =>
        out.push({
            at: c.from,
            text: trans(':a became collector', { a: String(userName(c.userId)) }),
            sub: c.to ? trans('until :a', { a: formatDate(c.to) }) : 'current collector',
            color: '#5856D6',
            icon: UserCheck,
        }),
    );
    shopReports.value.forEach((x) => {
        out.push({
            at: x.at,
            text: trans('Problem reported: :a', { a: String(x.title) }),
            sub: trans(':a · :b · by :c', { a: tr(x.category), b: tr(x.severity), c: String(userName(x.reportedBy)) }),
            color: '#FF3B30',
            icon: TriangleAlert,
        });
        if (x.resolvedAt)
            out.push({
                at: x.resolvedAt,
                text: trans('Resolved: :a', { a: String(x.title) }),
                sub: x.category,
                color: '#34C759',
                icon: ClipboardList,
            });
    });
    receipts.value.forEach((r) =>
        out.push({
            at: r.paidAt,
            text: trans('Rent received :a', { a: formatFCFA(r.amountPaid) }),
            sub: `${r.receiptNumber} · ${r.tenantContactName}`,
            color: '#34C759',
            icon: Banknote,
        }),
    );
    invoices.value.forEach((i) =>
        out.push({
            at: i.dueDate,
            text: trans('Invoice :a due', { a: String(i.invoiceNumber) }),
            sub: `${i.periodLabel} · ${formatFCFA(i.amountDue)}`,
            color: '#8e8e93',
            icon: FileText,
        }),
    );
    return out.sort((a, b) => b.at.localeCompare(a.at));
});
const logGroups = computed(() => {
    const g: { date: string; items: Log[] }[] = [];
    log.value.forEach((e) => {
        const last = g.at(-1);
        last && last.date === e.at
            ? last.items.push(e)
            : g.push({ date: e.at, items: [e] });
    });
    return g;
});
const longDate = (d: string) =>
    new Date(d).toLocaleDateString(dateLocale(), {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

// ── Tabs ──
const TABS = [
    ['occupants', 'Occupants'],
    ['pricing', 'Rent history'],
    ['collectors', 'Collectors'],
    ['reports', 'Issue log'],
    ['activity', 'Activity log'],
] as const;
const visibleTabs = computed(() =>
    isZoneManager.value
        ? TABS.filter(([k]) => k !== 'reports' && k !== 'activity')
        : [...TABS],
);
const tab = ref<(typeof TABS)[number][0]>('occupants');
const count = (k: string) =>
    k === 'occupants'
        ? occupants.value.length
        : k === 'pricing'
          ? priceHistory.value.length
          : k === 'collectors'
            ? collectors.value.length
            : k === 'reports'
              ? shopReports.value.length
              : log.value.length;

const openTenant = (id: string | null) => {
    if (!id) return;
    tenantDetailId.value = id;
    managerTab.value = 'tenants';
};
</script>

<template>
    <div v-if="shop" class="space-y-6">
        <!-- Header -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav
                :aria-label="$t('Breadcrumb')"
                class="flex min-w-0 items-center gap-2 text-[15px]"
            >
                <button
                    class="text-slate-500 transition hover:text-slate-900"
                    @click="emit('back')"
                >
                    {{ $t('Shops') }}
                </button>
                <ChevronRight class="h-4 w-4 shrink-0 text-slate-300" />
                <span class="truncate font-semibold text-slate-900">{{
                    shop.code
                }}</span>
            </nav>
            <div class="flex flex-wrap gap-2">
                <button
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="openEditShop(shop.id)"
                >
                    <Pencil class="h-4 w-4" />{{ $t('Edit shop') }}
                </button>
                <button
                    v-if="shop.status === 'available'"
                    :class="btnPrimary"
                    class="!rounded-xl"
                    @click="openRentShopModal(shop.id)"
                >
                    <DoorOpen class="h-4 w-4" />{{ $t('Rent this shop') }}
                </button>
            </div>
        </div>

        <!-- Hero -->
        <section class="flex flex-wrap items-center gap-5 pt-1">
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1
                        class="text-[24px] leading-tight font-semibold tracking-[-0.02em] text-slate-900"
                    >
                        {{ $t('Shop :a', { a: String(shop.code) }) }}
                    </h1>
                    <span
                        class="inline-flex h-6 items-center rounded-full px-2.5 text-[12px] font-medium"
                        :class="shopStatusStyle[shop.status].badge"
                        >{{ $t(shopStatusStyle[shop.status].label) }}</span
                    >
                    <span
                        class="inline-flex h-6 items-center gap-1.5 rounded-full bg-slate-100 px-2.5 text-[12px] font-medium text-slate-700"
                        ><MapPin class="h-3 w-3" />{{ shop.complexName }}</span
                    >
                </div>
                <p
                    class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-slate-500"
                >
                    <span>{{ $tr(shop.block) }}</span><span>{{ $tr(shop.floor) }}</span
                    ><span class="tabular-nums">{{ shop.areaSqm }} m²</span>
                    <span v-if="tenant" class="font-medium text-slate-700">{{
                        $t('Occupied by :a', { a: String(tenant.contactName) })
                    }}</span>
                    <span v-else class="font-medium text-slate-700">{{
                        $t('Vacant')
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
                    {{ $t('Monthly rent') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-bf-accent tabular-nums"
                >
                    {{ formatFCFA(shop.monthlyRent) }}
                </dd>
            </div>
            <div class="border-l border-slate-200/70 px-6 py-4">
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Rent per m²') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                >
                    {{
                        formatFCFA(Math.round(shop.monthlyRent / shop.areaSqm))
                    }}
                </dd>
            </div>
            <div
                class="border-t border-slate-200/70 py-4 pr-6 lg:border-t-0 lg:border-l lg:px-6"
            >
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Current stay') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                >
                    {{ lease ? human(currentStay) : '—' }}
                </dd>
            </div>
            <div
                class="border-t border-l border-slate-200/70 px-6 py-4 lg:border-t-0"
            >
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Occupants to date') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                >
                    {{ occupants.length }}
                </dd>
            </div>
        </dl>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_310px]">
            <!-- Left card -->
            <section :class="card" class="min-w-0 overflow-hidden">
                <div
                    role="tablist"
                    class="flex flex-wrap items-center gap-1 border-b border-slate-100 px-3.5"
                >
                    <button
                        v-for="t in visibleTabs"
                        :key="t[0]"
                        role="tab"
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
                            >{{ count(t[0]) }}</span
                        >
                        <span
                            v-if="tab === t[0]"
                            class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                        />
                    </button>
                </div>

                <!-- Occupants -->
                <div v-if="tab === 'occupants'" class="overflow-x-auto">
                    <div
                        v-if="occupants.length"
                        class="flex flex-wrap items-center gap-x-8 gap-y-3 border-b border-slate-100 px-6 py-5"
                    >
                        <div class="w-[150px] shrink-0">
                            <VueApexCharts
                                type="donut"
                                height="150"
                                :options="donutOptions"
                                :series="donutSeries"
                            />
                        </div>
                        <div class="min-w-[220px] flex-1">
                            <h3
                                class="text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                            >
                                {{ $t('Occupancy') }}
                            </h3>
                            <p class="mt-0.5 text-[11.5px] text-slate-500">
                                {{
                                    $t(
                                        "Share of the shop's life spent with each occupant",
                                    )
                                }}
                            </p>
                            <ul class="mt-3 space-y-1.5">
                                <li
                                    v-for="r in shares"
                                    :key="r.label"
                                    class="flex items-center justify-between gap-3 text-[12.5px]"
                                >
                                    <span
                                        class="flex min-w-0 items-center gap-2"
                                        ><i
                                            class="h-2 w-2 shrink-0 rounded-full"
                                            :style="{ background: r.color }"
                                        /><span
                                            class="truncate text-slate-700"
                                            >{{ $t(r.label) }}</span
                                        ></span
                                    >
                                    <span
                                        class="shrink-0 font-medium text-slate-900 tabular-nums"
                                        >{{ $tr(human(r.days)) }}</span
                                    >
                                </li>
                            </ul>
                        </div>
                    </div>
                    <ol v-if="occupants.length" class="px-6 py-4">
                        <li
                            v-for="(o, i) in occupants"
                            :key="o.key"
                            class="relative flex gap-3 pb-2 last:pb-0"
                        >
                            <span
                                class="relative flex w-3 shrink-0 justify-center"
                            >
                                <span
                                    v-if="i < occupants.length - 1"
                                    class="absolute top-4 -bottom-2 w-px bg-slate-200"
                                />
                                <span
                                    class="mt-4 h-2.5 w-2.5 rounded-full ring-4 ring-white"
                                    :class="
                                        o.current
                                            ? 'bg-bf-accent'
                                            : 'bg-slate-300'
                                    "
                                />
                            </span>
                            <button
                                type="button"
                                class="min-w-0 flex-1 rounded-xl border border-slate-100 bg-slate-50/60 px-3.5 py-2.5 text-left transition"
                                :class="
                                    o.tenantId
                                        ? 'hover:bg-slate-50 hover:shadow-sm'
                                        : 'cursor-default'
                                "
                                @click="openTenant(o.tenantId)"
                            >
                                <span
                                    class="flex flex-wrap items-center gap-x-4 gap-y-1.5"
                                >
                                    <span
                                        class="flex min-w-0 flex-1 basis-44 items-center gap-2.5"
                                        ><AvatarInitialsComponent
                                            :name="o.name"
                                            size="sm"
                                        /><span class="min-w-0"
                                            ><span
                                                class="block truncate text-[13px] font-semibold text-slate-900"
                                                >{{ o.name }}</span
                                            ><span
                                                class="block truncate text-[11.5px] text-slate-400"
                                                >{{ formatStart(o.from, o.startUnknown) }} →
                                                {{
                                                    o.to
                                                        ? formatDate(o.to)
                                                        : $t('Today')
                                                }}
                                                ·
                                                {{
                                                    $tr(human(
                                                        Math.max(
                                                            0,
                                                            daysBetween(
                                                                o.from,
                                                                o.to ?? TODAY,
                                                            ),
                                                        ),
                                                    ))
                                                }}</span
                                            ></span
                                        ></span
                                    >
                                    <span
                                        class="text-[12.5px] font-semibold text-slate-900 tabular-nums"
                                        >{{ formatFCFA(o.rent)
                                        }}<span
                                            class="font-normal text-slate-400"
                                        >
                                            /{{ $t('mo') }}</span
                                        ></span
                                    >
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[10.5px] font-semibold"
                                        :class="
                                            o.current
                                                ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-600/15'
                                                : 'bg-slate-200/70 text-slate-600'
                                        "
                                        >{{ $t(o.reason) }}</span
                                    >
                                </span>
                                <span
                                    class="mt-2 block h-1 overflow-hidden rounded-full bg-slate-200/70"
                                    ><span
                                        class="block h-full rounded-full"
                                        :class="
                                            o.current
                                                ? 'bg-bf-accent'
                                                : 'bg-slate-400'
                                        "
                                        :style="{
                                            width:
                                                Math.max(
                                                    4,
                                                    Math.round(
                                                        (Math.max(
                                                            0,
                                                            daysBetween(
                                                                o.from,
                                                                o.to ?? TODAY,
                                                            ),
                                                        ) /
                                                            Math.max(
                                                                1,
                                                                occupiedDays,
                                                            )) *
                                                            100,
                                                    ),
                                                ) + '%',
                                        }"
                                /></span>
                            </button>
                        </li>
                    </ol>
                    <p v-else class="p-10 text-center text-slate-500">
                        {{ $t('This shop has never been occupied.') }}
                    </p>
                    <p
                        class="border-t border-slate-100 px-6 py-3 text-[11.5px] text-slate-400"
                    >
                        {{
                            $t(
                                'Occupants come from the lease history of this shop.',
                            )
                        }}
                    </p>
                </div>

                <!-- Rent history -->
                <div v-else-if="tab === 'pricing'">
                    <div class="border-b border-slate-100 px-6 pt-5 pb-2">
                        <div class="flex items-baseline justify-between">
                            <div>
                                <h3
                                    class="text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                                >
                                    {{ $t('Rent charged over time') }}
                                </h3>
                                <p class="mt-0.5 text-[11.5px] text-slate-500">
                                    {{
                                        $t(
                                            'Monthly rent for this shop at each change',
                                        )
                                    }}
                                </p>
                            </div>
                            <span
                                class="text-[12.5px] font-semibold tabular-nums"
                                :class="
                                    priceChange >= 0
                                        ? 'text-emerald-600'
                                        : 'text-rose-600'
                                "
                                >{{
                                    $t(':a% since first listing', {
                                        a:
                                            (priceChange > 0 ? '+' : '') +
                                            priceChange,
                                    })
                                }}</span
                            >
                        </div>
                        <VueApexCharts
                            type="area"
                            height="170"
                            :options="priceOptions"
                            :series="priceSeries"
                        />
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead
                                class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                            >
                                <tr>
                                    <th class="p-3.5 pl-6 text-left">
                                        {{ $t('Effective') }}
                                    </th>
                                    <th class="p-3.5 text-right">
                                        {{ $t('Rent / mo') }}
                                    </th>
                                    <th class="p-3.5 text-right">
                                        {{ $t('Per m²') }}
                                    </th>
                                    <th class="p-3.5 text-right">
                                        {{ $t('Change') }}
                                    </th>
                                    <th class="p-3.5 pr-6 text-left">
                                        {{ $t('Reason') }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr
                                    v-for="p in priceHistory"
                                    :key="p.at + p.rent"
                                    class="transition hover:bg-slate-50/70"
                                >
                                    <td
                                        class="p-3.5 pl-6 text-slate-600 tabular-nums"
                                    >
                                        {{ formatDate(p.at) }}
                                    </td>
                                    <td
                                        class="p-3.5 text-right font-semibold tabular-nums"
                                    >
                                        {{ formatFCFA(p.rent) }}
                                    </td>
                                    <td
                                        class="p-3.5 text-right text-slate-500 tabular-nums"
                                    >
                                        {{
                                            formatFCFA(
                                                Math.round(
                                                    p.rent / shop.areaSqm,
                                                ),
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="p-3.5 text-right tabular-nums"
                                        :class="
                                            p.delta > 0
                                                ? 'text-emerald-600'
                                                : p.delta < 0
                                                  ? 'text-rose-600'
                                                  : 'text-slate-400'
                                        "
                                    >
                                        {{
                                            $tr(p.delta
                                                ? `${p.delta > 0 ? '+' : ''}${formatFCFA(p.delta)} (${p.pct > 0 ? '+' : ''}${p.pct}%)`
                                                : 'First price')
                                        }}
                                    </td>
                                    <td class="p-3.5 pr-6 text-slate-600">
                                        {{ $t(p.reason) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Collectors -->
                <div v-else-if="tab === 'collectors'" class="overflow-x-auto">
                    <p
                        class="border-b border-slate-100 px-6 py-3 text-[12px] text-slate-500"
                    >
                        {{
                            $t(
                                'Rent for this shop is collected by the manager of',
                            )
                        }}
                        <span class="font-medium text-slate-700">{{
                            shop.complexName
                        }}</span
                        >. {{ $t("Changing a zone's manager is logged here.") }}
                    </p>
                    <table class="w-full text-sm">
                        <thead
                            class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                        >
                            <tr>
                                <th class="p-3.5 pl-6 text-left">
                                    {{ $t('Collector') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('From') }}
                                </th>
                                <th class="p-3.5 text-left">{{ $t('To') }}</th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Duration') }}
                                </th>
                                <th class="p-3.5 pr-6 text-left">
                                    {{ $t('Status') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="c in collectors"
                                :key="c.userId + c.from"
                                class="transition hover:bg-slate-50/70"
                            >
                                <td class="p-3.5 pl-6">
                                    <div class="flex items-center gap-3">
                                        <AvatarInitialsComponent
                                            :name="userName(c.userId)"
                                            size="md"
                                        /><span
                                            class="font-semibold text-slate-900"
                                            >{{ $t(userName(c.userId)) }}</span
                                        >
                                    </div>
                                </td>
                                <td class="p-3.5 text-slate-600 tabular-nums">
                                    {{ formatDate(c.from) }}
                                </td>
                                <td class="p-3.5 text-slate-600 tabular-nums">
                                    {{ c.to ? formatDate(c.to) : '—' }}
                                </td>
                                <td class="p-3.5 text-slate-600 tabular-nums">
                                    {{
                                        $tr(human(
                                            Math.max(
                                                0,
                                                daysBetween(
                                                    c.from,
                                                    c.to ?? TODAY,
                                                ),
                                            ),
                                        ))
                                    }}
                                </td>
                                <td class="p-3.5 pr-6">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                        :class="
                                            c.to
                                                ? 'bg-slate-100 text-slate-600'
                                                : 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-600/15'
                                        "
                                        >{{
                                            c.to ? $t('Former') : $t('Current')
                                        }}</span
                                    >
                                </td>
                            </tr>
                            <tr v-if="!collectors.length">
                                <td
                                    colspan="5"
                                    class="p-10 text-center text-slate-500"
                                >
                                    {{ $t('No collector assigned.') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Problem reports -->
                <div v-else-if="tab === 'reports'">
                    <div
                        class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-3"
                    >
                        <p class="text-[12px] text-slate-500">
                            {{
                                $t(':a open · :b logged in total', {
                                    a: String(openReports),
                                    b: String(shopReports.length),
                                })
                            }}
                        </p>
                    </div>
                    <ul
                        v-if="shopReports.length"
                        class="divide-y divide-slate-100"
                    >
                        <li
                            v-for="x in shopReports"
                            :key="x.id"
                            class="flex flex-wrap items-start justify-between gap-3 px-6 py-4"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p
                                        class="text-[13.5px] font-semibold text-slate-900"
                                    >
                                        {{ x.title }}
                                    </p>
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                        :class="SEV[x.severity]"
                                        >{{ $t(x.severity) }}</span
                                    ><span
                                        class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600"
                                        >{{ $t(x.category) }}</span
                                    >
                                </div>
                                <p
                                    v-if="x.detail"
                                    class="mt-1 text-[12.5px] text-slate-500"
                                >
                                    {{ x.detail }}
                                </p>
                                <div
                                    v-if="x.photos?.length"
                                    class="mt-2 flex flex-wrap gap-1.5"
                                >
                                    <a
                                        v-for="(ph, n) in x.photos"
                                        :key="n"
                                        :href="ph"
                                        target="_blank"
                                        rel="noopener"
                                        class="h-12 w-12 overflow-hidden rounded-lg ring-1 ring-slate-200 transition hover:ring-bf-accent"
                                        ><img
                                            :src="ph"
                                            alt=""
                                            class="h-full w-full object-cover"
                                    /></a>
                                </div>
                                <p class="mt-1.5 text-[11.5px] text-slate-400">
                                    {{
                                        $t('Reported by :a', {
                                            a: $t(userName(x.reportedBy)),
                                        })
                                    }}
                                    · {{ formatDate(x.at)
                                    }}<template v-if="x.resolvedAt">
                                        {{
                                            $t('· resolved :a', {
                                                a: String(
                                                    formatDate(x.resolvedAt),
                                                ),
                                            })
                                        }}</template
                                    >
                                </p>
                            </div>
                            <span
                                class="inline-flex h-7 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-semibold"
                                :class="STAT[x.status]"
                                ><i
                                    class="h-1.5 w-1.5 rounded-full bg-current"
                                />{{ $t(x.status) }}</span
                            >
                        </li>
                    </ul>
                    <p
                        v-else
                        class="py-14 text-center text-[13px] text-slate-400"
                    >
                        {{ $t('No issues have been logged for this shop.') }}
                    </p>
                </div>

                <!-- Activity log -->
                <div v-else-if="tab === 'activity'" class="px-6 pb-6">
                    <section v-for="g in logGroups" :key="g.date" class="pt-5">
                        <h3
                            class="mb-3 text-[11.5px] font-semibold tracking-[0.06em] text-slate-400 uppercase"
                        >
                            {{ longDate(g.date) }}
                        </h3>
                        <ol>
                            <li
                                v-for="(e, i) in g.items"
                                :key="e.text + i"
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
                                <div class="min-w-0 flex-1 pt-1">
                                    <p
                                        class="text-[13px] font-medium text-slate-800"
                                    >
                                        {{ $t(e.text) }}
                                    </p>
                                    <p class="text-[12px] text-slate-500">
                                        {{ $tr(e.sub) }}
                                    </p>
                                </div>
                            </li>
                        </ol>
                    </section>
                </div>
            </section>

            <!-- Right rail -->
            <aside
                class="min-w-0 divide-y divide-slate-200/70 lg:sticky lg:top-0 lg:self-start"
            >
                <section class="pb-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Shop details') }}
                    </h2>
                    <dl class="space-y-2 text-[12.5px]">
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Space code') }}
                            </dt>
                            <dd class="font-medium">{{ shop.code }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Space category') }}</dt>
                            <dd class="font-medium capitalize">{{ $t(({ room: 'Room', apartment: 'Apartment', building: 'Building' } as Record<string, string>)[shop.category ?? ''] ?? 'Shop') }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Zone') }}</dt>
                            <dd class="truncate pl-3 font-medium">
                                {{ shop.complexName }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Block') }}</dt>
                            <dd class="font-medium">{{ $tr(shop.block) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Floor') }}</dt>
                            <dd class="font-medium">{{ $tr(shop.floor) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Surface area') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ shop.areaSqm }} m²
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Minimum months to pay') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ shop.minMonths ?? 3 }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Caution fee') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ shop.cautionMonths ?? 2 }} {{ $t('months of rent') }}
                                · {{ formatFCFA(shop.monthlyRent * (shop.cautionMonths ?? 2)) }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Status') }}</dt>
                            <dd class="font-medium">
                                {{ $t(shopStatusStyle[shop.status].label) }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Total occupied') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ $tr(human(occupiedDays)) }}
                            </dd>
                        </div>
                    </dl>
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        <span
                            v-for="a in shop.amenities"
                            :key="a"
                            class="rounded-lg bg-slate-100 px-2 py-0.5 text-[11.5px] font-medium text-slate-700"
                            >{{ $tr(a) }}</span
                        >
                        <span
                            v-if="!shop.amenities.length"
                            class="text-[12px] text-slate-400"
                            >{{ $t('No amenities listed.') }}</span
                        >
                    </div>
                </section>
                <section class="py-5">
                    <div class="mb-2 flex items-baseline justify-between gap-2">
                        <div>
                            <h2
                                class="text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                            >
                                {{ $t('Rent collected') }}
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
                        :options="chartOptions"
                        :series="[
                            { name: trans('Collected'), data: monthSeries },
                        ]"
                    />
                </section>
                <section class="pt-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Zone') }}
                    </h2>
                    <template v-if="zone">
                        <p class="text-[13px] font-semibold text-slate-900">
                            {{ zone.name }}
                        </p>
                        <p class="mt-0.5 text-[12px] text-slate-500">
                            {{ zone.address }} · {{ zone.town }}
                        </p>
                        <p
                            v-if="zone.lat != null && zone.lng != null"
                            class="mt-0.5 text-[11.5px] text-slate-400 tabular-nums"
                        >
                            {{ zone.lat.toFixed(4) }}, {{ zone.lng.toFixed(4) }}
                        </p>
                        <div class="mt-3 flex items-center gap-2 text-[12.5px]">
                            <UserRound
                                class="h-3.5 w-3.5 text-slate-400"
                            /><span class="text-slate-500">{{
                                $t('Collector')
                            }}</span
                            ><span class="ml-auto font-medium">{{
                                manager?.name ?? $t('Unassigned')
                            }}</span>
                        </div>
                    </template>
                    <p v-else class="text-[12.5px] text-slate-400">
                        {{ shop.complexName }}
                    </p>
                </section>
            </aside>
        </div>
    </div>
</template>
