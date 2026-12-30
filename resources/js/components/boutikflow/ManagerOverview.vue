<script setup lang="ts">
import {
    ArrowRight,
    Banknote,
    Building2,
    Check,
    ChevronDown,
    Plus,
    UserPlus,
} from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import { actingUser, can, isZoneManager, visibleZones } from './access';
import { dateLocale } from '@/lib/dateLocale';
import { users } from './usersData';
import type { ApexOptions } from 'apexcharts';
import VueApexCharts from 'vue3-apexcharts';
import { C, baseOptions, compact, monthLabel } from './chartTheme';
import { TODAY } from './shared';
import StatStrip from './StatStrip.vue';
import type { ComplexId, ShopStatus } from './types';
import {
    visibleComplexes,
    formatFCFA,
    useBoutikFlowStore,
} from './useBoutikFlowStore';

const {
    selectedComplex,
    kpis,
    filteredShops,
    priorityDebtors,
    managerTab,
    isAddShopModalOpen,
    openRentShopModal,
    openShopDrawer,
    openPaymentDrawer,
    getTenantById,
    state,
} = useBoutikFlowStore();

// Only the five most urgent debtors; the full list is on the Invoices page
const topDebtors = computed(() => priorityDebtors.value.slice(0, 5));

// ── Money collected by each zone manager (to date) ──
const collectorRows = computed(() => {
    const byManager = new Map<
        string,
        { id: string; zones: string[]; collected: number; billed: number }
    >();
    visibleZones.value.forEach((z) => {
        const row = byManager.get(z.managerId) ?? {
            id: z.managerId,
            zones: [],
            collected: 0,
            billed: 0,
        };
        row.zones.push(z.name);
        row.collected += state.receipts
            .filter((x) => x.complexName === z.name)
            .reduce((a, x) => a + x.amountPaid, 0);
        row.billed += state.invoices
            .filter((i) => i.complexName === z.name)
            .reduce((a, i) => a + i.amountDue, 0);
        byManager.set(z.managerId, row);
    });
    return [...byManager.values()]
        .map((r) => ({
            ...r,
            name: users.find((u) => u.id === r.id)?.name ?? trans('Unassigned'),
            pct: r.billed
                ? Math.min(100, Math.round((r.collected / r.billed) * 100))
                : 0,
        }))
        .sort((a, b) => b.collected - a.collected)
        .slice(0, 7);
});
const collectorTotal = computed(() =>
    collectorRows.value.reduce((a, r) => a + r.collected, 0),
);

// ── Shop floor donut ──
const STATUS_COLOR: Record<ShopStatus, string> = {
    paid: C.green,
    due_soon: C.orange,
    overdue: C.red,
    available: C.grey,
};
const STATUS_ROWS: { key: ShopStatus; label: string; color: string }[] = [
    { key: 'paid', label: 'Paid', color: C.green },
    { key: 'due_soon', label: 'Partial / due', color: C.orange },
    { key: 'overdue', label: 'Overdue', color: C.red },
    { key: 'available', label: 'Available', color: C.grey },
];
const donutSeries = computed(() =>
    STATUS_ROWS.map(
        (r) =>
            displayedFloorShops.value.filter((s) => s.status === r.key).length,
    ),
);
const donutOptions = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'donut', height: 120 },
        labels: STATUS_ROWS.map((r) => r.label),
        colors: STATUS_ROWS.map((r) => r.color),
        stroke: { width: 2, colors: ['#fff'] },
        legend: { show: false },
        plotOptions: {
            pie: {
                donut: {
                    size: '70%',
                    labels: {
                        show: true,
                        name: { show: false },
                        value: {
                            fontSize: '16px',
                            fontWeight: 600,
                            offsetY: 6,
                        },
                        total: {
                            show: true,
                            showAlways: true,
                            label: 'Units',
                            fontSize: '10px',
                            formatter: () =>
                                String(displayedFloorShops.value.length),
                        },
                    },
                },
            },
        },
    }),
);

// ── Floor stats ──
const floorStats = computed(() => {
    const all = displayedFloorShops.value;
    const occ = all.filter((s) => s.status !== 'available');
    const area = all.reduce((a, s) => a + s.areaSqm, 0);
    const roll = occ.reduce((a, s) => a + s.monthlyRent, 0);
    const vacant = all
        .filter((s) => s.status === 'available')
        .reduce((a, s) => a + s.monthlyRent, 0);
    return [
        {
            label: 'Occupancy',
            value: `${all.length ? Math.round((occ.length / all.length) * 100) : 0}%`,
            note: `${occ.length}/${all.length}`,
        },
        { label: 'Rent roll', value: formatFCFA(roll), note: '/ month' },
        {
            label: 'Vacancy loss',
            value: formatFCFA(vacant),
            note: '/ month',
            tone: vacant ? 'text-[#FF9500]' : '',
        },
        {
            label: 'Rent per m²',
            value: formatFCFA(
                Math.round(
                    roll /
                        Math.max(
                            1,
                            occ.reduce((a, s) => a + s.areaSqm, 0),
                        ),
                ),
            ),
            note: trans(':a m² total', { a: String(area) }),
        },
    ];
});

// ── Header: greeting for the signed-in user and the current billing month ──
const greeting = computed(() => {
    const h = new Date().getHours();
    const first = actingUser.value.name.split(' ')[0];
    const hello =
        h < 12
            ? trans('Good morning')
            : h < 18
              ? trans('Good afternoon')
              : trans('Good evening');
    return first ? `${hello}, ${first}` : hello;
});
const cycleLabel = computed(
    () =>
        `${new Date().toLocaleDateString(dateLocale(), { month: 'long', year: 'numeric' })} ${trans('billing cycle')}`,
);

// ── Recent tenant connections (last sign-in of each tenant account) ──
const ago = (m: number) =>
    m < 5
        ? 'Online now'
        : m < 60
          ? trans(':a min ago', { a: String(m) })
          : m < 1440
            ? trans(':a h ago', { a: String(Math.round(m / 60)) })
            : trans(':a d ago', { a: String(Math.round(m / 1440)) });
const recentTenants = computed(() =>
    state.tenants
        .filter((t) => t.lastSeen)
        .map((t) => ({
            t,
            min: Math.max(
                0,
                Math.round((Date.now() - Date.parse(t.lastSeen!)) / 60000),
            ),
        }))
        .sort((a, b) => a.min - b.min)
        .slice(0, 4),
);

// ── 12-month collection chart ──
const months = computed(() => {
    const [y, m] = TODAY.split('-').map(Number);
    return Array.from({ length: 12 }, (_, i) => {
        const d = new Date(y, m - 1 - (11 - i), 1);
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    });
});
const collectedSeries = computed(() =>
    months.value.map((ym) =>
        state.receipts
            .filter((r) => r.paidAt.slice(0, 7) === ym)
            .reduce((a, r) => a + r.amountPaid, 0),
    ),
);
const billedSeries = computed(() =>
    months.value.map((ym) =>
        state.invoices
            .filter((i) => i.dueDate.slice(0, 7) === ym)
            .reduce((a, i) => a + i.amountDue, 0),
    ),
);
const yearTotal = computed(() =>
    collectedSeries.value.reduce((a, b) => a + b, 0),
);
const chartSeries = computed(() => [
    { name: trans('Collected'), type: 'area', data: collectedSeries.value },
    { name: trans('Billed'), type: 'line', data: billedSeries.value },
]);
const chartOptions = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'line', height: 150, zoom: { enabled: false } },
        colors: [C.accent, C.orange],
        stroke: { width: [3, 2], curve: 'smooth', dashArray: [0, 5] },
        fill: {
            type: ['gradient', 'solid'],
            gradient: {
                shadeIntensity: 1,
                opacityFrom: 0.28,
                opacityTo: 0.02,
                stops: [0, 95],
            },
        },
        markers: { size: 0, hover: { size: 5 } },
        xaxis: {
            categories: months.value.map(monthLabel),
            axisBorder: { show: false },
            axisTicks: { show: false },
            labels: { style: { fontSize: '11px' } },
        },
        yaxis: {
            labels: {
                formatter: (v: number) => compact(v),
                style: { fontSize: '11px' },
            },
        },
        legend: { show: false },
        tooltip: {
            shared: true,
            y: { formatter: (v: number) => formatFCFA(v) },
        },
    }),
);

const activeBlockFilter = ref<'all' | 'Block A' | 'Block B'>('all');

const displayedFloorShops = computed(() => {
    if (activeBlockFilter.value === 'all') return filteredShops.value;
    return filteredShops.value.filter(
        (s) => s.block === activeBlockFilter.value,
    );
});

const statusStyles: Record<
    ShopStatus,
    {
        card: string;
        dot: string;
        badge: string;
        label: string;
    }
> = {
    paid: {
        card: 'border-emerald-200/90 bg-bf-surface hover:border-emerald-400 hover:shadow-md',
        dot: 'bg-emerald-500',
        badge: 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-600/15',
        label: 'Paid',
    },
    due_soon: {
        card: 'border-amber-200/90 bg-amber-50/25 hover:border-amber-400 hover:shadow-md',
        dot: 'bg-[#FF9500]',
        badge: 'bg-amber-50 text-amber-800 ring-1 ring-amber-600/20',
        label: 'Partial / Due',
    },
    overdue: {
        card: 'border-rose-200/90 bg-rose-50/35 hover:border-rose-400 hover:shadow-md',
        dot: 'bg-[#FF3B30]',
        badge: 'bg-rose-50 text-rose-700 ring-1 ring-rose-600/20',
        label: 'Overdue',
    },
    available: {
        card: 'border-dashed border-slate-300 bg-slate-50/70 hover:border-bf-accent hover:bg-blue-50/30',
        dot: 'bg-slate-400',
        badge: 'bg-slate-100 text-slate-600 ring-1 ring-slate-300/70',
        label: 'Available',
    },
};

const complexOptions: { id: ComplexId; label: string }[] = [
    { id: 'all', label: 'All Complexes (2)' },
    ...visibleComplexes.value.map((c) => ({
        id: c.id as ComplexId,
        label: c.name,
    })),
];
</script>

<template>
    <div class="space-y-7">
        <!-- Page header (card-less, same pattern as the other pages) -->
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="flex items-center gap-2 text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
                >
                    <span
                        class="h-1.5 w-1.5 rounded-full bg-emerald-500"
                    />{{ $tr(cycleLabel) }}
                </p>
                <h1
                    class="text-[28px] font-semibold tracking-tight text-slate-900"
                >
                    {{ greeting }}
                </h1>
                <p class="text-sm text-slate-500">
                    {{
                        $t(
                            'Occupancy, rent collection and arrears across your retail galleries.',
                        )
                    }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative">
                    <Building2
                        class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                    />
                    <select
                        v-model="selectedComplex"
                        :aria-label="$t('Select commercial complex')"
                        class="h-9 cursor-pointer appearance-none rounded-xl border border-transparent bg-transparent pr-9 pl-9 text-[13px] font-medium text-slate-700 transition hover:bg-slate-100 focus:border-bf-accent focus:outline-none"
                    >
                        <option
                            v-for="opt in complexOptions"
                            :key="opt.id"
                            :value="opt.id"
                        >
                            {{ $tr(opt.label) }}
                        </option>
                    </select>
                    <ChevronDown
                        class="pointer-events-none absolute top-1/2 right-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                    />
                </div>
                <button
                    v-if="!isZoneManager"
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-slate-100 px-3.5 py-2 text-sm font-semibold text-slate-900 transition hover:bg-slate-300/50"
                    @click="isAddShopModalOpen = true"
                >
                    <Plus class="h-4 w-4 text-slate-500" />{{ $t('Add shop') }}
                </button>
                <button
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-bf-accent px-4 py-2 text-sm font-semibold text-white transition hover:bg-bf-accent-hover"
                    @click="openRentShopModal()"
                >
                    <UserPlus class="h-4 w-4" />{{ $t('Rent shop') }}
                </button>
            </div>
        </div>

        <!-- KPI strip (editorial, no cards) -->
        <StatStrip
            :lead="{
                label: 'Monthly rent collected',
                value: formatFCFA(kpis.totalCollected),
                note: $t(':a% of :b', { a: String(kpis.collectionRate), b: formatFCFA(kpis.totalExpected) }),
                tone: 'text-bf-accent',
                onClick: () => (managerTab = 'receipts'),
            }"
            :items="[
                {
                    label: 'Occupancy',
                    value: `${kpis.occupiedCount} / ${kpis.totalShops}`,
                    note: `${kpis.occupancyPercent}%`,
                    onClick: () => (managerTab = 'shops'),
                },
                {
                    label: 'Overdue arrears',
                    value: formatFCFA(kpis.totalArrears),
                    note: $t(':a late', { a: String(kpis.overdueCount) }),
                    tone: 'text-[#FF3B30]',
                    onClick: () => (managerTab = 'billing'),
                },
                {
                    label: 'Active tenants',
                    value: kpis.activeTenantCount,
                    note: $t('+:a this month', { a: String(kpis.newLeasesThisMonth) }),
                    onClick: () => (managerTab = 'tenants'),
                },
                {
                    label: 'Available units',
                    value: kpis.availableCount,
                    note: 'ready to lease',
                    onClick: () => (managerTab = 'shops'),
                },
            ]"
        />

        <!-- Collection trend, full width -->
        <section class="border-b border-slate-200/70 pb-6">
            <div class="mb-2 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2
                        class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                    >
                        {{ $t('Rent collection · last 12 months') }}
                    </h2>
                    <p class="mt-1 text-[12.5px] text-slate-500">
                        {{
                            $t(':a collected against what was billed.', {
                                a: String(formatFCFA(yearTotal)),
                            })
                        }}
                    </p>
                </div>
                <div class="flex items-center gap-4 text-[12px] text-slate-600">
                    <span class="inline-flex items-center gap-1.5"
                        ><i class="h-2 w-2 rounded-full bg-bf-accent" />{{
                            $t('Collected')
                        }}</span
                    >
                    <span class="inline-flex items-center gap-1.5"
                        ><i
                            class="h-0 w-4 border-t-2 border-dashed border-[#FF9500]"
                        />{{ $t('Billed') }}</span
                    >
                </div>
            </div>
            <VueApexCharts
                type="line"
                height="150"
                :options="chartOptions"
                :series="chartSeries"
            />
        </section>

        <!-- Interactive 60 / 40 Split Section -->
        <section class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            <!-- LEFT: portfolio status — donut + compact unit map -->
            <div class="space-y-6 self-start lg:col-span-7">
                <div
                    class="rounded-2xl border border-slate-200 bg-bf-surface p-4 shadow-[0_2px_10px_-3px_rgba(15,23,42,0.06)]"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <div>
                            <h2
                                class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                            >
                                {{ $t('Shop floor') }}
                            </h2>
                            <p class="mt-0.5 text-[12.5px] text-slate-500">
                                {{
                                    $t(':a units · click a unit to open it', {
                                        a: String(displayedFloorShops.length),
                                    })
                                }}
                            </p>
                        </div>
                        <div
                            class="inline-flex items-center rounded-xl bg-slate-100 p-1 text-xs font-medium"
                        >
                            <button
                                v-for="blk in [
                                    'all',
                                    'Block A',
                                    'Block B',
                                ] as const"
                                :key="blk"
                                type="button"
                                class="rounded-lg px-2.5 py-1 transition-all"
                                :class="
                                    activeBlockFilter === blk
                                        ? 'bg-white text-slate-900 shadow-2xs'
                                        : 'text-slate-500 hover:text-slate-800'
                                "
                                @click="activeBlockFilter = blk"
                            >
                                {{ blk === 'all' ? $t('All') : blk }}
                            </button>
                        </div>
                    </div>

                    <div
                        class="mt-1 grid grid-cols-1 items-center gap-3 sm:grid-cols-[120px_minmax(0,1fr)]"
                    >
                        <div>
                            <VueApexCharts
                                type="donut"
                                height="120"
                                :options="donutOptions"
                                :series="donutSeries"
                            />
                        </div>
                        <div>
                            <ul
                                class="mb-2 grid grid-cols-2 gap-x-4 gap-y-1 text-[11.5px] text-slate-600"
                            >
                                <li
                                    v-for="(l, i) in STATUS_ROWS"
                                    :key="l.key"
                                    class="flex items-center justify-between gap-2"
                                >
                                    <span
                                        class="inline-flex items-center gap-1.5"
                                        ><i
                                            class="h-2 w-2 rounded-full"
                                            :style="{ background: l.color }"
                                        />{{ $tr(l.label) }}</span
                                    >
                                    <b
                                        class="font-semibold text-slate-900 tabular-nums"
                                        >{{ donutSeries[i] }}</b
                                    >
                                </li>
                            </ul>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="shop in displayedFloorShops"
                                    :key="shop.id"
                                    type="button"
                                    class="rounded-md border px-1.5 py-0.5 font-mono text-[10.5px] font-semibold text-slate-800 transition hover:-translate-y-0.5 focus:ring-2 focus:ring-bf-accent/30 focus:outline-none"
                                    :style="{
                                        borderColor:
                                            STATUS_COLOR[shop.status] + '66',
                                        background:
                                            STATUS_COLOR[shop.status] + '14',
                                    }"
                                    :title="`${shop.code} · ${$tr(statusStyles[shop.status].label)}${shop.tenantId ? ' · ' + getTenantById(shop.tenantId)?.contactName : ''}`"
                                    @click="openShopDrawer(shop.id)"
                                >
                                    {{ shop.code }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <dl
                        class="mt-4 grid grid-cols-2 border-t border-slate-100 pt-3 sm:grid-cols-4"
                    >
                        <div
                            v-for="(f, i) in floorStats"
                            :key="f.label"
                            class="px-3 first:pl-0"
                            :class="i ? 'sm:border-l sm:border-slate-100' : ''"
                        >
                            <dt class="text-[11px] font-medium text-slate-500">
                                {{ $tr(f.label) }}
                            </dt>
                            <dd
                                class="mt-1 text-[14px] leading-tight font-semibold tabular-nums"
                                :class="f.tone || 'text-slate-900'"
                            >
                                {{ $tr(f.value)
                                }}<span
                                    class="ml-1 text-[11px] font-normal text-slate-400"
                                    >{{ $tr(f.note) }}</span
                                >
                            </dd>
                        </div>
                    </dl>
                </div>

                <!-- Recent tenant connections -->
                <div class="border-t border-slate-200/70 pt-6">
                    <div class="flex items-center justify-between gap-2 pb-3">
                        <div>
                            <h2
                                class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                            >
                                {{ $t('Recent connections') }}
                            </h2>
                            <p class="mt-0.5 text-[12.5px] text-slate-500">
                                {{
                                    $t(
                                        'Tenants who last signed in to the portal',
                                    )
                                }}
                            </p>
                        </div>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 text-[12px] font-medium text-bf-accent hover:underline"
                            @click="managerTab = 'tenants'"
                        >
                            {{ $t('All tenants')
                            }}<ArrowRight class="h-3.5 w-3.5" />
                        </button>
                    </div>
                    <ul
                        class="divide-y divide-slate-100 border-t border-slate-100"
                    >
                        <li
                            v-for="r in recentTenants"
                            :key="r.t.id"
                            class="flex items-center gap-3 py-2.5"
                        >
                            <div class="relative">
                                <AvatarInitialsComponent
                                    :name="r.t.contactName"
                                    size="sm"
                                    variant="soft"
                                /><span
                                    class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full border-2 border-white"
                                    :class="
                                        r.min < 5
                                            ? 'bg-emerald-500'
                                            : 'bg-slate-300'
                                    "
                                />
                            </div>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="truncate text-[13px] font-medium text-slate-900"
                                >
                                    {{ r.t.contactName }}
                                </p>
                                <p
                                    class="truncate text-[11.5px] text-slate-400"
                                >
                                    {{ r.t.phone }}
                                </p>
                            </div>
                            <span
                                class="shrink-0 text-[12px] font-medium tabular-nums"
                                :class="
                                    r.min < 5
                                        ? 'text-emerald-600'
                                        : 'text-slate-500'
                                "
                                >{{ $tr(ago(r.min)) }}</span
                            >
                        </li>
                    </ul>
                </div>
            </div>

            <!-- RIGHT: debtors watchlist -->
            <div
                class="self-start lg:col-span-5 lg:border-l lg:border-slate-200/70 lg:pl-8"
            >
                <div class="flex items-center justify-between gap-2 pb-3">
                    <div>
                        <h2
                            class="flex items-center gap-2 text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                        >
                            {{ $t('Debtors watchlist')
                            }}<span
                                class="rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-[#FF3B30] tabular-nums"
                                >{{ priorityDebtors.length }}</span
                            >
                        </h2>
                        <p class="mt-0.5 text-[12.5px] text-slate-500">
                            {{ $t('Ranked by days overdue and balance') }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 text-[12px] font-medium text-bf-accent hover:underline"
                        @click="managerTab = 'billing'"
                    >
                        {{ $t('All invoices')
                        }}<ArrowRight class="h-3.5 w-3.5" />
                    </button>
                </div>

                <ul
                    v-if="priorityDebtors.length"
                    class="divide-y divide-slate-100 border-t border-slate-100"
                >
                    <li
                        v-for="item in topDebtors"
                        :key="item.invoice.id"
                        class="group flex items-center gap-3 py-2.5"
                    >
                        <AvatarInitialsComponent
                            :name="item.tenant?.contactName ?? 'Tenant'"
                            size="sm"
                            variant="soft"
                        />
                        <div class="min-w-0 flex-1">
                            <p
                                class="truncate text-[13px] font-medium text-slate-900"
                            >
                                {{ item.tenant?.contactName }}
                            </p>
                            <p
                                class="mt-0.5 flex items-center gap-1.5 text-[11.5px] text-slate-400"
                            >
                                <span
                                    class="rounded bg-slate-100 px-1.5 font-mono font-semibold text-slate-600"
                                    >{{ item.invoice.shopCode }}</span
                                >
                                <span
                                    :class="
                                        item.invoice.daysLate > 0
                                            ? 'font-medium text-[#FF3B30]'
                                            : 'font-medium text-[#FF9500]'
                                    "
                                    >{{
                                        item.invoice.daysLate > 0
                                            ? $t(':ad overdue', { a: String(item.invoice.daysLate) })
                                            : $t('Partial')
                                    }}</span
                                >
                                <span class="truncate"
                                    >· {{ $tr(item.invoice.periodLabel) }}</span
                                >
                            </p>
                        </div>
                        <p
                            class="shrink-0 text-[13px] font-semibold tabular-nums"
                            :class="
                                item.invoice.daysLate > 0
                                    ? 'text-[#FF3B30]'
                                    : 'text-amber-700'
                            "
                        >
                            {{ formatFCFA(item.balance) }}
                        </p>
                        <button
                            type="button"
                            class="grid h-8 w-8 shrink-0 place-items-center rounded-lg text-slate-400 transition hover:bg-bf-accent/10 hover:text-bf-accent"
                            :title="$t('Record payment')"
                            :aria-label="$t('Record payment for :a', { a: String(item.tenant?.contactName) })"
                            @click="openPaymentDrawer(item.invoice.id)"
                        >
                            <Banknote class="h-4 w-4" />
                        </button>
                    </li>
                </ul>

                <div
                    v-else
                    class="flex flex-col items-center border-t border-slate-100 py-10 text-center"
                >
                    <div
                        class="grid h-10 w-10 place-items-center rounded-full bg-emerald-50 text-emerald-600"
                    >
                        <Check class="h-5 w-5" />
                    </div>
                    <p class="mt-3 text-sm font-semibold text-slate-900">
                        {{ $t('No overdue arrears') }}
                    </p>
                    <p class="mt-1 max-w-xs text-xs text-slate-500">
                        {{
                            $t(
                                'Every tenant in this complex is up to date on rent.',
                            )
                        }}
                    </p>
                </div>

                <!-- Collected by zone managers -->
                <div class="mt-8 border-y border-slate-200 py-6">
                    <div class="mb-3 flex items-end justify-between gap-3">
                        <div>
                            <h2
                                class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                            >
                                {{ $t('Collected by zone managers') }}
                            </h2>
                            <p class="mt-0.5 text-[12.5px] text-slate-500">
                                {{
                                    $t(':a collected to date', {
                                        a: String(formatFCFA(collectorTotal)),
                                    })
                                }}
                            </p>
                        </div>
                        <button
                            v-if="!isZoneManager && can('View reports')"
                            type="button"
                            class="inline-flex items-center gap-1 text-[12px] font-medium text-bf-accent hover:underline"
                            @click="managerTab = 'collections'"
                        >
                            {{ $t('Report') }}<ArrowRight class="h-3.5 w-3.5" />
                        </button>
                    </div>
                    <table
                        v-if="collectorRows.length"
                        class="w-full text-[13px]"
                    >
                        <thead
                            class="text-[11px] tracking-wide text-slate-400 uppercase"
                        >
                            <tr class="border-b border-slate-100">
                                <th class="py-2 text-left font-medium">
                                    {{ $t('Manager') }}
                                </th>
                                <th class="py-2 text-right font-medium">
                                    {{ $t('Collected') }}
                                </th>
                                <th class="py-2 pl-4 text-left font-medium">
                                    {{ $t('vs billed') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="r in collectorRows" :key="r.id">
                                <td class="py-2.5">
                                    <div class="flex items-center gap-2.5">
                                        <AvatarInitialsComponent
                                            :name="r.name"
                                            size="sm"
                                            variant="soft"
                                        />
                                        <div class="min-w-0">
                                            <p
                                                class="truncate font-medium text-slate-900"
                                            >
                                                {{ r.name }}
                                            </p>
                                            <p
                                                class="truncate text-[11.5px] text-slate-400"
                                            >
                                                {{ r.zones.join(' · ') }}
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td
                                    class="py-2.5 text-right font-semibold text-slate-900 tabular-nums"
                                >
                                    {{ formatFCFA(r.collected) }}
                                </td>
                                <td class="py-2.5 pl-4">
                                    <div
                                        class="h-1.5 w-16 rounded-full bg-slate-200"
                                    >
                                        <div
                                            class="h-full rounded-full"
                                            :class="
                                                r.pct >= 90
                                                    ? 'bg-emerald-500'
                                                    : r.pct >= 60
                                                      ? 'bg-bf-accent'
                                                      : 'bg-amber-500'
                                            "
                                            :style="{ width: r.pct + '%' }"
                                        />
                                    </div>
                                    <p
                                        class="mt-0.5 text-[11px] text-slate-400 tabular-nums"
                                    >
                                        {{ r.pct }}%
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p
                        v-else
                        class="py-6 text-center text-[12.5px] text-slate-400"
                    >
                        {{ $t('No zone managers yet.') }}
                    </p>
                </div>
            </div>
        </section>
    </div>
</template>
