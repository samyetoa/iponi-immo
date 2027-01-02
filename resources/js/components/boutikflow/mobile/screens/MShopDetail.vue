<script setup lang="ts">
import { tr } from '@/lib/locale';
import { trans } from 'laravel-vue-i18n';
import {
    Banknote,
    ChevronRight,
    ClipboardList,
    DoorOpen,
    FileText,
    Flag,
    Share,
    Store,
    TriangleAlert,
    UserCheck,
    UserRound,
} from '@lucide/vue';
import type { ApexOptions } from 'apexcharts';
import { computed, ref } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import { C, baseOptions, monthLabel } from '../../chartTheme';
import { exportLeasePdf } from '@/lib/pdf/exports';
import { shareLink } from '@/lib/share';
import { urlFor } from '../../routing';
import MPage from '../MPage.vue';
import MReportHero from '../MReportHero.vue';
import { openSheet, push } from '../nav';
import {
    collectorsOf,
    reports,
    type ReportStatus,
    type Severity,
} from '../../shopLogs';
import {
    TODAY,
    daysBetween,
    formatDate, formatStart,
    leaseProgress,
    shopStatusStyle,
} from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';
import { users } from '../../usersData';
import { isZoneManager } from '../../access';
import { zones } from '../../zonesData';

// Desktop shop page: hero + key facts, Occupants / Rent history / Collectors / Issue log / Activity log, plus the side rail as "Details".
const props = defineProps<{ id: string; tenantView?: boolean }>();
const { state, getTenantById, getLeaseByShopId, pushToast } =
    useBoutikFlowStore();

const shop = computed(() => state.shops.find((s) => s.id === props.id)!);
const zone = computed(
    () => zones.find((z) => z.id === shop.value.complexId) ?? null,
);
const manager = computed(
    () => users.find((u) => u.id === zone.value?.managerId) ?? null,
);
const tenant = computed(() => getTenantById(shop.value.tenantId));
const lease = computed(() => getLeaseByShopId(shop.value.id));
const invoices = computed(() =>
    state.invoices
        .filter((i) => i.shopId === props.id)
        .sort((a, b) => b.dueDate.localeCompare(a.dueDate)),
);
const receipts = computed(() => {
    const ids = new Set(invoices.value.map((i) => i.id));
    return state.receipts.filter((r) => ids.has(r.invoiceId));
});
const unpaid = computed(
    () =>
        invoices.value
            .filter((i) => i.amountPaid < i.amountDue)
            .sort((a, b) => a.dueDate.localeCompare(b.dueDate))[0] ?? null,
);
const left = computed(() =>
    lease.value ? daysBetween(TODAY, lease.value.endDate) : 0,
);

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
// Occupants: current from the live lease, earlier occupants are not recorded yet.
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
const occupants = computed<Occupant[]>(() => {
    const list: Occupant[] = [];
    let cursor = lease.value ? lease.value.startDate : TODAY;
    if (lease.value && tenant.value)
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
    return list;
});
const dur = (o: Occupant) => Math.max(0, daysBetween(o.from, o.to ?? TODAY));
const occupiedDays = computed(() =>
    occupants.value.reduce((a, o) => a + dur(o), 0),
);
const currentStay = computed(() =>
    lease.value ? Math.max(0, daysBetween(lease.value.startDate, TODAY)) : 0,
);
const spanStart = computed(() =>
    occupants.value.reduce((m, o) => (o.from < m ? o.from : m), TODAY),
);
const occupancyRate = computed(() =>
    Math.min(
        100,
        Math.round(
            (occupiedDays.value /
                Math.max(1, daysBetween(spanStart.value, TODAY))) *
                100,
        ),
    ),
);
const PAST = ['#93c5fd', '#a5b4fc', '#cbd5e1', '#fcd34d'];
const shares = computed(() => {
    const span = Math.max(1, daysBetween(spanStart.value, TODAY));
    const rows = [...occupants.value]
        .reverse()
        .map((o, i) => ({
            label: o.name,
            days: dur(o),
            color: o.current ? C.accent : PAST[i % PAST.length],
        }));
    const vacant = Math.max(0, span - rows.reduce((a, r) => a + r.days, 0));
    if (vacant > 0)
        rows.push({ label: 'Vacant', days: vacant, color: '#e2e8f0' });
    return rows;
});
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

// Money / rent collected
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
const collectedChart = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'area', height: 140 },
        stroke: { curve: 'smooth', width: 3, colors: ['#0071e3'] },
        fill: {
            type: 'gradient',
            gradient: {
                shadeIntensity: 1,
                opacityFrom: 0.28,
                opacityTo: 0,
                stops: [0, 95, 100],
            },
            colors: ['#0071e3'],
        },
        colors: ['#0071e3'],
        markers: { size: 0, hover: { size: 6 } },
        dataLabels: { enabled: false },
        legend: { show: false },
        xaxis: {
            categories: monthKeys.value.map((k) => monthLabel(k)),
            labels: { style: { fontSize: '10.5px', colors: '#a3a3a3' } },
            axisBorder: { show: false },
            axisTicks: { show: false },
            tooltip: { enabled: false },
        },
        yaxis: { show: false, min: 0 },
        grid: {
            show: false,
            padding: { top: 8, right: 14, bottom: 0, left: 14 },
        },
        tooltip: { y: { formatter: (v: number) => formatFCFA(v) } },
    }),
);

// Rent history
type Price = {
    at: string;
    rent: number;
    reason: string;
    delta: number;
    pct: number;
};
const priceHistory = computed<Price[]>(() => {
    const pts = [...occupants.value]
        .sort((a, b) => a.from.localeCompare(b.from))
        .map((o) => ({
            at: o.from,
            rent: o.rent,
            reason: trans('New tenant · :a', { a: String(o.name) }),
        }));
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
    return a ? Math.round(((shop.value.monthlyRent - a) / a) * 100) : 0;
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
                    shop.value.monthlyRent,
                ],
            ]),
    },
]);
const priceOptions = computed<ApexOptions>(() =>
    baseOptions({
        chart: {
            type: 'area',
            height: 160,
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
        grid: { show: false, padding: { left: 10, right: 14 } },
        xaxis: {
            type: 'datetime',
            labels: {
                datetimeUTC: false,
                style: { fontSize: '10.5px', colors: '#a3a3a3' },
            },
            axisBorder: { show: false },
            axisTicks: { show: false },
            tooltip: { enabled: false },
        },
        yaxis: { show: false },
        tooltip: {
            x: { format: 'dd MMM yyyy' },
            y: { formatter: (v: number) => trans(':a / month', { a: formatFCFA(v) }) },
        },
    }),
);

// Collectors + issues
const userName = (id: string) =>
    users.find((u) => u.id === id)?.name ?? trans('Unassigned');
const collectors = computed(() =>
    zone.value ? collectorsOf(zone.value.id) : [],
);
const shopReports = computed(() =>
    reports
        .filter((x) => x.shopId === props.id)
        .sort((a, b) => b.at.localeCompare(a.at)),
);
const openReports = computed(
    () => shopReports.value.filter((x) => x.status !== 'Resolved').length,
);
const SEV: Record<Severity, { color: string; bg: string }> = {
    Low: { color: '#525252', bg: '#f0f0f2' },
    Medium: { color: '#b45309', bg: '#fef3c7' },
    High: { color: '#be123c', bg: '#ffe4e6' },
};
const STAT: Record<ReportStatus, string> = {
    Open: '#ef4444',
    'In progress': '#f59e0b',
    Resolved: '#16a34a',
};

// Activity log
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
        const l = g.at(-1);
        l && l.date === e.at
            ? l.items.push(e)
            : g.push({ date: e.at, items: [e] });
    });
    return g;
});

const TABS = computed(() => {
    const all = [
        { key: 'occupants', label: 'Occupants', n: occupants.value.length },
        { key: 'pricing', label: 'Rent history', n: priceHistory.value.length },
        { key: 'collectors', label: 'Collectors', n: collectors.value.length },
        { key: 'reports', label: 'Issue log', n: shopReports.value.length },
        { key: 'activity', label: 'Activity log', n: log.value.length },
        {
            key: 'details',
            label: 'Details',
            n: undefined as number | undefined,
        },
    ];
    return props.tenantView
        ? all.filter((t) => ['details', 'pricing', 'activity'].includes(t.key))
        : isZoneManager.value
          ? all.filter((t) => !['reports', 'activity'].includes(t.key))
          : all;
});
const tab = ref<string>(props.tenantView ? 'details' : 'occupants');

const leaseId = computed(
    () => state.leases.find((l) => l.shopId === shop.value.id)?.id,
);
const cta = computed(() => {
    if (props.tenantView)
        return {
            l: 'Download lease',
            f: () => leaseId.value && void exportLeasePdf(leaseId.value),
        };
    if (shop.value.status === 'available')
        return {
            l: 'Rent this shop',
            f: () => openSheet('RentSheet', { shopId: shop.value.id }),
        };
    if (unpaid.value)
        return {
            l: 'Record payment',
            f: () => openSheet('PaySheet', { invoiceId: unpaid.value!.id }),
        };
    return {
        l: 'View lease',
        f: () => leaseId.value && push('MSubscriptionDetail', { leaseId: leaseId.value }),
    };
});
const card =
    'rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
const H = 'text-[11.5px] font-semibold tracking-wide text-[#737373] uppercase';
</script>

<template>
    <MPage :title="$t('Shop :a', { a: String(shop.code) })" :large="false">
        <template #trailing>
            <button
                class="p-1.5"
                :aria-label="$t('Share')"
                @click="shareLink(urlFor(tenantView ? 'tenant' : 'manager', tenantView ? 'my-shops' : 'shops', null, { shop: shop.id }), $t('Shop :a', { a: shop.code }))"
            >
                <Share :size="22" />
            </button>
        </template>

        <div class="space-y-4 px-4 pt-2 pb-6">
            <!-- Identity -->
            <section class="flex items-center gap-3.5 px-1">
                <div class="relative shrink-0">
                    <span
                        class="grid size-16 place-items-center rounded-2xl bg-[#0071e3] text-white"
                        ><Store :size="28"
                    /></span>
                    <span
                        class="absolute right-0 bottom-0 size-3.5 rounded-full border-2 border-white"
                        :class="shopStatusStyle[shop.status].dot"
                    />
                </div>
                <div class="min-w-0 flex-1">
                    <h1
                        class="text-[22px] leading-tight font-bold tracking-tight"
                    >
                        {{ $t('Shop :a', { a: String(shop.code) }) }}
                    </h1>
                    <p class="text-[13px] text-[#737373]">
                        {{ shop.complexName }} · {{ $tr(shop.block) }} ·
                        {{ $tr(shop.floor) }}
                    </p>
                    <span
                        class="mt-1.5 inline-flex h-6 items-center rounded-full px-2.5 text-[12px] font-semibold"
                        :class="shopStatusStyle[shop.status].badge"
                        >{{ $t(shopStatusStyle[shop.status].label) }}</span
                    >
                </div>
            </section>

            <MReportHero
                :label="$t('Monthly rent')"
                :pill="tenant ? tenant.contactName : $t('Vacant')"
                :value="formatFCFA(shop.monthlyRent)"
                :context="
                    lease
                        ? $t(':a days remaining · :b billing', {
                              a: String(left),
                              b: $t(lease.billingCycle),
                          })
                        : `${shop.areaSqm} m² · ${formatFCFA(Math.round(shop.monthlyRent / shop.areaSqm))} / m²`
                "
                :ring="lease ? leaseProgress(lease) : occupancyRate"
                :facts="[
                    {
                        label: $t('Rent per m²'),
                        value: formatFCFA(
                            Math.round(shop.monthlyRent / shop.areaSqm),
                        ),
                    },
                    {
                        label: $t('Current stay'),
                        value: lease ? human(currentStay) : '—',
                    },
                    { label: $t('Occupants'), value: occupants.length },
                ]"
            />

            <button
                v-if="tenant && !tenantView"
                :class="card"
                class="m-ripple flex w-full items-center gap-3 p-3.5 text-left"
                @click="push('MTenantDetail', { id: tenant!.id })"
            >
                <AvatarInitialsComponent
                    :name="tenant!.contactName"
                    size="md"
                    variant="solid"
                    class="shrink-0"
                />
                <span class="min-w-0 flex-1"
                    ><span class="block truncate text-[15px] font-semibold">{{
                        tenant!.contactName
                    }}</span
                    ><span class="block truncate text-[12.5px] text-[#737373]"
                        >{{ $t('Occupied by') }}</span
                    ></span
                >
                <ChevronRight :size="18" class="text-[#c4c6cc]" />
            </button>

            <!-- Tabs -->
            <div
                class="-mx-4 flex overflow-x-auto border-b border-black/10 px-4"
                role="tablist"
            >
                <button
                    v-for="x in TABS"
                    :key="x.key"
                    role="tab"
                    :aria-selected="tab === x.key"
                    class="relative flex shrink-0 items-center gap-1.5 px-3 py-3 text-[13.5px] font-semibold"
                    :class="tab === x.key ? 'text-[#0071e3]' : 'text-[#737373]'"
                    @click="tab = x.key"
                >
                    {{ $t(x.label)
                    }}<span
                        v-if="x.n !== undefined"
                        class="rounded-full bg-black/[.06] px-1.5 text-[11px] tabular-nums"
                        >{{ $tr(x.n) }}</span
                    >
                    <span
                        v-if="tab === x.key"
                        class="absolute inset-x-2 bottom-0 h-[2.5px] rounded-full bg-[#0071e3]"
                    />
                </button>
            </div>

            <!-- Occupants -->
            <template v-if="tab === 'occupants'">
                <section
                    v-if="occupants.length"
                    :class="card"
                    class="flex items-center gap-4 p-4"
                >
                    <div class="w-[130px] shrink-0">
                        <VueApexCharts
                            type="donut"
                            height="130"
                            :options="donutOptions"
                            :series="shares.map((r) => r.days)"
                        />
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 :class="H">{{ $t('Occupancy') }}</h3>
                        <ul class="mt-2 space-y-1.5">
                            <li
                                v-for="r in shares"
                                :key="r.label"
                                class="flex items-center justify-between gap-2 text-[12px]"
                            >
                                <span class="flex min-w-0 items-center gap-1.5"
                                    ><i
                                        class="size-2 shrink-0 rounded-full"
                                        :style="{ background: r.color }"
                                    /><span class="truncate">{{
                                        $t(r.label)
                                    }}</span></span
                                ><span
                                    class="shrink-0 font-semibold tabular-nums"
                                    >{{ $tr(human(r.days)) }}</span
                                >
                            </li>
                        </ul>
                    </div>
                </section>
                <div class="space-y-3">
                    <button
                        v-for="o in occupants"
                        :key="o.key"
                        :class="card"
                        class="block w-full p-3.5 text-left"
                        @click="
                            o.tenantId &&
                            push('MTenantDetail', { id: o.tenantId })
                        "
                    >
                        <div class="flex items-center gap-3">
                            <AvatarInitialsComponent
                                :name="o.name"
                                size="md"
                                variant="solid"
                                class="shrink-0"
                            />
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[15px] font-semibold">
                                    {{ o.name }}
                                </p>
                                <p class="text-[12px] text-[#737373]">
                                    {{ formatStart(o.from, o.startUnknown) }} →
                                    {{
                                        o.to ? formatDate(o.to) : $t('Today')
                                    }}
                                    · {{ $tr(human(dur(o))) }}
                                </p>
                            </div>
                        </div>
                        <div
                            class="mt-2.5 flex items-center justify-between gap-2"
                        >
                            <span
                                class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                :class="
                                    o.current
                                        ? 'bg-emerald-50 text-emerald-700'
                                        : 'bg-black/[.06] text-[#525252]'
                                "
                                >{{ $t(o.reason) }}</span
                            >
                            <span class="text-[13px] font-semibold tabular-nums"
                                >{{ formatFCFA(o.rent)
                                }}<span class="font-normal text-[#a3a3a3]">
                                    /{{ $t('mo') }}</span
                                ></span
                            >
                        </div>
                        <div
                            class="mt-2.5 h-1 overflow-hidden rounded-full bg-black/[.07]"
                        >
                            <div
                                class="h-full rounded-full"
                                :class="
                                    o.current ? 'bg-[#0071e3]' : 'bg-[#a3a3a3]'
                                "
                                :style="{
                                    width:
                                        Math.max(
                                            4,
                                            Math.round(
                                                (dur(o) /
                                                    Math.max(1, occupiedDays)) *
                                                    100,
                                            ),
                                        ) + '%',
                                }"
                            />
                        </div>
                    </button>
                    <p
                        v-if="!occupants.length"
                        :class="card"
                        class="px-4 py-12 text-center text-[13px] text-[#a3a3a3]"
                    >
                        {{ $t('This shop has never been occupied.') }}
                    </p>
                </div>
                <p class="px-1 text-[11.5px] text-[#a3a3a3]">
                    {{
                        $t(
                            'The current occupant comes from the live lease.',
                        )
                    }}
                </p>
            </template>

            <!-- Rent history -->
            <template v-if="tab === 'pricing'">
                <section class="px-1">
                    <div class="flex items-baseline justify-between gap-2">
                        <div>
                            <h3 :class="H">
                                {{ $t('Rent charged over time') }}
                            </h3>
                            <p class="text-[11.5px] text-[#a3a3a3]">
                                {{
                                    $t(
                                        'Monthly rent for this shop at each change',
                                    )
                                }}
                            </p>
                        </div>
                        <span
                            class="shrink-0 text-[12.5px] font-bold tabular-nums"
                            :class="
                                priceChange >= 0
                                    ? 'text-emerald-600'
                                    : 'text-rose-600'
                            "
                            >{{ priceChange > 0 ? '+' : ''
                            }}{{ priceChange }}%</span
                        >
                    </div>
                    <VueApexCharts
                        type="area"
                        height="160"
                        :options="priceOptions"
                        :series="priceSeries"
                    />
                </section>
                <section
                    :class="card"
                    class="divide-y divide-black/[.07] overflow-hidden"
                >
                    <div
                        v-for="p in priceHistory"
                        :key="p.at + p.rent"
                        class="flex items-center justify-between gap-3 px-4 py-3"
                    >
                        <div class="min-w-0">
                            <p class="text-[14px] font-semibold tabular-nums">
                                {{ formatFCFA(p.rent) }}
                            </p>
                            <p class="truncate text-[12px] text-[#737373]">
                                {{ formatDate(p.at) }} · {{ $t(p.reason) }}
                            </p>
                        </div>
                        <span
                            class="shrink-0 text-[12px] font-semibold tabular-nums"
                            :class="
                                p.delta > 0
                                    ? 'text-emerald-600'
                                    : p.delta < 0
                                      ? 'text-rose-600'
                                      : 'text-[#a3a3a3]'
                            "
                            >{{
                                p.delta
                                    ? `${p.delta > 0 ? '+' : ''}${p.pct}%`
                                    : $t('First price')
                            }}</span
                        >
                    </div>
                </section>
            </template>

            <!-- Collectors -->
            <template v-if="tab === 'collectors'">
                <p class="px-1 text-[12.5px] text-[#737373]">
                    {{
                        $t('Rent for this shop is collected by the manager of')
                    }}
                    <span class="font-semibold text-[#44474e]">{{
                        shop.complexName
                    }}</span
                    >.
                </p>
                <section
                    :class="card"
                    class="divide-y divide-black/[.07] overflow-hidden"
                >
                    <div
                        v-for="c in collectors"
                        :key="c.userId + c.from"
                        class="flex items-center gap-3 px-4 py-3"
                    >
                        <AvatarInitialsComponent
                            :name="userName(c.userId)"
                            size="md"
                            variant="solid"
                            class="shrink-0"
                        />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[14px] font-semibold">
                                {{ userName(c.userId) }}
                            </p>
                            <p class="text-[12px] text-[#737373]">
                                {{ formatDate(c.from) }} →
                                {{ c.to ? formatDate(c.to) : '—' }} ·
                                {{
                                    $tr(human(
                                        Math.max(
                                            0,
                                            daysBetween(c.from, c.to ?? TODAY),
                                        ),
                                    ))
                                }}
                            </p>
                        </div>
                        <span
                            class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold"
                            :class="
                                c.to
                                    ? 'bg-black/[.06] text-[#525252]'
                                    : 'bg-emerald-50 text-emerald-700'
                            "
                            >{{ c.to ? $t('Former') : $t('Current') }}</span
                        >
                    </div>
                    <p
                        v-if="!collectors.length"
                        class="px-4 py-12 text-center text-[13px] text-[#a3a3a3]"
                    >
                        {{ $t('No collector assigned.') }}
                    </p>
                </section>
            </template>

            <!-- Issue log -->
            <template v-if="tab === 'reports'">
                <p class="px-1 text-[12.5px] text-[#737373]">
                    {{
                        $t(':a open · :b logged in total', {
                            a: String(openReports),
                            b: String(shopReports.length),
                        })
                    }}
                </p>
                <div class="space-y-3">
                    <button
                        v-for="x in shopReports"
                        :key="x.id"
                        :class="card"
                        class="block w-full p-3.5 text-left"
                        @click="push('MIssueDetail', { issueId: x.id })"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <p
                                class="min-w-0 text-[14.5px] leading-5 font-semibold break-words"
                            >
                                {{ x.title }}
                            </p>
                            <span
                                class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                :style="{
                                    color: SEV[x.severity].color,
                                    background: SEV[x.severity].bg,
                                }"
                                >{{ $t(x.severity) }}</span
                            >
                        </div>
                        <p
                            v-if="x.detail"
                            class="mt-1 line-clamp-2 text-[12.5px] text-[#737373]"
                        >
                            {{ x.detail }}
                        </p>
                        <div
                            class="mt-2 flex items-center justify-between text-[12px] text-[#737373]"
                        >
                            <span class="flex items-center gap-1.5"
                                ><i
                                    class="size-2 rounded-full"
                                    :style="{ background: STAT[x.status] }"
                                />{{ $t(x.status) }} ·
                                {{ $t(x.category) }}</span
                            ><span class="tabular-nums">{{
                                formatDate(x.at)
                            }}</span>
                        </div>
                    </button>
                    <p
                        v-if="!shopReports.length"
                        :class="card"
                        class="px-4 py-12 text-center text-[13px] text-[#a3a3a3]"
                    >
                        {{ $t('No issues have been logged for this shop.') }}
                    </p>
                </div>
            </template>

            <!-- Activity log -->
            <section v-if="tab === 'activity'" :class="card" class="px-4 pb-4">
                <div v-for="g in logGroups" :key="g.date" class="pt-4">
                    <h3 :class="H" class="mb-2.5">{{ formatDate(g.date) }}</h3>
                    <ol>
                        <li
                            v-for="(e, i) in g.items"
                            :key="e.text + i"
                            class="relative flex gap-3 pb-3 last:pb-0"
                        >
                            <span
                                v-if="i < g.items.length - 1"
                                class="absolute top-9 left-4 h-[calc(100%-26px)] w-px bg-black/10"
                            />
                            <span
                                class="grid size-8 shrink-0 place-items-center rounded-full"
                                :style="{
                                    background: e.color + '1f',
                                    color: e.color,
                                }"
                                ><component :is="e.icon" :size="16"
                            /></span>
                            <div class="min-w-0 flex-1 pt-1">
                                <p
                                    class="text-[13.5px] leading-5 font-medium break-words"
                                >
                                    {{ $t(e.text) }}
                                </p>
                                <p class="text-[12px] text-[#737373]">
                                    {{ $tr(e.sub) }}
                                </p>
                            </div>
                        </li>
                    </ol>
                </div>
                <p
                    v-if="!log.length"
                    class="py-12 text-center text-[13px] text-[#a3a3a3]"
                >
                    {{ $t('Nothing recorded yet.') }}
                </p>
            </section>

            <!-- Details (side rail) -->
            <template v-if="tab === 'details'">
                <section :class="card" class="p-4">
                    <h2 :class="H">{{ $t('Shop details') }}</h2>
                    <dl class="mt-3 space-y-2 text-[13px]">
                        <div class="flex justify-between gap-3">
                            <dt class="text-[#737373]">
                                {{ $t('Space code') }}
                            </dt>
                            <dd class="font-medium">{{ shop.code }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-[#737373]">{{ $t('Zone') }}</dt>
                            <dd class="truncate font-medium">
                                {{ shop.complexName }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-[#737373]">{{ $t('Block') }}</dt>
                            <dd class="font-medium">{{ $tr(shop.block) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-[#737373]">{{ $t('Floor') }}</dt>
                            <dd class="font-medium">{{ $tr(shop.floor) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-[#737373]">
                                {{ $t('Surface area') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ shop.areaSqm }} m²
                            </dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-[#737373]">
                                {{ $t('Minimum months to pay') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ shop.minMonths ?? 3 }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-[#737373]">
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
                            class="rounded-lg bg-black/[.06] px-2 py-0.5 text-[12px] font-medium"
                            >{{ $tr(a) }}</span
                        >
                        <span
                            v-if="!shop.amenities.length"
                            class="text-[12px] text-[#a3a3a3]"
                            >{{ $t('No amenities listed.') }}</span
                        >
                    </div>
                </section>

                <section v-if="lease" :class="card" class="p-4">
                    <h2 :class="H">{{ $t('Lease') }}</h2>
                    <p class="mt-2 text-[14px] font-semibold">
                        {{ formatStart(lease.startDate, lease.startUnknown) }} →
                        {{ formatDate(lease.endDate) }}
                    </p>
                    <div
                        class="mt-2.5 h-2 overflow-hidden rounded-full bg-black/[.07]"
                    >
                        <i
                            class="block h-full rounded-full bg-[#0071e3]"
                            :style="{ width: leaseProgress(lease) + '%' }"
                        />
                    </div>
                    <p class="mt-2 text-[12.5px] text-[#737373]">
                        {{
                            $t(':a days remaining · :b billing', {
                                a: String(left),
                                b: $t(lease.billingCycle),
                            })
                        }}
                    </p>
                </section>

                <section class="px-1">
                    <div class="flex items-baseline justify-between">
                        <div>
                            <h2 :class="H">{{ $t('Rent collected') }}</h2>
                            <p class="text-[11.5px] text-[#a3a3a3]">
                                {{ $t('Last 6 months') }}
                            </p>
                        </div>
                        <span
                            class="text-[13px] font-bold text-[#0071e3] tabular-nums"
                            >{{
                                formatFCFA(
                                    monthSeries.reduce((a, b) => a + b, 0),
                                )
                            }}</span
                        >
                    </div>
                    <VueApexCharts
                        type="area"
                        height="140"
                        :options="collectedChart"
                        :series="[
                            { name: trans('Collected'), data: monthSeries },
                        ]"
                    />
                </section>

                <section :class="card" class="p-4">
                    <h2 :class="H">{{ $t('Zone') }}</h2>
                    <template v-if="zone">
                        <p class="mt-2 text-[14px] font-semibold">
                            {{ zone.name }}
                        </p>
                        <p class="text-[12.5px] text-[#737373]">
                            {{ zone.address }} · {{ zone.town }}
                        </p>
                        <p v-if="zone.lat !== null && zone.lng !== null" class="text-[11.5px] text-[#a3a3a3] tabular-nums">
                            {{ zone.lat.toFixed(4) }}, {{ zone.lng.toFixed(4) }}
                        </p>
                        <div class="mt-3 flex items-center gap-2 text-[13px]">
                            <UserRound :size="14" class="text-[#a3a3a3]" /><span
                                class="text-[#737373]"
                                >{{ $t('Collector') }}</span
                            ><span class="ml-auto font-medium">{{
                                manager?.name ?? $t('Unassigned')
                            }}</span>
                        </div>
                    </template>
                    <p v-else class="mt-2 text-[13px] text-[#a3a3a3]">
                        {{ shop.complexName }}
                    </p>
                </section>
            </template>
        </div>

        <template #bottom>
            <div class="bg-[#f5f5f5] px-4 pt-3 pb-3 shadow-[0_-1px_0_#e5e5e5]">
                <button
                    class="h-12 w-full rounded-2xl bg-[#0071e3] text-[15px] font-semibold text-white transition active:bg-[#0062c4]"
                    @click="cta.f()"
                >
                    {{ $t(cta.l) }}
                </button>
            </div>
        </template>
    </MPage>
</template>
