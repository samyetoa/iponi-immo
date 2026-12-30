<script setup lang="ts">
import type { ApexOptions } from 'apexcharts';
import { computed } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import { C, baseOptions, compact } from '../../chartTheme';
import {
    formatFCFA,
    useBoutikFlowStore,
    visibleComplexes,
} from '../../useBoutikFlowStore';
import MPage from '../MPage.vue';
import { monthlySeries } from '../ui';

// Desktop "Stats": headline figures, billed vs collected trend, and a breakdown per zone, all from the database rows.
const { state } = useBoutikFlowStore();
const pct = (a: number, b: number) => (b ? Math.round((a / b) * 100) : 0);
const billed = computed(() => state.invoices.reduce((a, i) => a + i.amountDue, 0));
const paid = computed(() => state.invoices.reduce((a, i) => a + i.amountPaid, 0));
const occupied = computed(() => state.shops.filter((s) => s.status !== 'available').length);
const rentRoll = computed(() =>
    state.shops.filter((s) => s.status !== 'available').reduce((a, s) => a + s.monthlyRent, 0),
);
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
const series = computed(() => monthlySeries(state));
const options = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'area', height: 220, zoom: { enabled: false } },
        colors: [C.orange, C.accent],
        stroke: { width: 3, curve: 'smooth' },
        fill: { type: 'gradient', gradient: { opacityFrom: 0.3, opacityTo: 0.02 } },
        xaxis: { categories: series.value.labels },
        yaxis: { labels: { formatter: (v: number) => compact(v) } },
        tooltip: { shared: true, y: { formatter: (v: number) => formatFCFA(v) } },
        legend: { show: false },
    }),
);
const STATUS: [string, string, string][] = [
    ['Paid', 'paid', C.green],
    ['Due soon', 'due_soon', C.orange],
    ['Overdue', 'overdue', C.red],
    ['Available', 'available', C.grey],
];
const card = 'overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
</script>

<template>
    <MPage :title="$t('Stats')">
        <div class="space-y-4 px-4 pb-6">
            <div class="grid grid-cols-2 gap-3">
                <div :class="card" class="p-3.5"><p class="text-[12px] text-[#737373]">{{ $t('Occupancy') }}</p><p class="text-[20px] font-bold tabular-nums">{{ pct(occupied, state.shops.length) }}%</p><p class="text-[12px] text-[#737373]">{{ occupied }}/{{ state.shops.length }} {{ $t('shops') }}</p></div>
                <div :class="card" class="p-3.5"><p class="text-[12px] text-[#737373]">{{ $t('Collection rate') }}</p><p class="text-[20px] font-bold tabular-nums">{{ pct(paid, billed) }}%</p><p class="text-[12px] text-[#737373]">{{ formatFCFA(paid) }}</p></div>
                <div :class="card" class="p-3.5"><p class="text-[12px] text-[#737373]">{{ $t('Rent roll / month') }}</p><p class="text-[17px] font-bold tabular-nums">{{ formatFCFA(rentRoll) }}</p></div>
                <div :class="card" class="p-3.5"><p class="text-[12px] text-[#737373]">{{ $t('Outstanding') }}</p><p class="text-[17px] font-bold tabular-nums text-[#ef4444]">{{ formatFCFA(Math.max(0, billed - paid)) }}</p></div>
            </div>

            <div :class="card" class="p-4">
                <h2 class="text-[15px] font-bold">{{ $t('Billed vs collected') }}</h2>
                <p class="mb-1 text-[12px] text-[#737373]">{{ $t('Last 12 months') }}</p>
                <VueApexCharts type="area" height="220" :options="options" :series="[{ name: $t('Billed'), data: series.billed }, { name: $t('Collected'), data: series.collected }]" />
            </div>

            <div :class="card" class="divide-y divide-[#f0f0f2]">
                <p class="px-4 pt-3 pb-2 text-[15px] font-bold">{{ $t('Shop status') }}</p>
                <div v-for="s in STATUS" :key="s[1]" class="flex items-center gap-3 px-4 py-2.5">
                    <i class="size-2.5 rounded-full" :style="{ background: s[2] }" />
                    <span class="flex-1 text-[14.5px]">{{ $t(s[0]) }}</span>
                    <span class="text-[14.5px] font-semibold tabular-nums">{{ state.shops.filter((x) => x.status === s[1]).length }}</span>
                </div>
            </div>

            <div :class="card" class="divide-y divide-[#f0f0f2]">
                <p class="px-4 pt-3 pb-2 text-[15px] font-bold">{{ $t('By zone') }}</p>
                <div v-for="c in perComplex" :key="c.name" class="px-4 py-2.5">
                    <div class="flex items-center justify-between"><span class="text-[14.5px] font-medium">{{ c.name }}</span><span class="text-[13px] tabular-nums text-[#737373]">{{ c.occupied }}/{{ c.shops }}</span></div>
                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-[#e9eaee]"><i class="block h-full rounded-full bg-[#0071e3]" :style="{ width: pct(c.paid, c.billed) + '%' }" /></div>
                    <p class="mt-1 text-[12px] text-[#737373]">{{ formatFCFA(c.paid) }} / {{ formatFCFA(c.billed) }}</p>
                </div>
            </div>
        </div>
    </MPage>
</template>
