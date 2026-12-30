<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { dateLocale } from '@/lib/dateLocale';
import { router } from '@inertiajs/vue3';
import { ArrowRight, Search } from '@lucide/vue';
import type { ApexOptions } from 'apexcharts';
import { computed, ref, watch } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import { C, baseOptions, compact } from './chartTheme';
import { STATUS_LABEL, STATUS_PILL, monthLabel, type CommissionMonth } from './commissionTypes';
import PaginationComponent from './PaginationComponent.vue';
import { card, formatDate, inputCls } from './shared';
import StatStrip from './StatStrip.vue';
import { formatFCFA } from './useBoutikFlowStore';

const props = defineProps<{ months: CommissionMonth[]; defaultRate: number }>();

const period = ref('all');
const periods = computed(() => [...new Set(props.months.map((m) => m.month))].sort().reverse());
const inPeriod = computed(() => props.months.filter((m) => period.value === 'all' || m.month === period.value));
const q = ref('');
const page = ref(1);
const PER = 8;
type Line = { month: string; rate: number; amount: number; paid: number; status: CommissionMonth['status'] };
type Row = { key: number; id: number; name: string; type: string | null; rate: number; startsOn: string; endsOn: string | null; earned: number; paid: number; lines: Line[] };

// Per beneficiary: the commission of each month they are named on, and their share of what was paid.
const rows = computed<Row[]>(() => {
    const by = new Map<number, Row>(); // one row per contract period, not per person
    for (const m of inPeriod.value) {
        for (const b of m.beneficiaries) {
            const r = by.get(b.ref) ?? { key: b.ref, id: b.id, name: b.name, type: b.type, rate: b.rate, startsOn: b.startsOn, endsOn: b.endsOn, earned: 0, paid: 0, lines: [] };
            const got = b.paid;
            r.earned += b.amount;
            r.paid += got;
            r.lines.unshift({ month: m.month, rate: b.rate, amount: b.amount, paid: got, status: m.status });
            by.set(b.ref, r);
        }
    }
    return [...by.values()].sort((a, b) => b.earned - a.earned);
});
const filtered = computed(() => rows.value.filter((r) => !q.value.trim() || r.name.toLowerCase().includes(q.value.trim().toLowerCase())));
const shown = computed(() => filtered.value.slice((page.value - 1) * PER, page.value * PER));
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / PER)));
watch([q, period], () => (page.value = 1));

const earned = computed(() => inPeriod.value.reduce((t, m) => t + m.commission, 0));
const paid = computed(() => inPeriod.value.reduce((t, m) => t + m.paid, 0));
const rents = computed(() => inPeriod.value.reduce((t, m) => t + m.rentTotal, 0));
const due = computed(() => inPeriod.value.filter((m) => m.closed).reduce((t, m) => t + m.balance, 0));
const pct = (a: number, b: number) => (b ? Math.min(100, Math.round((a / b) * 100)) : 0);
const typeLabel = (t: string | null) => (t === 'owner' ? 'Proprietor' : t === 'manager' ? 'App manager' : 'Administrator');
// Charts ignore the period filter: they always show the trend over the whole history.
const last = computed(() => props.months.slice(-12));
const shortMonth = (k: string) => new Date(`${k}-01T00:00:00`).toLocaleDateString(dateLocale(), { month: 'short', year: '2-digit' });
const yearly = computed(() => {
    const by = new Map<string, { commission: number; paid: number; rents: number }>();
    for (const m of props.months) {
        const y = m.month.slice(0, 4);
        const r = by.get(y) ?? { commission: 0, paid: 0, rents: 0 };
        r.commission += m.commission;
        r.rents += m.rentTotal;
        r.paid += m.paid;
        by.set(y, r);
    }
    return [...by.entries()].sort(([x], [y]) => x.localeCompare(y)).map(([year, v]) => ({ year, ...v }));
});
// One chart for everything: earned, paid and unpaid, by month (last 12) or by year.
const view = ref<'months' | 'years'>('months');
const points = computed(() =>
    view.value === 'months'
        ? last.value.map((m) => ({ label: shortMonth(m.month), commission: m.commission, paid: m.paid, rate: m.rate }))
        : yearly.value.map((y) => ({ label: y.year, commission: y.commission, paid: y.paid, rate: y.rents ? Math.round((y.commission / y.rents) * 10000) / 100 : 0 })),
);
// Three areas, one colour each: commission rate in % (blue, right axis), paid (green) and unpaid (red) amounts.
const COLORS = { commission: C.accent, paid: C.green, unpaid: '#FF3B30' };
const chartOptions = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'area', height: 320, toolbar: { show: false } },
        colors: [COLORS.paid, COLORS.unpaid, COLORS.commission],
        stroke: { width: 3, curve: 'smooth' },
        fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.35, opacityTo: 0.02, stops: [0, 95, 100] } },
        markers: { size: 4, strokeWidth: 2, strokeColors: '#fff', hover: { size: 6 } },
        dataLabels: { enabled: false },
        xaxis: { categories: points.value.map((p) => p.label), labels: { style: { fontSize: '11px' } }, axisBorder: { show: false }, axisTicks: { show: false } },
        yaxis: [
            { seriesName: 'Paid', labels: { formatter: (v: number) => compact(v) } },
            { seriesName: 'Paid', show: false },
            { seriesName: 'Commission rate', opposite: true, min: 0, labels: { formatter: (v: number) => `${Math.round(v * 100) / 100}%` } },
        ],
        legend: { position: 'top', horizontalAlign: 'right', markers: { size: 6 } },
        tooltip: { shared: true, intersect: false, y: [{ formatter: (v: number) => formatFCFA(v) }, { formatter: (v: number) => formatFCFA(v) }, { formatter: (v: number) => `${v}%` }] },
    }),
);
const series = computed(() => [
    { name: trans('Paid'), data: points.value.map((p) => p.paid) },
    { name: trans('Unpaid'), data: points.value.map((p) => Math.max(0, p.commission - p.paid)) },
    { name: trans('Commission rate'), data: points.value.map((p) => p.rate) },
]);
const top = computed(() => rows.value[0]);
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase">{{ $t('Financial report') }}</p>
                <h1 class="text-[28px] font-semibold tracking-tight text-slate-900">{{ $t('Commission report') }}</h1>
                <p class="text-sm text-slate-500">
                    {{ $t('Who earned what commission, month by month — :a.', { a: period === 'all' ? $t('All time') : monthLabel(period) }) }}
                </p>
            </div>
        </div>

        <StatStrip
            :lead="{ label: 'Commission earned', value: formatFCFA(earned), tone: 'text-bf-accent' }"
            :items="[
                { label: 'Paid so far', value: formatFCFA(paid) },
                { label: 'Still to pay', value: formatFCFA(due) },
                { label: 'Total rents', value: formatFCFA(rents) },
                { label: 'Top beneficiary', value: top?.name ?? '—' },
            ]"
        />

        <div class="border-b border-slate-200/70 pb-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-[15px] font-semibold">{{ $t('Commission rate, paid and unpaid') }}</h2>
                    <p class="mb-2 text-[12.5px] text-slate-500">{{ view === 'months' ? $t('Last 12 months') : $t('Year by year') }}</p>
                </div>
                <div class="flex shrink-0 rounded-xl bg-slate-100 p-0.5 text-[12px] font-medium">
                    <button v-for="o in (['months', 'years'] as const)" :key="o" class="rounded-[10px] px-3 py-1 transition" :class="view === o ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500'" @click="view = o">{{ $t(o === 'months' ? 'Months' : 'Years') }}</button>
                </div>
            </div>
            <VueApexCharts v-if="points.length" :key="view" type="area" height="320" :options="chartOptions" :series="series" />
            <p v-else class="py-10 text-center text-[13px] text-slate-400">{{ $t('No rent paid yet, so no commission.') }}</p>
        </div>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900">{{ $t('Beneficiary breakdown') }}</h2>
                <p class="mt-1 text-[12.5px] text-slate-500">{{ $t('Open a row to see the contract and its months.') }}</p>
            </div>
            <div class="flex w-full flex-wrap gap-2 sm:w-auto">
                <select v-model="period" :class="inputCls" class="sm:w-48">
                    <option value="all">{{ $t('All time') }}</option>
                    <option v-for="p in periods" :key="p" :value="p">{{ $tr(monthLabel(p)) }}</option>
                </select>
                <div class="relative w-full sm:w-64">
                    <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input v-model="q" :class="inputCls" class="!pl-9" :placeholder="$t('Search a beneficiary…')" />
                </div>
            </div>
        </div>

        <section :class="card" class="w-full overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase">
                        <tr>
                            <th class="p-3.5 pl-6 text-left">{{ $t('Beneficiary') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Contract period') }}</th>
                            <th class="p-3.5 text-right">{{ $t('Commission') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Paid') }}</th>
                            <th class="p-3.5 text-right">{{ $t('Outstanding') }}</th>
                            <th class="w-24 p-3.5 pr-6" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template v-for="r in shown" :key="r.key">
                            <tr class="cursor-pointer transition hover:bg-slate-50/70" @click="router.visit(`/reports/commission/${r.key}`)">
                                <td class="p-3.5 pl-6">
                                    <div class="flex items-center gap-3">
                                        <AvatarInitialsComponent :name="r.name" size="md" />
                                        <div>
                                            <p class="font-semibold text-slate-900">{{ r.name }}</p>
                                            <p class="text-xs text-slate-400">{{ $t(typeLabel(r.type)) }} · {{ $t(':a months', { a: String(r.lines.length) }) }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <p class="font-medium text-slate-900">{{ formatDate(r.startsOn) }} → {{ r.endsOn ? formatDate(r.endsOn) : $t('No end date') }}</p>
                                    <p class="text-xs text-slate-400">{{ $t('Rate :a%', { a: String(r.rate) }) }}</p>
                                </td>
                                <td class="p-3.5 text-right">
                                    <p class="font-semibold text-slate-900 tabular-nums">{{ formatFCFA(r.earned) }}</p>
                                    <p class="text-xs text-slate-400">{{ $t(':a% of total', { a: String(pct(r.earned, earned)) }) }}</p>
                                </td>
                                <td class="p-3.5">
                                    <div class="h-1.5 w-28 rounded-full bg-slate-200">
                                        <div class="h-full rounded-full" :class="pct(r.paid, r.earned) >= 90 ? 'bg-emerald-500' : pct(r.paid, r.earned) >= 60 ? 'bg-bf-accent' : 'bg-amber-500'" :style="{ width: pct(r.paid, r.earned) + '%' }" />
                                    </div>
                                    <p class="mt-1 text-[11px] text-slate-400">{{ $t(':a% of :b', { a: String(pct(r.paid, r.earned)), b: formatFCFA(r.earned) }) }}</p>
                                </td>
                                <td class="p-3.5 text-right font-medium tabular-nums" :class="r.earned - r.paid > 0 ? 'text-red-600' : 'text-emerald-600'">
                                    {{ formatFCFA(r.earned - r.paid) }}
                                </td>
                                <td class="p-3.5 pr-6" @click.stop>
                                    <div class="flex items-center justify-end gap-1">
                                        <button class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent" :aria-label="$t('Open details')" @click="router.visit(`/reports/commission/${r.key}`)">
                                            <ArrowRight class="h-4 w-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                        <tr v-if="!filtered.length">
                            <td colspan="6" class="px-6 py-14 text-center text-slate-400">{{ $t('No beneficiary is set for these months.') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <PaginationComponent :current-page="page" :total-pages="pages" :total-items="filtered.length" :items-per-page="PER" @change-page="page = $event" />
        </section>
    </div>
</template>
