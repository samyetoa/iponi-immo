<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { tr } from '@/lib/locale';
import { Download, Search, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import type { ApexOptions } from 'apexcharts';
import VueApexCharts from 'vue3-apexcharts';
import { C, baseOptions, compact, monthLabel } from '../../chartTheme';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import MReportHero from '../MReportHero.vue';
import { COLORS } from '../ui';
import { TODAY, formatDate } from '../../shared';
import {
    formatFCFA,
    useBoutikFlowStore,
    visibleComplexes,
} from '../../useBoutikFlowStore';

// The three desktop "Reports" pages: rent collection, arrears ageing, tenant statements.
const props = defineProps<{ kind: string }>();
const { state, pushToast } = useBoutikFlowStore();

type Key = 'collection' | 'aging' | 'statement';
const key = computed<Key>(() =>
    props.kind === 'aging' || props.kind === 'statement'
        ? props.kind
        : 'collection',
);

const pct = (a: number, b: number) => (b ? Math.round((a / b) * 100) : 0);
const bal = (i: { amountDue: number; amountPaid: number }) =>
    Math.max(0, i.amountDue - i.amountPaid);

const billed = computed(() =>
    state.invoices.reduce((a, i) => a + i.amountDue, 0),
);
const paid = computed(() =>
    state.invoices.reduce((a, i) => a + i.amountPaid, 0),
);
const outstanding = computed(() =>
    state.invoices.reduce((a, i) => a + bal(i), 0),
);

// ── Rent collection ──
const perComplex = computed(() =>
    visibleComplexes.value.map((c) => {
        const inv = state.invoices.filter((i) => i.complexId === c.id);
        const b = inv.reduce((a, i) => a + i.amountDue, 0);
        const p = inv.reduce((a, i) => a + i.amountPaid, 0);
        return {
            name: c.name,
            billed: b,
            paid: p,
            due: b - p,
            rate: pct(p, b),
        };
    }),
);
const year = computed(() => {
    const [y, m] = TODAY.split('-').map(Number);
    return Array.from({ length: 12 }, (_, i) => {
        const d = new Date(y, m - 1 - (11 - i), 1);
        const ym = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
        return {
            ym,
            collected: state.receipts
                .filter((r) => r.paidAt.slice(0, 7) === ym)
                .reduce((a, r) => a + r.amountPaid, 0),
            billed: state.invoices
                .filter((i) => i.dueDate.slice(0, 7) === ym)
                .reduce((a, i) => a + i.amountDue, 0),
        };
    });
});

// ── Ageing ──
const BUCKETS: [string, number, number, string][] = [
    ['Not yet late', 0, 0, COLORS.green],
    ['1 – 30 days', 1, 30, COLORS.orange],
    ['31 – 60 days', 31, 60, '#ff6a3d'],
    ['60+ days', 61, 99999, COLORS.red],
];
const aging = computed(() => {
    const open = state.invoices.filter((i) => bal(i) > 0);
    return BUCKETS.map(([label, lo, hi, color]) => {
        const list = open.filter((i) => i.daysLate >= lo && i.daysLate <= hi);
        return {
            label,
            color,
            count: list.length,
            amount: list.reduce((a, i) => a + bal(i), 0),
        };
    });
});

// ── Statements ──
const statements = computed(() =>
    state.tenants.map((t) => {
        const inv = state.invoices.filter((i) => i.tenantId === t.id);
        const b = inv.reduce((a, i) => a + i.amountDue, 0);
        const p = inv.reduce((a, i) => a + i.amountPaid, 0);
        return {
            id: t.id,
            name: t.contactName,
            billed: b,
            paid: p,
            balance: b - p,
            rate: pct(p, b),
        };
    }),
);
const q = ref('');
const PER = 8;
const page = ref(1);
watch([key, q], () => {
    page.value = 1;
});
const shownStatements = computed(() => {
    const s = q.value.trim().toLowerCase();
    return statements.value.filter(
        (t) => !s || t.name.toLowerCase().includes(s),
    );
});
const pages = computed(() =>
    Math.max(1, Math.ceil(shownStatements.value.length / PER)),
);
const pageStatements = computed(() =>
    shownStatements.value.slice((page.value - 1) * PER, page.value * PER),
);
const from = computed(() =>
    shownStatements.value.length ? (page.value - 1) * PER + 1 : 0,
);
const to = computed(() =>
    Math.min(page.value * PER, shownStatements.value.length),
);

// ── Header / stats per report (same figures as the desktop strip) ──
const heading = computed(
    () =>
        ({
            collection: [
                'Rent Collection',
                'Billed versus collected, per complex and per month',
            ],
            aging: [
                'Arrears Ageing',
                'Outstanding balances by how late they are',
            ],
            statement: [
                'Tenant Statements',
                'Billed, paid and balance for every tenant',
            ],
        })[key.value],
);
const strip = computed<{
    lead: { label: string; value: string; tone: string; note?: string };
    items: { label: string; value: string | number; tone?: string }[];
}>(() => {
    if (key.value === 'collection')
        return {
            lead: {
                label: 'Collected',
                value: formatFCFA(paid.value),
                tone: '#65a30d',
                note: pct(paid.value, billed.value) + '%',
            },
            items: [
                { label: 'Billed', value: formatFCFA(billed.value) },
                {
                    label: 'Outstanding',
                    value: formatFCFA(outstanding.value),
                    tone: '#ef4444',
                },
                { label: 'Invoices', value: state.invoices.length },
                { label: 'Complexes', value: visibleComplexes.value.length },
            ],
        };
    if (key.value === 'aging') {
        const late = aging.value.slice(1).reduce((a, b) => a + b.amount, 0);
        return {
            lead: {
                label: 'Total outstanding',
                value: formatFCFA(outstanding.value),
                tone: '#ef4444',
            },
            items: [
                {
                    label: 'Not yet late',
                    value: formatFCFA(aging.value[0].amount),
                    tone: '#65a30d',
                },
                { label: 'Past due', value: formatFCFA(late) },
                {
                    label: '60+ days',
                    value: formatFCFA(aging.value[3].amount),
                    tone: '#ef4444',
                },
                {
                    label: 'Open invoices',
                    value: aging.value.reduce((a, b) => a + b.count, 0),
                },
            ],
        };
    }
    const worst = [...statements.value].sort(
        (a, b) => b.balance - a.balance,
    )[0];
    return {
        lead: {
            label: 'Total outstanding',
            value: formatFCFA(outstanding.value),
            tone: '#ef4444',
        },
        items: [
            { label: 'Tenants', value: statements.value.length },
            {
                label: 'In arrears',
                value: statements.value.filter((s) => s.balance > 0).length,
                tone: '#ef4444',
            },
            {
                label: 'Largest balance',
                value: worst ? formatFCFA(Math.max(0, worst.balance)) : '—',
            },
            { label: 'As of', value: formatDate(TODAY) },
        ],
    };
});

// ── Charts (same as desktop) ──
const axisBase = { axisBorder: { show: false }, axisTicks: { show: false } };
const legend = {
    position: 'top' as const,
    horizontalAlign: 'right' as const,
    fontSize: '11.5px',
    offsetY: -6,
};
const collectionOpts = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'line', height: 210 },
        colors: [C.accent, C.orange],
        stroke: { width: [0, 2.5], curve: 'smooth', dashArray: [0, 4] },
        plotOptions: {
            bar: {
                columnWidth: '50%',
                borderRadius: 4,
                borderRadiusApplication: 'end',
            },
        },
        markers: { size: 0 },
        grid: { show: false, padding: { left: 6, right: 6 } },
        xaxis: {
            categories: year.value.map((m) => monthLabel(m.ym)),
            ...axisBase,
            labels: {
                rotate: -45,
                rotateAlways: true,
                style: { fontSize: '10px' },
            },
        },
        yaxis: {
            tickAmount: 3,
            labels: {
                formatter: (v: number) => compact(v),
                style: { fontSize: '11px' },
            },
        },
        tooltip: {
            shared: true,
            intersect: false,
            y: { formatter: (v: number) => formatFCFA(v) },
        },
        legend,
    }),
);
const collectionSeries = computed(() => [
    {
        name: trans('Collected'),
        type: 'column',
        data: year.value.map((m) => m.collected),
    },
    { name: trans('Billed'), type: 'line', data: year.value.map((m) => m.billed) },
]);
const agingOpts = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'bar', height: 110, stacked: true },
        colors: BUCKETS.map((b) => b[3]),
        plotOptions: {
            bar: {
                horizontal: true,
                barHeight: '46%',
                borderRadius: 6,
                borderRadiusApplication: 'around',
                borderRadiusWhenStacked: 'all',
            },
        },
        stroke: { width: 2, colors: ['#ffffff'] },
        dataLabels: {
            enabled: true,
            formatter: (v: number) => (v ? compact(v) : ''),
            style: { fontSize: '10px', fontWeight: 600, colors: ['#ffffff'] },
        },
        grid: {
            show: false,
            padding: { top: -8, bottom: -6, left: 0, right: 0 },
        },
        xaxis: {
            categories: [trans('Outstanding')],
            labels: { show: false },
            ...axisBase,
        },
        yaxis: { show: false },
        tooltip: {
            shared: false,
            y: { formatter: (v: number) => formatFCFA(v) },
        },
        legend: { position: 'bottom', fontSize: '11px' },
    }),
);
const agingSeries = computed(() =>
    aging.value.map((a) => ({ name: tr(a.label), data: [a.amount] })),
);
const statementOpts = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'line', height: 230, stacked: false },
        colors: [C.green, '#d9d9de', C.indigo],
        stroke: { width: [0, 0, 2.5], curve: 'smooth' },
        plotOptions: {
            bar: {
                columnWidth: '50%',
                borderRadius: 5,
                borderRadiusApplication: 'end',
            },
        },
        markers: { size: [0, 0, 4], strokeColors: '#fff', strokeWidth: 2 },
        grid: { show: false, padding: { left: 6, right: 6 } },
        xaxis: {
            categories: statements.value.map((s) => s.name),
            ...axisBase,
            labels: {
                rotate: -45,
                rotateAlways: true,
                trim: true,
                maxHeight: 70,
                style: { fontSize: '10px' },
            },
        },
        yaxis: [
            {
                seriesName: 'Paid',
                tickAmount: 3,
                labels: {
                    formatter: (v: number) => compact(v),
                    style: { fontSize: '11px' },
                },
            },
            { seriesName: 'Paid', show: false },
            {
                seriesName: 'Rate',
                opposite: true,
                min: 0,
                max: 100,
                tickAmount: 2,
                labels: {
                    formatter: (v: number) => v + '%',
                    style: { fontSize: '11px' },
                },
            },
        ],
        tooltip: {
            shared: true,
            intersect: false,
            y: [
                { formatter: (v: number) => formatFCFA(v) },
                { formatter: (v: number) => formatFCFA(v) },
                { formatter: (v: number) => v + '%' },
            ],
        },
        legend,
    }),
);
const statementSeries = computed(() => [
    { name: trans('Paid'), type: 'column', data: statements.value.map((s) => s.paid) },
    {
        name: trans('Outstanding'),
        type: 'column',
        data: statements.value.map((s) => Math.max(0, s.balance)),
    },
    { name: trans('Rate'), type: 'line', data: statements.value.map((s) => s.rate) },
]);
const statementWidth = computed(() =>
    Math.max(300, statements.value.length * 46),
);

const agingMax = computed(() =>
    Math.max(1, ...aging.value.map((a) => a.amount)),
);
const rateColor = (r: number) =>
    r >= 90 ? '#16a34a' : r >= 60 ? '#0071e3' : '#f59e0b';

// ── Export (same CSV as desktop) ──
const exportCsv = () => {
    const head =
        key.value === 'collection'
            ? ['Complex', 'Billed', 'Collected', 'Outstanding', 'Rate']
            : key.value === 'aging'
              ? ['Bucket', 'Invoices', 'Outstanding', 'Share']
              : ['Tenant', 'Billed', 'Paid', 'Balance', 'Rate'];
    const rows: (string | number)[][] =
        key.value === 'collection'
            ? perComplex.value.map((c) => [
                  c.name,
                  formatFCFA(c.billed),
                  formatFCFA(c.paid),
                  formatFCFA(c.due),
                  c.rate + '%',
              ])
            : key.value === 'aging'
              ? aging.value.map((a) => [
                    a.label,
                    a.count,
                    formatFCFA(a.amount),
                    pct(a.amount, outstanding.value) + '%',
                ])
              : statements.value.map((s) => [
                    s.name,
                    formatFCFA(s.billed),
                    formatFCFA(s.paid),
                    formatFCFA(s.balance),
                    s.rate + '%',
                ]);
    const csv = [head, ...rows]
        .map((r) => r.map((c) => `"${tr(c)}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = `boutikflow-${key.value}.csv`;
    a.click();
    pushToast('Report exported', a.download, 'indigo');
};

const cardCls =
    'rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
</script>

<template>
    <MPage :title="$t(heading[0])">
        <template #trailing>
            <button
                class="grid size-10 place-items-center rounded-full text-[#44474e] active:bg-black/[.06]"
                :aria-label="$t('Export CSV')"
                @click="exportCsv"
            >
                <Download :size="21" />
            </button>
        </template>

        <div class="space-y-3 px-4">
            <MReportHero
                :label="$t(strip.lead.label)"
                :pill="$t('As of :a', { a: String(formatDate(TODAY)) })"
                :value="strip.lead.value"
                :context="$t(heading[1])"
                :ring="key === 'collection' ? pct(paid, billed) : undefined"
                :facts="
                    strip.items
                        .slice(0, 3)
                        .map((i) => ({
                            label: $t(i.label),
                            value: i.value,
                            tone: i.tone,
                        }))
                "
            />

            <!-- ═══ Rent collection ═══ -->
            <template v-if="key === 'collection'">
                <div class="px-1 py-2">
                    <div class="flex items-baseline justify-between gap-2">
                        <h2 class="text-[15px] font-bold">
                            {{ $t('Collection · last 12 months') }}
                        </h2>
                        <span
                            class="flex items-center gap-3 text-[11.5px] text-[#737373]"
                            ><span class="flex items-center gap-1"
                                ><i
                                    class="size-2 rounded-full bg-[#0071e3]"
                                />{{ $t('Collected') }}</span
                            ><span class="flex items-center gap-1"
                                ><i
                                    class="size-2 rounded-full bg-[#f97316]"
                                />{{ $t('Billed') }}</span
                            ></span
                        >
                    </div>
                    <VueApexCharts
                        type="line"
                        height="210"
                        :options="collectionOpts"
                        :series="collectionSeries"
                        class="-mx-1 mt-2"
                    />
                </div>

                <h2
                    class="px-1 pt-1 text-[13px] font-semibold tracking-wide text-[#737373] uppercase"
                >
                    {{ $t(':a detail', { a: String($t(heading[0])) }) }}
                </h2>
                <article
                    v-for="c in perComplex"
                    :key="c.name"
                    :class="cardCls"
                    class="p-3.5"
                >
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="min-w-0 truncate text-[15px] font-bold">
                            {{ c.name }}
                        </p>
                        <p
                            class="shrink-0 text-[13px] font-bold tabular-nums"
                            :style="{ color: rateColor(c.rate) }"
                        >
                            {{ c.rate }}%
                        </p>
                    </div>
                    <div
                        class="mt-2 h-1.5 overflow-hidden rounded-full bg-[#f0f0f2]"
                    >
                        <i
                            class="block h-full rounded-full"
                            :style="{
                                width: c.rate + '%',
                                background: rateColor(c.rate),
                            }"
                        />
                    </div>
                    <dl class="mt-3 grid grid-cols-3 gap-2 text-[12px]">
                        <div class="min-w-0">
                            <dt class="text-[11px] text-[#737373]">
                                {{ $t('Billed') }}
                            </dt>
                            <dd class="truncate font-semibold tabular-nums">
                                {{ formatFCFA(c.billed) }}
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-[11px] text-[#737373]">
                                {{ $t('Collected') }}
                            </dt>
                            <dd
                                class="truncate font-semibold text-[#16a34a] tabular-nums"
                            >
                                {{ formatFCFA(c.paid) }}
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-[11px] text-[#737373]">
                                {{ $t('Outstanding') }}
                            </dt>
                            <dd
                                class="truncate font-semibold tabular-nums"
                                :class="c.due > 0 ? 'text-[#ef4444]' : ''"
                            >
                                {{ formatFCFA(c.due) }}
                            </dd>
                        </div>
                    </dl>
                </article>
            </template>

            <!-- ═══ Arrears ageing ═══ -->
            <template v-else-if="key === 'aging'">
                <div class="px-1 py-2">
                    <h2 class="text-[15px] font-bold">
                        {{ $t('Outstanding by age') }}
                    </h2>
                    <VueApexCharts
                        type="bar"
                        height="110"
                        :options="agingOpts"
                        :series="agingSeries"
                    />
                    <div v-for="a in aging" :key="a.label" class="mt-4">
                        <div
                            class="flex items-center justify-between gap-3 text-[14px]"
                        >
                            <span
                                class="flex min-w-0 items-center gap-2 font-semibold"
                                ><i
                                    class="size-2.5 shrink-0 rounded-full"
                                    :style="{ background: a.color }"
                                /><span class="truncate">{{
                                    $t(a.label)
                                }}</span></span
                            >
                            <b class="shrink-0 tabular-nums">{{
                                formatFCFA(a.amount)
                            }}</b>
                        </div>
                        <div
                            class="mt-1.5 h-2 overflow-hidden rounded-full bg-[#f0f0f2]"
                        >
                            <i
                                class="block h-full rounded-full transition-all duration-700"
                                :style="{
                                    width: (a.amount / agingMax) * 100 + '%',
                                    background: a.color,
                                }"
                            />
                        </div>
                        <p class="mt-1 text-[11.5px] text-[#737373]">
                            {{ $t(':a invoices', { a: String(a.count) }) }} ·
                            {{ $t('Share') }} {{ pct(a.amount, outstanding) }}%
                        </p>
                    </div>
                </div>
            </template>

            <!-- ═══ Tenant statements ═══ -->
            <template v-else>
                <div class="px-1 py-2">
                    <h2 class="text-[15px] font-bold">
                        {{
                            $t(
                                'Paid, outstanding and collection rate per tenant',
                            )
                        }}
                    </h2>
                    <div class="-mx-1 mt-2 overflow-x-auto">
                        <div :style="{ minWidth: statementWidth + 'px' }">
                            <VueApexCharts
                                type="line"
                                height="230"
                                :options="statementOpts"
                                :series="statementSeries"
                            />
                        </div>
                    </div>
                </div>

                <div
                    class="flex h-12 items-center gap-3 rounded-xl bg-[#e9eaee] pr-3 pl-4 transition-colors focus-within:bg-[#e1e3e8]"
                >
                    <Search
                        :size="18"
                        :stroke-width="2.2"
                        class="shrink-0 text-[#44474e]"
                    />
                    <input
                        v-model="q"
                        :placeholder="$t('Search tenants…')"
                        class="min-w-0 flex-1 bg-transparent text-[16px] outline-none placeholder:text-[#5c5f66]"
                    />
                    <button
                        v-if="q"
                        type="button"
                        class="grid size-5 place-items-center rounded-full bg-[#44474e]/20"
                        :aria-label="$t('Clear')"
                        @click="q = ''"
                    >
                        <X :size="12" :stroke-width="2.8" />
                    </button>
                </div>

                <article
                    v-for="s in pageStatements"
                    :key="s.id"
                    :class="cardCls"
                    class="p-3.5"
                >
                    <div class="flex items-center gap-3">
                        <AvatarInitialsComponent
                            :name="s.name"
                            size="md"
                            class="shrink-0"
                        />
                        <p
                            class="min-w-0 flex-1 truncate text-[15px] font-bold"
                        >
                            {{ s.name }}
                        </p>
                        <p
                            class="shrink-0 text-[13px] font-bold tabular-nums"
                            :style="{ color: rateColor(s.rate) }"
                        >
                            {{ s.rate }}%
                        </p>
                    </div>
                    <div
                        class="mt-2.5 h-1.5 overflow-hidden rounded-full bg-[#f0f0f2]"
                    >
                        <i
                            class="block h-full rounded-full"
                            :style="{
                                width: s.rate + '%',
                                background: rateColor(s.rate),
                            }"
                        />
                    </div>
                    <dl class="mt-3 grid grid-cols-3 gap-2 text-[12px]">
                        <div class="min-w-0">
                            <dt class="text-[11px] text-[#737373]">
                                {{ $t('Billed') }}
                            </dt>
                            <dd class="truncate font-semibold tabular-nums">
                                {{ formatFCFA(s.billed) }}
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-[11px] text-[#737373]">
                                {{ $t('Paid') }}
                            </dt>
                            <dd
                                class="truncate font-semibold text-[#16a34a] tabular-nums"
                            >
                                {{ formatFCFA(s.paid) }}
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-[11px] text-[#737373]">
                                {{ $t('Balance') }}
                            </dt>
                            <dd
                                class="truncate font-semibold tabular-nums"
                                :class="s.balance > 0 ? 'text-[#ef4444]' : ''"
                            >
                                {{ formatFCFA(s.balance) }}
                            </dd>
                        </div>
                    </dl>
                </article>

                <div
                    v-if="!shownStatements.length"
                    class="grid place-items-center gap-1 px-8 py-12 text-center"
                >
                    <p class="text-[16px] font-bold">
                        {{ $t('No tenant matches your search.') }}
                    </p>
                </div>
                <MPager
                    v-if="shownStatements.length > PER"
                    :page="page"
                    :pages="pages"
                    :from="from"
                    :to="to"
                    :total="shownStatements.length"
                    @go="page = $event"
                />
            </template>
        </div>
    </MPage>
</template>
