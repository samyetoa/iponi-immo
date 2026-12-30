<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { tr } from '@/lib/locale';
import { dateLocale } from '@/lib/dateLocale';
import {
    ArrowRight,
    Banknote,
    ChevronDown,
    ChevronRight,
    Calendar,
    CalendarDays,
    Download,
    FileSpreadsheet,
    Mail,
    MapPin,
    Phone,
    Printer,
    Search,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import {
    TODAY,
    btnGhost,
    btnPrimary,
    card,
    formatDate,
    inputCls,
} from './shared';
import PaginationComponent from './PaginationComponent.vue';
import PrintReportMenu from './PrintReportMenu.vue';
import StatStrip from './StatStrip.vue';
import type { ApexOptions } from 'apexcharts';
import VueApexCharts from 'vue3-apexcharts';
import { C, baseOptions } from './chartTheme';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';
import { users } from './usersData';
import { visibleZones } from './access';
import { zones } from './zonesData';

const { state, openReceiptModal, pushToast } = useBoutikFlowStore();

// ── Period ──
const monthLabel = (k: string) =>
    k.length === 4
        ? k
        : new Date(`${k}-01T00:00:00`).toLocaleDateString(dateLocale(), {
        month: 'long',
        year: 'numeric',
    });
const periods = computed(() =>
    [...new Set(state.receipts.map((r) => r.paidAt.slice(0, 7)))]
        .sort()
        .reverse(),
);
// 'all', a year ('2026') or a month ('2026-11'); the year and month fields below edit it.
const period = ref<string>('all');
const inPeriod = (date: string) =>
    period.value === 'all' || date.startsWith(period.value);
const years = computed(() => [...new Set(periods.value.map((p) => p.slice(0, 4)))]);
const yearSel = computed({
    get: () => (period.value === 'all' ? 'all' : period.value.slice(0, 4)),
    set: (y: string) => {
        period.value = y;
    },
});
const monthsOfYear = computed(() =>
    periods.value.filter((p) => yearSel.value === 'all' || p.startsWith(yearSel.value)),
);
const monthSel = computed({
    get: () => (period.value.length === 7 ? period.value : 'all'),
    set: (m: string) => {
        period.value = m === 'all' ? yearSel.value : m;
    },
});

// ── Who collected what ──
const UNASSIGNED = '__none';
// A tenant can pay the zone manager or an administrator: the money belongs to whoever issued the receipt.
const collectorOfReceipt = (r: { issuedById?: string }) =>
    r.issuedById || UNASSIGNED;
const zoneIdByName = (name: string) => zones.find((z) => z.name === name)?.id;

const rows = computed(() => {
    const map = new Map<
        string,
        {
            id: string;
            receipts: typeof state.receipts;
            zoneIds: Set<string>;
        }
    >();
    const get = (id: string) => {
        if (!map.has(id))
            map.set(id, { id, receipts: [], zoneIds: new Set() });
        return map.get(id)!;
    };
    visibleZones.value.forEach((z) => get(z.managerId).zoneIds.add(z.id)); // every zone manager appears, even with 0
    state.receipts
        .filter((r) => inPeriod(r.paidAt))
        .forEach((r) => {
            const g = get(collectorOfReceipt(r));
            g.receipts.push(r);
            const z = zones.find((x) => x.name === r.complexName);
            if (z) g.zoneIds.add(z.id);
        });
    const grand = [...map.values()].reduce(
        (a, g) => a + g.receipts.reduce((b, r) => b + r.amountPaid, 0),
        0,
    );
    return [...map.values()]
        .map((g) => {
            const collected = g.receipts.reduce((a, r) => a + r.amountPaid, 0);
            const byMethod = (m: string) =>
                g.receipts
                    .filter((r) => r.paymentMethod === m)
                    .reduce((a, r) => a + r.amountPaid, 0);
            const user = users.find((u) => u.id === g.id);
            return {
                ...g,
                name: user?.name ?? trans('No collector (online)'),
                role: user?.role ?? '—',
                zones: zones.filter((z) => g.zoneIds.has(z.id)),
                collected,
                cash: byMethod('Cash'),
                momo: byMethod('Mobile Money'),
                bank: byMethod('Bank Transfer'),
                // Share of everything collected (billed amounts are a target of the zones, not of one collector).
                pct: grand ? Math.round((collected / grand) * 100) : 0,
                average: g.receipts.length ? Math.round(collected / g.receipts.length) : 0,
            };
        })
        .sort((a, b) => b.collected - a.collected);
});

const q = ref('');
const shown = computed(() => {
    const s = q.value.trim().toLowerCase();
    return rows.value.filter(
        (r) =>
            !s ||
            `${r.name} ${r.zones.map((z) => z.name).join(' ')}`
                .toLowerCase()
                .includes(s),
    );
});
const total = computed(() => rows.value.reduce((a, r) => a + r.collected, 0));
const billedTotal = computed(() => {
    const names = new Set(visibleZones.value.map((z) => z.name));
    return state.invoices
        .filter((i) => inPeriod(i.dueDate) && names.has(i.complexName))
        .reduce((a, i) => a + i.amountDue, 0);
});
const cashTotal = computed(() => rows.value.reduce((a, r) => a + r.cash, 0));
const top = computed(() => rows.value.find((r) => r.collected > 0));
const share = (n: number) =>
    total.value ? Math.round((n / total.value) * 100) : 0;

// ── Expand ──
const expanded = ref<Set<string>>(new Set());
const toggle = (id: string) => {
    const n = new Set(expanded.value);
    n.has(id) ? n.delete(id) : n.add(id);
    expanded.value = n;
};
watch(period, () => {
    expanded.value = new Set();
});

// ── Selection (bulk) ──
const selected = ref<Set<string>>(new Set());
const allIds = computed(() => shown.value.map((r) => r.id));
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
const selectedRows = computed(() =>
    rows.value.filter((r) => selected.value.has(r.id)),
);
const selectedTotal = computed(() =>
    selectedRows.value.reduce((a, r) => a + r.collected, 0),
);
watch([period, q], () => {
    selected.value = new Set();
});

// ── Detail page ──
const detailId = ref<string | null>(null);
const detail = computed(
    () => rows.value.find((r) => r.id === detailId.value) ?? null,
);
const detailZoneTotals = computed(() =>
    detail.value
        ? detail.value.zones.map((z) => ({
              z,
              amount: detail
                  .value!.receipts.filter((x) => x.complexName === z.name)
                  .reduce((a, x) => a + x.amountPaid, 0),
          }))
        : [],
);
const methods = computed(() =>
    detail.value
        ? ([
              ['Cash', detail.value.cash, 'bg-amber-400'],
              ['Mobile Money', detail.value.momo, 'bg-bf-accent'],
              ['Bank transfer', detail.value.bank, 'bg-emerald-500'],
          ] as const)
        : [],
);

const DTABS = [
    ['activity', 'Activity'],
    ['receipts', 'Receipts'],
    ['zones', 'Zones'],
] as const;
const dtab = ref<(typeof DTABS)[number][0]>('activity');
watch(detailId, () => {
    dtab.value = 'activity';
});
const dcount = (k: string) =>
    k === 'zones'
        ? (detail.value?.zones.length ?? 0)
        : (detail.value?.receipts.length ?? 0);
const detailUser = computed(
    () => users.find((u) => u.id === detailId.value) ?? null,
);
const longDate = (d: string) =>
    new Date(d).toLocaleDateString(dateLocale(), {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
const ACT_PER = 8;
const actPage = ref(1);
const recPage = ref(1);
const receiptsPage = computed(() =>
    [...(detail.value?.receipts ?? [])]
        .sort((a, b) => b.paidAt.localeCompare(a.paidAt))
        .slice((recPage.value - 1) * ACT_PER, recPage.value * ACT_PER),
);
const actPages = computed(() =>
    Math.max(1, Math.ceil((detail.value?.receipts.length ?? 0) / ACT_PER)),
);
watch([detailId, period], () => {
    actPage.value = 1;
    recPage.value = 1;
});
const activityGroups = computed(() => {
    const g: {
        label: string;
        items: NonNullable<typeof detail.value>['receipts'];
    }[] = [];
    for (const x of [...(detail.value?.receipts ?? [])]
        .sort((a, b) => b.paidAt.localeCompare(a.paidAt))
        .slice((actPage.value - 1) * ACT_PER, actPage.value * ACT_PER)) {
        const label = longDate(x.paidAt);
        const last = g[g.length - 1];
        last?.label === label
            ? last.items.push(x)
            : g.push({ label, items: [x] });
    }
    return g;
});
const monthKeys = computed(() => {
    const [y, m] = TODAY.split('-').map(Number);
    return Array.from({ length: 6 }, (_, i) => {
        const d = new Date(y, m - 1 - (5 - i), 1);
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    });
});
const monthSeries = computed(() =>
    monthKeys.value.map((k) =>
        state.receipts
            .filter(
                (x) =>
                    collectorOfReceipt(x) === detailId.value &&
                    x.paidAt.slice(0, 7) === k,
            )
            .reduce((a, x) => a + x.amountPaid, 0),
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

// ── Export / print ──
const exportCsv = (only = false) => {
    const src = only === true ? selectedRows.value : rows.value;
    const head = [
        'Collector',
        'Zones',
        'Receipts',
        'Cash',
        'Mobile Money',
        'Bank Transfer',
        'Collected',
        'Share of total %',
    ];
    const lines = src.map((r) => [
        r.name,
        r.zones.map((z) => z.name).join(' / '),
        r.receipts.length,
        r.cash,
        r.momo,
        r.bank,
        r.collected,
        r.pct,
    ]);
    const csv = [head, ...lines]
        .map((l) => l.map((c) => `"${tr(c)}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = `boutikflow-collections-${period.value}.csv`;
    a.click();
    pushToast('Collections exported', a.download, 'indigo');
};
const zoneAmount = (r: { receipts: typeof state.receipts }, zone: string) =>
    r.receipts
        .filter((x) => x.complexName === zone)
        .reduce((a, x) => a + x.amountPaid, 0);
const exportOne = (id: string) => {
    selected.value = new Set([id]);
    exportCsv(true);
};
const printReport = () => window.print();
// Server-rendered PDF using the collection template from Settings > PDF templates
const printYears = computed(() => {
    const ys = new Set(periods.value.map((p) => p.slice(0, 4)));
    ys.add(String(new Date().getFullYear()));
    return [...ys].sort().reverse();
});
const zoneName = (n: string) => zones.find((z) => z.name === n)?.name ?? n;
</script>

<template>
    <!-- ═════════ COLLECTOR DETAIL ═════════ -->
    <div v-if="detail" class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav
                :aria-label="$t('Breadcrumb')"
                class="flex min-w-0 items-center gap-2 text-[15px]"
            >
                <button
                    class="text-slate-500 transition hover:text-slate-900"
                    @click="detailId = null"
                >
                    {{ $t('Collections') }}
                </button>
                <ChevronRight class="h-4 w-4 shrink-0 text-slate-300" />
                <span class="truncate font-semibold text-slate-900">{{
                    detail.name
                }}</span>
            </nav>
            <div class="flex flex-wrap gap-2">
                <PrintReportMenu :label="$t('Print statement')" :zones="detail.zones" :years="printYears" :period="period" :collector="detail.id" />
            </div>
        </div>

        <!-- Identity hero -->
        <section class="flex flex-wrap items-center gap-5 pt-1">
            <div class="relative shrink-0">
                <AvatarInitialsComponent
                    :name="detail.name"
                    size="xl"
                    variant="solid"
                />
                <span
                    class="absolute right-0.5 bottom-0.5 h-3.5 w-3.5 rounded-full border-2 border-white"
                    :class="
                        detail.collected > 0
                            ? 'bg-emerald-500'
                            : 'bg-slate-300'
                    "
                />
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1
                        class="text-[24px] leading-tight font-semibold tracking-[-0.02em] text-slate-900"
                    >
                        {{ detail.name }}
                    </h1>
                    <span
                        class="inline-flex h-6 items-center rounded-full bg-slate-100 px-2.5 text-[12px] font-medium text-slate-700"
                        >{{ $tr(detail.role) }}</span
                    >
                    <span
                        class="inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-medium"
                        :class="
                            detail.collected > 0
                                ? 'bg-emerald-50 text-emerald-700'
                                : 'bg-slate-100 text-slate-500'
                        "
                        ><i
                            class="h-1.5 w-1.5 rounded-full"
                            :class="
                                detail.collected > 0
                                    ? 'bg-emerald-500'
                                    : 'bg-slate-400'
                            "
                        />{{
                            detail.collected > 0
                                ? $t(':a receipts', { a: String(detail.receipts.length) })
                                : $t('Nothing collected yet')
                        }}</span
                    >
                </div>
                <p
                    class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-slate-500"
                >
                    <span
                        v-for="z in detail.zones"
                        :key="z.id"
                        class="inline-flex items-center gap-1 font-medium text-slate-700"
                        ><MapPin class="h-3.5 w-3.5 text-slate-400" />{{
                            z.name
                        }}</span
                    >
                    <a
                        v-if="detailUser"
                        :href="`mailto:${detailUser.email}`"
                        class="text-bf-accent hover:underline"
                        >{{ detailUser.email }}</a
                    >
                    <span v-if="detailUser">{{ detailUser.phone }}</span>
                    <span>{{
                        period === 'all' ? $t('All time') : monthLabel(period)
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
                    {{ $t('Collected') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-bf-accent tabular-nums"
                >
                    {{ formatFCFA(detail.collected) }}
                </dd>
            </div>
            <div class="border-l border-slate-200/70 px-6 py-4">
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Receipts') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                >
                    {{ detail.receipts.length }}
                </dd>
            </div>
            <div
                class="border-t border-slate-200/70 py-4 pr-6 lg:border-t-0 lg:border-l lg:px-6"
            >
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Share of total') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                >
                    {{ detail.pct }}%
                </dd>
            </div>
            <div
                class="border-t border-l border-slate-200/70 px-6 py-4 lg:border-t-0"
            >
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Average receipt') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold tabular-nums text-slate-900"
                >
                    {{ formatFCFA(detail.average) }}
                </dd>
            </div>
        </dl>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_310px]">
            <!-- Left card with tabs -->
            <section :class="card" class="min-w-0 overflow-hidden">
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
                <div v-if="dtab === 'activity'" class="px-6 pb-6">
                    <section
                        v-for="g in activityGroups"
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
                                v-for="(x, i) in g.items"
                                :key="x.id"
                                class="relative flex gap-3 pb-3.5 last:pb-0"
                            >
                                <span
                                    v-if="i < g.items.length - 1"
                                    class="absolute top-9 left-4 h-[calc(100%-26px)] w-px bg-slate-200/80"
                                />
                                <span
                                    class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-emerald-500/10 text-emerald-600"
                                    ><Banknote class="h-4 w-4"
                                /></span>
                                <button
                                    class="min-w-0 flex-1 pt-1 text-left hover:text-bf-accent"
                                    @click="openReceiptModal(x.id)"
                                >
                                    <p
                                        class="text-[13px] font-medium text-slate-800"
                                    >
                                        {{
                                            $t('Collected :a from :b', {
                                                a: String(
                                                    formatFCFA(x.amountPaid),
                                                ),
                                                b: String(x.tenantContactName),
                                            })
                                        }}
                                    </p>
                                    <p class="text-[12px] text-slate-500">
                                        {{ x.receiptNumber }} ·
                                        {{ zoneName(x.complexName) }} ·
                                        {{ x.shopCode }} · {{ $tr(x.paymentMethod) }}
                                    </p>
                                </button>
                            </li>
                        </ol>
                    </section>
                    <p
                        v-if="!activityGroups.length"
                        class="py-16 text-center text-[13px] text-slate-400"
                    >
                        {{ $t('No money collected in this period.') }}
                    </p>
                    <PaginationComponent
                        v-if="(detail.receipts.length ?? 0) > ACT_PER"
                        class="mt-4"
                        :current-page="actPage"
                        :total-pages="actPages"
                        :total-items="detail.receipts.length"
                        :items-per-page="ACT_PER"
                        @change-page="actPage = $event"
                    />
                </div>

                <div v-else-if="dtab === 'receipts'">
                    <template v-if="detail.receipts.length">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 bg-slate-50/60 px-5 py-3 text-[12.5px] text-slate-500"
                        >
                            <span>{{
                                $t(':a receipts', {
                                    a: String(detail.receipts.length),
                                })
                            }}</span>
                            <span
                                >{{ $t('Total collected') }}
                                <b class="ml-1 text-slate-900 tabular-nums">{{
                                    formatFCFA(detail.collected)
                                }}</b></span
                            >
                        </div>
                        <ul class="divide-y divide-slate-100">
                            <li
                                v-for="x in receiptsPage"
                                :key="x.id"
                                class="flex cursor-pointer items-center gap-3 px-5 py-3.5 transition hover:bg-slate-50/70"
                                @click="openReceiptModal(x.id)"
                            >
                                <span class="inline-flex shrink-0"
                                    ><AvatarInitialsComponent
                                        :name="x.tenantContactName"
                                        size="md"
                                        variant="soft"
                                /></span>
                                <div class="min-w-0 flex-1">
                                    <p
                                        class="truncate text-[13.5px] font-semibold text-slate-900"
                                    >
                                        {{ x.tenantContactName }}
                                    </p>
                                    <p class="truncate text-xs text-slate-500">
                                        {{ x.receiptNumber }} ·
                                        {{ zoneName(x.complexName) }} ·
                                        {{ x.shopCode }} ·
                                        {{ $t(x.paymentMethod) }}
                                    </p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p
                                        class="text-[13.5px] font-semibold text-slate-900 tabular-nums"
                                    >
                                        {{ formatFCFA(x.amountPaid) }}
                                    </p>
                                    <p class="text-xs text-slate-400">
                                        {{ formatDate(x.paidAt) }}
                                    </p>
                                </div>
                            </li>
                        </ul>
                        <PaginationComponent
                            v-if="detail.receipts.length > ACT_PER"
                            :current-page="recPage"
                            :total-pages="actPages"
                            :total-items="detail.receipts.length"
                            :items-per-page="ACT_PER"
                            @change-page="recPage = $event"
                        />
                    </template>
                    <p
                        v-else
                        class="py-14 text-center text-[13px] text-slate-400"
                    >
                        {{ $t('No money collected in this period.') }}
                    </p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead
                            class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                        >
                            <tr>
                                <th class="p-3.5 pl-6 text-left">
                                    {{ $t('Zone') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Town') }}
                                </th>
                                <th class="p-3.5 text-right">
                                    {{ $t('Shops') }}
                                </th>
                                <th class="p-3.5 pr-6 text-right">
                                    {{ $t('Collected') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="t in detailZoneTotals"
                                :key="t.z.id"
                                class="transition hover:bg-slate-50/70"
                            >
                                <td class="p-3.5 pl-6">
                                    <p class="font-semibold text-slate-900">
                                        {{ t.z.name }}
                                    </p>
                                    <p class="text-xs text-slate-400">
                                        {{ t.z.address }}
                                    </p>
                                </td>
                                <td class="p-3.5 text-slate-600">
                                    {{ t.z.town }}
                                </td>
                                <td class="p-3.5 text-right tabular-nums">
                                    {{
                                        state.shops.filter(
                                            (s) => s.complexId === t.z.id,
                                        ).length
                                    }}
                                </td>
                                <td
                                    class="p-3.5 pr-6 text-right font-medium tabular-nums"
                                >
                                    {{ formatFCFA(t.amount) }}
                                </td>
                            </tr>
                            <tr v-if="!detailZoneTotals.length">
                                <td
                                    colspan="4"
                                    class="p-10 text-center text-slate-500"
                                >
                                    {{ $t('No zones assigned.') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Right rail -->
            <aside
                class="min-w-0 divide-y divide-slate-200/70 lg:sticky lg:top-0 lg:self-start"
            >
                <section class="pb-5">
                    <div class="mb-2 flex items-baseline justify-between gap-2">
                        <div>
                            <h2
                                class="text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                            >
                                {{ $t('Collected') }}
                            </h2>
                            <p class="mt-0.5 text-[11.5px] text-slate-500">
                                {{ $t('Last 6 months') }}
                            </p>
                        </div>
                        <span
                            class="text-[12.5px] font-semibold text-bf-accent tabular-nums"
                            >{{
                                formatFCFA(
                                    monthSeries.reduce((a, v) => a + v, 0),
                                )
                            }}</span
                        >
                    </div>
                    <VueApexCharts
                        type="bar"
                        height="120"
                        :options="chartOptions"
                        :series="[{ name: $t('Collected'), data: monthSeries }]"
                    />
                </section>
                <section class="py-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('By payment method') }}
                    </h2>
                    <ul class="space-y-3">
                        <li v-for="m in methods" :key="m[0]">
                            <div class="flex justify-between text-[12.5px]">
                                <span class="text-slate-600">{{ $tr(m[0]) }}</span
                                ><span class="font-medium tabular-nums">{{
                                    formatFCFA(m[1])
                                }}</span>
                            </div>
                            <div class="mt-1 h-1.5 rounded-full bg-slate-200">
                                <div
                                    class="h-full rounded-full"
                                    :class="m[2]"
                                    :style="{
                                        width:
                                            (detail.collected
                                                ? (m[1] / detail.collected) *
                                                  100
                                                : 0) + '%',
                                    }"
                                />
                            </div>
                        </li>
                    </ul>
                </section>
                <section class="py-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('By zone') }}
                    </h2>
                    <dl class="space-y-2 text-[12.5px]">
                        <div
                            v-for="t in detailZoneTotals"
                            :key="t.z.id"
                            class="flex justify-between gap-3"
                        >
                            <dt class="truncate text-slate-500">
                                {{ t.z.name }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ formatFCFA(t.amount) }}
                            </dd>
                        </div>
                        <p
                            v-if="!detailZoneTotals.length"
                            class="text-slate-400"
                        >
                            {{ $t('No zones assigned.') }}
                        </p>
                    </dl>
                </section>
                <section v-if="detailUser" class="pt-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Contact') }}
                    </h2>
                    <p
                        class="flex items-center gap-2 text-[12.5px] text-slate-600"
                    >
                        <Phone class="h-3.5 w-3.5 text-slate-400" />{{
                            detailUser.phone
                        }}
                    </p>
                    <p
                        class="mt-1.5 flex items-center gap-2 text-[12.5px] text-slate-600"
                    >
                        <Mail class="h-3.5 w-3.5 text-slate-400" /><a
                            :href="`mailto:${detailUser.email}`"
                            class="truncate text-bf-accent hover:underline"
                            >{{ detailUser.email }}</a
                        >
                    </p>
                </section>
            </aside>
        </div>
    </div>

    <div v-else class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
                >
                    {{ $t('Financial report') }}
                </p>
                <h1
                    class="text-[28px] font-semibold tracking-tight text-slate-900"
                >
                    {{ $t('Collections by collector') }}
                </h1>
                <p class="text-sm text-slate-500">
                    {{
                        $t('Who collected what, zone by zone — :a.', {
                            a: String(
                                period === 'all'
                                    ? $t('all time')
                                    : monthLabel(period),
                            ),
                        })
                    }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <PrintReportMenu :label="$t('Print report')" :zones="visibleZones" :years="printYears" :period="period" />
            </div>
        </div>

        <StatStrip
            :lead="{
                label: 'Total collected',
                value: formatFCFA(total),
                tone: 'text-bf-accent',
            }"
            :items="[
                { label: 'Billed in period', value: formatFCFA(billedTotal) },
                {
                    label: 'Collection rate',
                    value:
                        (billedTotal
                            ? Math.min(
                                  100,
                                  Math.round((total / billedTotal) * 100),
                              )
                            : 0) + '%',
                },
                {
                    label: 'Collected in cash',
                    value: formatFCFA(cashTotal),
                    note: $t(':a% of total', { a: String(share(cashTotal)) }),
                },
                { label: 'Top collector', value: top?.name ?? '—' },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{ $t('Collector breakdown') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{
                        $t('Open a row to see the receipts behind the figure.')
                    }}
                </p>
            </div>
            <div class="flex w-full flex-wrap gap-2 sm:w-auto">
                <div class="relative sm:w-40">
                    <Calendar
                        class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                    />
                    <select v-model="yearSel" :class="inputCls" class="!pl-9">
                        <option value="all">{{ $t('All years') }}</option>
                        <option v-for="y in years" :key="y" :value="y">
                            {{ y }}
                        </option>
                    </select>
                </div>
                <div class="relative sm:w-56">
                    <CalendarDays
                        class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                    />
                    <select v-model="monthSel" :class="inputCls" class="!pl-9">
                        <option value="all">
                            {{ yearSel === 'all' ? $t('All time') : $t('Whole year') }}
                        </option>
                        <option v-for="p in monthsOfYear" :key="p" :value="p">
                            {{ $tr(monthLabel(p)) }}
                        </option>
                    </select>
                </div>
                <div class="relative w-full sm:w-64">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                    />
                    <input
                        v-model="q"
                        :class="inputCls"
                        class="!pl-9"
                        :placeholder="$t('Collector or zone…')"
                    />
                </div>
            </div>
        </div>

        <section :class="card" class="w-full overflow-hidden">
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
                                    :disabled="!shown.length"
                                    :aria-label="$t('Select all')"
                                    @change="toggleAll"
                                />
                            </th>
                            <th class="p-3.5 text-left">
                                {{ $t('Collector') }}
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Zones') }}</th>
                            <th class="p-3.5 text-right">
                                {{ $t('Collected') }}
                            </th>
                            <th class="p-3.5 text-left">
                                {{ $t('Method split') }}
                            </th>
                            <th class="p-3.5 text-left">
                                {{ $t('Share of total') }}
                            </th>
                            <th class="w-24 p-3.5 pr-6" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template v-for="r in shown" :key="r.id">
                            <tr
                                class="cursor-pointer transition hover:bg-slate-50/70"
                                @click="toggle(r.id)"
                            >
                                <td class="w-12 p-3.5 pl-6" @click.stop>
                                    <input
                                        type="checkbox"
                                        class="bf-check"
                                        :checked="selected.has(r.id)"
                                        :aria-label="$t('Select :a', { a: String(r.name) })"
                                        @change="toggleSel(r.id)"
                                    />
                                </td>
                                <td class="p-3.5">
                                    <div class="flex items-center gap-3">
                                        <span class="inline-flex shrink-0"><AvatarInitialsComponent
                                            :name="r.name"
                                            size="md"
                                        /></span>
                                        <div class="min-w-0">
                                            <p
                                                class="font-semibold whitespace-nowrap text-slate-900"
                                            >
                                                {{ r.name }}
                                            </p>
                                            <p class="text-xs text-slate-400">
                                                {{
                                                    $t(':a · :b receipts', {
                                                        a: String(r.role),
                                                        b: String(
                                                            r.receipts.length,
                                                        ),
                                                    })
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <div class="flex flex-wrap gap-1">
                                        <span
                                            v-for="z in r.zones"
                                            :key="z.id"
                                            class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600"
                                            ><MapPin class="h-3 w-3" />{{
                                                z.name
                                            }}</span
                                        ><span
                                            v-if="!r.zones.length"
                                            class="text-slate-400"
                                            >—</span
                                        >
                                    </div>
                                </td>
                                <td class="p-3.5 text-right whitespace-nowrap">
                                    <p
                                        class="font-semibold text-slate-900 tabular-nums"
                                    >
                                        {{ formatFCFA(r.collected) }}
                                    </p>
                                    <p class="text-xs text-slate-400">
                                        {{
                                            $t(':a% of total', {
                                                a: String(share(r.collected)),
                                            })
                                        }}
                                    </p>
                                </td>
                                <td class="p-3.5">
                                    <div
                                        class="flex h-1.5 w-32 overflow-hidden rounded-full bg-slate-200"
                                        :title="$t('Cash :a · Mobile Money :b · Bank :c', { a: formatFCFA(r.cash), b: formatFCFA(r.momo), c: formatFCFA(r.bank) })"
                                    >
                                        <span
                                            class="bg-amber-400"
                                            :style="{
                                                width:
                                                    (r.collected
                                                        ? (r.cash /
                                                              r.collected) *
                                                          100
                                                        : 0) + '%',
                                            }"
                                        />
                                        <span
                                            class="bg-bf-accent"
                                            :style="{
                                                width:
                                                    (r.collected
                                                        ? (r.momo /
                                                              r.collected) *
                                                          100
                                                        : 0) + '%',
                                            }"
                                        />
                                        <span
                                            class="bg-emerald-500"
                                            :style="{
                                                width:
                                                    (r.collected
                                                        ? (r.bank /
                                                              r.collected) *
                                                          100
                                                        : 0) + '%',
                                            }"
                                        />
                                    </div>
                                    <p class="mt-1 text-[11px] text-slate-400">
                                        {{
                                            $t('Cash :a', {
                                                a: String(formatFCFA(r.cash)),
                                            })
                                        }}
                                    </p>
                                </td>
                                <td class="p-3.5">
                                    <div
                                        class="h-1.5 w-28 rounded-full bg-slate-200"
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
                                    <p class="mt-1 text-[11px] text-slate-400">
                                        {{
                                            $t(':a% of total', {
                                                a: String(r.pct),
                                            })
                                        }}
                                    </p>
                                </td>
                                <td class="p-3.5 pr-6" @click.stop>
                                    <div
                                        class="flex items-center justify-end gap-1"
                                    >
                                        <button
                                            class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                            :aria-label="$t('Show receipts of :a', { a: String(r.name) })"
                                            :title="$t('Show receipts')"
                                            @click="toggle(r.id)"
                                        >
                                            <ChevronDown
                                                class="h-4 w-4 transition"
                                                :class="
                                                    expanded.has(r.id)
                                                        ? 'rotate-180'
                                                        : ''
                                                "
                                            />
                                        </button>
                                        <button
                                            class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                            :aria-label="$t('Open :a', { a: String(r.name) })"
                                            :title="$t('Open collector')"
                                            @click="detailId = r.id"
                                        >
                                            <ArrowRight class="h-4 w-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <Transition
                                name="bf-unfold"
                                :duration="{ enter: 380, leave: 200 }"
                            >
                                <tr v-if="expanded.has(r.id)">
                                    <td
                                        colspan="8"
                                        class="border-t border-slate-100 bg-slate-50 p-0"
                                    >
                                        <div class="bf-unfold-grid">
                                            <div class="bf-unfold-inner">
                                                <div class="px-6 pt-5 pb-6">
                                                    <div
                                                        class="mb-4 flex flex-wrap items-center justify-between gap-3"
                                                    >
                                                        <p
                                                            class="text-[13px] text-slate-500"
                                                        >
                                                            <span
                                                                class="font-medium text-slate-900"
                                                                >{{
                                                                    r.name
                                                                }}</span
                                                            >
                                                            · {{ $tr(r.role) }} ·
                                                            <span
                                                                class="tabular-nums"
                                                                >{{
                                                                    $t(
                                                                        ':a receipts',
                                                                        {
                                                                            a: String(
                                                                                r
                                                                                    .receipts
                                                                                    .length,
                                                                            ),
                                                                        },
                                                                    )
                                                                }}</span
                                                            >
                                                        </p>
                                                        <button
                                                            class="h-8 rounded-xl bg-bf-accent px-4 text-[12.5px] font-medium text-white transition hover:bg-bf-accent-hover"
                                                            @click.stop="
                                                                detailId = r.id
                                                            "
                                                        >
                                                            {{
                                                                $t(
                                                                    'Open detail',
                                                                )
                                                            }}
                                                        </button>
                                                    </div>
                                                    <div
                                                        class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4"
                                                    >
                                                        <div
                                                            class="rounded-xl border border-slate-100 bg-white p-4"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                            >
                                                                {{
                                                                    $t(
                                                                        'Collector',
                                                                    )
                                                                }}
                                                            </p>
                                                            <dl
                                                                class="space-y-2 text-[12.5px]"
                                                            >
                                                                <div
                                                                    class="flex items-center justify-between gap-3"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Name',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="flex min-w-0 items-center gap-2 font-medium"
                                                                    >
                                                                        <AvatarInitialsComponent
                                                                            :name="
                                                                                r.name
                                                                            "
                                                                            size="xs"
                                                                            variant="soft"
                                                                        /><span
                                                                            class="truncate"
                                                                            >{{
                                                                                r.name
                                                                            }}</span
                                                                        >
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Role',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium"
                                                                    >
                                                                        {{
                                                                            $tr(r.role)
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Zones',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            r
                                                                                .zones
                                                                                .length
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Receipts',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            r
                                                                                .receipts
                                                                                .length
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                            </dl>
                                                        </div>
                                                        <div
                                                            class="rounded-xl border border-slate-100 bg-white p-4"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                            >
                                                                {{
                                                                    $t(
                                                                        'By zone',
                                                                    )
                                                                }}
                                                            </p>
                                                            <dl
                                                                class="space-y-2 text-[12.5px]"
                                                            >
                                                                <div
                                                                    v-for="z in r.zones"
                                                                    :key="z.id"
                                                                    class="flex justify-between gap-3"
                                                                >
                                                                    <dt
                                                                        class="truncate text-slate-500"
                                                                    >
                                                                        {{
                                                                            z.name
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                zoneAmount(
                                                                                    r,
                                                                                    z.name,
                                                                                ),
                                                                            )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <p
                                                                    v-if="
                                                                        !r.zones
                                                                            .length
                                                                    "
                                                                    class="text-slate-400"
                                                                >
                                                                    {{
                                                                        $t(
                                                                            'No zones assigned.',
                                                                        )
                                                                    }}
                                                                </p>
                                                            </dl>
                                                        </div>
                                                        <div
                                                            class="rounded-xl border border-slate-100 bg-white p-4"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                            >
                                                                {{
                                                                    $t(
                                                                        'By method',
                                                                    )
                                                                }}
                                                            </p>
                                                            <dl
                                                                class="space-y-2 text-[12.5px]"
                                                            >
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="flex items-center gap-1.5 text-slate-500"
                                                                    >
                                                                        <i
                                                                            class="h-2 w-2 rounded-full bg-amber-400"
                                                                        />{{
                                                                            $t(
                                                                                'Cash',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                r.cash,
                                                                            )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="flex items-center gap-1.5 text-slate-500"
                                                                    >
                                                                        <i
                                                                            class="h-2 w-2 rounded-full bg-bf-accent"
                                                                        />{{
                                                                            $t(
                                                                                'Mobile Money',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                r.momo,
                                                                            )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="flex items-center gap-1.5 text-slate-500"
                                                                    >
                                                                        <i
                                                                            class="h-2 w-2 rounded-full bg-emerald-500"
                                                                        />{{
                                                                            $t(
                                                                                'Bank transfer',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                r.bank,
                                                                            )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                            </dl>
                                                        </div>
                                                        <div
                                                            class="rounded-xl bg-white p-4 ring-1 ring-bf-accent/25 ring-inset"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-bf-accent uppercase"
                                                            >
                                                                {{
                                                                    $t(
                                                                        'Collection',
                                                                    )
                                                                }}
                                                            </p>
                                                            <dl
                                                                class="space-y-2 text-[12.5px]"
                                                            >
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Receipts',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            r.receipts.length
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between border-t border-bf-accent/15 pt-2"
                                                                >
                                                                    <dt
                                                                        class="text-slate-700"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Collected',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="text-[14px] font-semibold tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                r.collected,
                                                                            )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                            </dl>
                                                            <div
                                                                class="mt-3 h-1.5 rounded-full bg-slate-200"
                                                            >
                                                                <div
                                                                    class="h-full rounded-full bg-bf-accent"
                                                                    :style="{
                                                                        width:
                                                                            r.pct +
                                                                            '%',
                                                                    }"
                                                                />
                                                            </div>
                                                            <p
                                                                class="mt-1.5 text-[11.5px] leading-snug text-slate-500"
                                                            >
                                                                {{
                                                                    $t(
                                                                        ':a% of total',
                                                                        {
                                                                            a: String(
                                                                                r.pct,
                                                                            ),
                                                                        },
                                                                    )
                                                                }}
                                                            </p>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </Transition>
                        </template>
                        <tr v-if="!shown.length">
                            <td
                                colspan="8"
                                class="p-10 text-center text-slate-500"
                            >
                                {{ $t('No collector matches your search.') }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot
                        v-if="shown.length"
                        class="border-t border-slate-200 bg-slate-50/70 text-[13px] font-semibold"
                    >
                        <tr>
                            <td class="p-3.5 pl-6" colspan="3">
                                {{ $t('Total') }}
                            </td>
                            <td class="p-3.5 text-right tabular-nums">
                                {{ formatFCFA(total) }}
                            </td>
                            <td class="p-3.5" colspan="2" />
                            <td />
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div
                class="flex flex-wrap items-center gap-4 border-t border-slate-100 px-6 py-3 text-[11.5px] text-slate-500"
            >
                <span class="inline-flex items-center gap-1.5"
                    ><i class="h-2 w-2 rounded-full bg-amber-400" />{{
                        $t('Cash')
                    }}</span
                >
                <span class="inline-flex items-center gap-1.5"
                    ><i class="h-2 w-2 rounded-full bg-bf-accent" />{{
                        $t('Mobile Money')
                    }}</span
                >
                <span class="inline-flex items-center gap-1.5"
                    ><i class="h-2 w-2 rounded-full bg-emerald-500" />{{
                        $t('Bank transfer')
                    }}</span
                >
            </div>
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
                            <b>{{ selected.size }}</b> {{ $t('selected')
                            }}<span class="text-white/60">
                                · {{ formatFCFA(selectedTotal) }}</span
                            >
                        </p>
                        <div class="h-5 w-px bg-white/15" />
                        <button
                            class="h-8 rounded-full bg-white px-4 text-[12.5px] font-medium text-slate-900 transition hover:bg-slate-100"
                            @click="exportCsv(true)"
                        >
                            {{ $t('Export selected') }}
                        </button>
                        <button
                            class="grid h-8 w-8 place-items-center rounded-full text-white/60 transition hover:bg-white/10 hover:text-white"
                            :aria-label="$t('Clear selection')"
                            @click="selected = new Set()"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>

<style scoped>
.bf-unfold-grid {
    display: grid;
    grid-template-rows: 1fr;
}
.bf-unfold-inner {
    overflow: hidden;
    min-height: 0;
}
.bf-unfold-enter-active,
.bf-unfold-leave-active {
    transition: opacity 0.3s ease;
}
.bf-unfold-enter-active .bf-unfold-grid,
.bf-unfold-leave-active .bf-unfold-grid {
    transition: grid-template-rows 0.38s cubic-bezier(0.22, 1, 0.36, 1);
}
.bf-unfold-enter-from,
.bf-unfold-leave-to {
    opacity: 0;
}
.bf-unfold-enter-from .bf-unfold-grid,
.bf-unfold-leave-to .bf-unfold-grid {
    grid-template-rows: 0fr;
}
</style>
