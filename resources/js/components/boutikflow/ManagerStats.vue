<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import type { ApexOptions } from 'apexcharts';
import { computed } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import { TODAY, card } from './shared';
import StatStrip from './StatStrip.vue';
import { C, baseOptions, compact, monthLabel } from './chartTheme';
import {
    visibleComplexes,
    formatFCFA,
    useBoutikFlowStore,
} from './useBoutikFlowStore';

const { state } = useBoutikFlowStore();

const pct = (a: number, b: number) => (b ? Math.round((a / b) * 100) : 0);

// ── Headline figures ──
const billed = computed(() =>
    state.invoices.reduce((a, i) => a + i.amountDue, 0),
);
const paid = computed(() =>
    state.invoices.reduce((a, i) => a + i.amountPaid, 0),
);
const occupied = computed(
    () => state.shops.filter((s) => s.status !== 'available').length,
);
const occRate = computed(() => pct(occupied.value, state.shops.length));
const collRate = computed(() => pct(paid.value, billed.value));
const rentRoll = computed(() =>
    state.shops
        .filter((s) => s.status !== 'available')
        .reduce((a, s) => a + s.monthlyRent, 0),
);

// ── Per complex ──
const perComplex = computed(() =>
    visibleComplexes.value.map((c) => {
        const shops = state.shops.filter((s) => s.complexId === c.id);
        const inv = state.invoices.filter((i) => i.complexId === c.id);
        return {
            name: c.name,
            shops: shops.length,
            occupied: shops.filter((s) => s.status !== 'available').length,
            billed: inv.reduce((a, i) => a + i.amountDue, 0),
            paid: inv.reduce((a, i) => a + i.amountPaid, 0),
        };
    }),
);

// ── Whole year, January to December — straight from the database rows ──
// Billed = invoices by due month · Collected = receipts by the month they were paid.
const year = TODAY.slice(0, 4);
const yearMonths = Array.from({ length: 12 }, (_, i) => `${year}-${String(i + 1).padStart(2, '0')}`);
const billedByMonth = computed(() =>
    yearMonths.map((k) => state.invoices.filter((i) => i.dueDate.slice(0, 7) === k).reduce((a, i) => a + i.amountDue, 0)),
);
const collectedByMonth = computed(() =>
    yearMonths.map((k) => state.receipts.filter((r) => r.paidAt.slice(0, 7) === k).reduce((a, r) => a + r.amountPaid, 0)),
);
const trendSeries = computed(() => [
    { name: trans('Billed'), data: billedByMonth.value },
    { name: trans('Collected'), data: collectedByMonth.value },
]);
const trendOptions = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'area', height: 260, zoom: { enabled: false } },
        colors: [C.orange, C.accent],
        stroke: { width: 3, curve: 'straight' },
        fill: { type: 'gradient', gradient: { opacityFrom: 0.35, opacityTo: 0.03, stops: [0, 95] } },
        markers: { size: 4, strokeWidth: 2, strokeColors: '#ffffff', hover: { size: 6 } },
        grid: { strokeDashArray: 4, borderColor: '#eef0f3', padding: { left: 12, right: 12, bottom: 4 } },
        xaxis: {
            type: 'category',
            categories: yearMonths.map(monthLabel),
            axisBorder: { show: true, color: '#d2d2d7' },
            axisTicks: { show: true, color: '#d2d2d7' },
            labels: { show: true, rotate: 0, hideOverlappingLabels: false, style: { fontSize: '11px', colors: '#6e6e73' } },
            title: { text: year, style: { fontSize: '12px', fontWeight: 600, color: '#6e6e73' } },
        },
        yaxis: {
            show: true,
            min: 0,
            labels: { show: true, minWidth: 40, formatter: (v: number) => compact(v), style: { fontSize: '11px', colors: '#6e6e73' } },
            title: { text: trans('Amount (FCFA)'), style: { fontSize: '12px', fontWeight: 600, color: '#6e6e73' } },
            axisBorder: { show: true, color: '#d2d2d7' },
        },
        tooltip: { shared: true, intersect: false, y: { formatter: (v: number) => formatFCFA(v) } },
        legend: { show: false },
    }),
);

// ── Shop status donut ──
const STATUS: [string, string, string][] = [
    ['Paid', 'paid', C.green],
    ['Due soon', 'due_soon', C.orange],
    ['Overdue', 'overdue', C.red],
    ['Available', 'available', C.grey],
];
const statusSeries = computed(() =>
    STATUS.map((s) => state.shops.filter((x) => x.status === s[1]).length),
);
const donut = (center: string, total: () => string, colors: string[], labels: string[], money = false) =>
    baseOptions({
        chart: { type: 'donut', height: 150 },
        labels,
        colors,
        stroke: { width: 2, colors: ['#ffffff'] },
        legend: { show: false },
        ...(money ? { tooltip: { y: { formatter: (v: number) => formatFCFA(v) } } } : {}),
        plotOptions: {
            pie: {
                donut: {
                    size: '72%',
                    labels: {
                        show: true,
                        name: { show: false },
                        value: { fontSize: '18px', fontWeight: 600, offsetY: 6 },
                        total: { show: true, showAlways: true, label: center, fontSize: '10px', formatter: total },
                    },
                },
            },
        },
    });
const statusOptions = computed<ApexOptions>(() =>
    donut('Shops', () => String(state.shops.length), STATUS.map((s) => s[2]), STATUS.map((s) => s[0])),
);

// ── Payment methods donut ──
const METHODS: [string, string][] = [
    ['Cash', C.green],
    ['Mobile Money', C.orange],
    ['Bank Transfer', C.accent],
];
const methodSeries = computed(() =>
    METHODS.map(([m]) =>
        state.receipts.filter((r) => r.paymentMethod === m).reduce((a, r) => a + r.amountPaid, 0),
    ),
);
const methodOptions = computed<ApexOptions>(() =>
    donut('Collected', () => compact(paid.value), METHODS.map((m) => m[1]), METHODS.map((m) => m[0]), true),
);

// ── Zones ranked by amount collected ──
const zoneRows = computed(() =>
    perComplex.value
        .map((c) => ({
            ...c,
            occ: pct(c.occupied, c.shops),
            rate: pct(c.paid, c.billed),
        }))
        .sort((a, b) => b.paid - a.paid),
);

</script>

<template>
    <div class="space-y-7">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase">{{ $t('Insights') }}</p>
                <h1 class="text-[28px] font-semibold tracking-tight text-slate-900">{{ $t('Stats') }}</h1>
                <p class="text-sm text-slate-500">{{ $t('Live portfolio statistics') }}</p>
            </div>
        </div>

        <StatStrip
            :lead="{ label: 'Monthly rent roll', value: formatFCFA(rentRoll), tone: 'text-bf-accent' }"
            :items="[
                { label: 'Occupancy', value: occRate + '%', note: $t(':a/:b shops', { a: String(occupied), b: String(state.shops.length) }) },
                { label: 'Collection rate', value: collRate + '%', tone: 'text-emerald-600' },
                { label: 'Billed', value: formatFCFA(billed) },
                { label: 'Outstanding', value: formatFCFA(Math.max(0, billed - paid)), tone: 'text-[#FF3B30]' },
            ]"
        />

        <!-- Billed vs collected, full width -->
        <section class="border-b border-slate-200/70 pb-6">
            <div class="mb-2 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900">{{ $t('Billed vs collected') }}</h2>
                    <p class="mt-1 text-[12.5px] text-slate-500">{{ $t('January to December · billed by due date, collected by payment date') }}</p>
                </div>
                <div class="flex items-center gap-4 text-[12px] text-slate-600">
                    <span class="inline-flex items-center gap-1.5"><i class="h-2 w-2 rounded-full bg-[#FF9500]" />{{ $t('Billed') }}</span>
                    <span class="inline-flex items-center gap-1.5"><i class="h-2 w-2 rounded-full bg-bf-accent" />{{ $t('Collected') }}</span>
                </div>
            </div>
            <VueApexCharts type="area" height="260" :options="trendOptions" :series="trendSeries" />
        </section>

        <section class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            <!-- LEFT: zones ranking -->
            <div :class="card" class="self-start p-5 lg:col-span-7">
                <div class="pb-3">
                    <h2 class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900">{{ $t('By zone') }}</h2>
                    <p class="mt-0.5 text-[12.5px] text-slate-500">{{ $t('Ranked by amount collected') }}</p>
                </div>
                <ul v-if="zoneRows.length" class="divide-y divide-slate-100 border-t border-slate-100">
                    <li v-for="z in zoneRows" :key="z.name" class="py-3.5">
                        <div class="flex items-baseline justify-between gap-3">
                            <p class="truncate text-[13.5px] font-semibold text-slate-900">{{ z.name }}</p>
                            <p class="shrink-0 text-[13px] font-semibold text-slate-900 tabular-nums">{{ formatFCFA(z.paid) }}<span class="ml-1 text-[11.5px] font-normal text-slate-400">/ {{ formatFCFA(z.billed) }}</span></p>
                        </div>
                        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200"><div class="h-full rounded-full" :class="z.rate >= 90 ? 'bg-emerald-500' : z.rate >= 60 ? 'bg-bf-accent' : 'bg-amber-500'" :style="{ width: z.rate + '%' }" /></div>
                        <p class="mt-1.5 flex justify-between text-[11.5px] text-slate-500"><span>{{ z.rate }}% {{ $t('collected') }}</span><span>{{ $t('Occupancy') }} {{ z.occ }}% · {{ z.occupied }}/{{ z.shops }} {{ $t('shops') }}</span></p>
                    </li>
                </ul>
                <p v-else class="border-t border-slate-100 py-10 text-center text-[12.5px] text-slate-400">{{ $t('No zones yet.') }}</p>
            </div>

            <!-- RIGHT: status + methods -->
            <div class="self-start lg:col-span-5 lg:border-l lg:border-slate-200/70 lg:pl-8">
                <div class="pb-3">
                    <h2 class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900">{{ $t('Shop status') }}</h2>
                    <p class="mt-0.5 text-[12.5px] text-slate-500">{{ $t('All units') }}</p>
                </div>
                <div class="grid grid-cols-[150px_minmax(0,1fr)] items-center gap-3 border-t border-slate-100 pt-3">
                    <VueApexCharts type="donut" height="150" :options="statusOptions" :series="statusSeries" />
                    <ul class="space-y-1.5 text-[12.5px] text-slate-600">
                        <li v-for="(s, i) in STATUS" :key="s[1]" class="flex items-center justify-between gap-2"><span class="inline-flex items-center gap-1.5"><i class="h-2 w-2 rounded-full" :style="{ background: s[2] }" />{{ $t(s[0]) }}</span><b class="font-semibold text-slate-900 tabular-nums">{{ statusSeries[i] }}</b></li>
                    </ul>
                </div>

                <div class="mt-8 border-t border-slate-200 pt-6">
                    <div class="pb-3">
                        <h2 class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900">{{ $t('Payments by method') }}</h2>
                        <p class="mt-0.5 text-[12.5px] text-slate-500">{{ $t('Share of money collected') }}</p>
                    </div>
                    <div class="grid grid-cols-[150px_minmax(0,1fr)] items-center gap-3 border-t border-slate-100 pt-3">
                        <VueApexCharts type="donut" height="150" :options="methodOptions" :series="methodSeries" />
                        <ul class="space-y-1.5 text-[12.5px] text-slate-600">
                            <li v-for="(m, i) in METHODS" :key="m[0]" class="flex items-center justify-between gap-2"><span class="inline-flex items-center gap-1.5"><i class="h-2 w-2 rounded-full" :style="{ background: m[1] }" />{{ $t(m[0]) }}</span><b class="font-semibold text-slate-900 tabular-nums">{{ formatFCFA(methodSeries[i]) }}</b></li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
