<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { tr } from '@/lib/locale';
import type { ApexOptions } from 'apexcharts';
import { computed, ref, watch } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import PaginationComponent from './PaginationComponent.vue';
import { C, baseOptions, compact, monthLabel } from './chartTheme';
import { TODAY, btnPrimary, card, formatDate } from './shared';
import StatStrip from './StatStrip.vue';
import {
    visibleComplexes,
    formatFCFA,
    useBoutikFlowStore,
} from './useBoutikFlowStore';

const props = defineProps<{ kind: string }>();
const { state, pushToast } = useBoutikFlowStore();

type Key = 'collection' | 'aging' | 'statement';
const key = computed<Key>(() =>
    props.kind === 'aging' || props.kind === 'statement'
        ? props.kind
        : 'collection',
);
const page = ref(1);
const PER = 8;
watch(key, () => {
    page.value = 1;
});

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
// ── Ageing ──
const BUCKETS: [string, number, number, string][] = [
    ['Not yet late', 0, 0, C.green],
    ['1 – 30 days', 1, 30, C.orange],
    ['31 – 60 days', 31, 60, '#FF6A3D'],
    ['60+ days', 61, 99999, C.red],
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
            name: t.contactName,
            billed: b,
            paid: p,
            balance: b - p,
            rate: pct(p, b),
        };
    }),
);

// ── Table model ──
const table = computed<{
    head: { label: string; right?: boolean }[];
    rows: (string | number)[][];
    tenantCol?: boolean;
}>(() => {
    if (key.value === 'collection')
        return {
            head: [
                { label: 'Complex' },
                { label: 'Billed', right: true },
                { label: 'Collected', right: true },
                { label: 'Outstanding', right: true },
                { label: 'Rate', right: true },
            ],
            rows: perComplex.value.map((c) => [
                c.name,
                formatFCFA(c.billed),
                formatFCFA(c.paid),
                formatFCFA(c.due),
                c.rate + '%',
            ]),
        };
    if (key.value === 'aging')
        return {
            head: [
                { label: 'Bucket' },
                { label: 'Invoices', right: true },
                { label: 'Outstanding', right: true },
                { label: 'Share', right: true },
            ],
            rows: aging.value.map((a) => [
                a.label,
                a.count,
                formatFCFA(a.amount),
                pct(a.amount, outstanding.value) + '%',
            ]),
        };
    return {
        head: [
            { label: 'Tenant' },
            { label: 'Billed', right: true },
            { label: 'Paid', right: true },
            { label: 'Balance', right: true },
            { label: 'Rate', right: true },
        ],
        rows: statements.value.map((s) => [
            s.name,
            formatFCFA(s.billed),
            formatFCFA(s.paid),
            formatFCFA(s.balance),
            s.rate + '%',
        ]),
        tenantCol: true,
    };
});
const pages = computed(() =>
    Math.max(1, Math.ceil(table.value.rows.length / PER)),
);
const pageRows = computed(() =>
    table.value.rows.slice((page.value - 1) * PER, page.value * PER),
);

const exportCsv = () => {
    const csv = [table.value.head.map((h) => h.label), ...table.value.rows]
        .map((r) => r.map((c) => `"${tr(c)}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = `boutikflow-${key.value}.csv`;
    a.click();
    pushToast('Report exported', `boutikflow-${key.value}.csv`, 'indigo');
};

// ── Strip per report ──
const strip = computed(() => {
    if (key.value === 'collection')
        return {
            lead: {
                label: 'Collected',
                value: formatFCFA(paid.value),
                tone: 'text-emerald-600',
                note: pct(paid.value, billed.value) + '%',
            },
            items: [
                { label: 'Billed', value: formatFCFA(billed.value) },
                {
                    label: 'Outstanding',
                    value: formatFCFA(outstanding.value),
                    tone: 'text-rose-600',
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
                tone: 'text-rose-600',
            },
            items: [
                {
                    label: 'Not yet late',
                    value: formatFCFA(aging.value[0].amount),
                    tone: 'text-emerald-600',
                },
                { label: 'Past due', value: formatFCFA(late) },
                {
                    label: '60+ days',
                    value: formatFCFA(aging.value[3].amount),
                    tone: 'text-rose-600',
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
            tone: 'text-rose-600',
        },
        items: [
            { label: 'Tenants', value: statements.value.length },
            {
                label: 'In arrears',
                value: statements.value.filter((s) => s.balance > 0).length,
                tone: 'text-rose-600',
            },
            {
                label: 'Largest balance',
                value: worst ? formatFCFA(Math.max(0, worst.balance)) : '—',
            },
            { label: 'As of', value: formatDate(TODAY) },
        ],
    };
});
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

// ── Charts ──
const money = { y: { formatter: (v: number) => formatFCFA(v) } };
const axisBase = { axisBorder: { show: false }, axisTicks: { show: false } };

// One slim, stacked horizontal chart for every report
const rowsFor = computed(() =>
    key.value === 'collection'
        ? perComplex.value.length
        : key.value === 'aging'
          ? 1
          : statements.value.length,
);
const mainHeight = computed(() =>
    key.value === 'collection'
        ? 190
        : key.value === 'statement'
          ? 210
          : Math.max(92, rowsFor.value * 30 + 44),
);
const chartType = computed(() => (key.value === 'aging' ? 'bar' : 'line'));

// Rolling 12 months ending today: money collected (receipts) vs billed (invoices)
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
const mainOptions = computed<ApexOptions>(() => {
    if (key.value === 'statement')
        return baseOptions({
            chart: { type: 'line', height: mainHeight.value, stacked: false },
            colors: [C.green, '#d9d9de', C.indigo],
            stroke: { width: [0, 0, 2.5], curve: 'smooth' },
            plotOptions: {
                bar: {
                    columnWidth: '34%',
                    borderRadius: 6,
                    borderRadiusApplication: 'end',
                },
            },
            markers: {
                size: [0, 0, 4],
                strokeColors: '#f5f5f7',
                strokeWidth: 2,
            },
            grid: {
                borderColor: '#e8e8ed',
                strokeDashArray: 4,
                padding: { top: -8, left: 4, right: 4 },
            },
            xaxis: {
                categories: statements.value.map((s) => s.name),
                ...axisBase,
                labels: {
                    rotate: -30,
                    rotateAlways: statements.value.length > 5,
                    trim: true,
                    maxHeight: 60,
                    style: { fontSize: '11px' },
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
            legend: {
                position: 'top',
                horizontalAlign: 'right',
                fontSize: '11.5px',
                offsetY: -6,
            },
        });
    if (key.value === 'collection')
        return baseOptions({
            chart: { type: 'line', height: mainHeight.value },
            colors: [C.accent, C.orange],
            stroke: { width: [0, 2.5], curve: 'smooth', dashArray: [0, 4] },
            plotOptions: {
                bar: {
                    columnWidth: '38%',
                    borderRadius: 5,
                    borderRadiusApplication: 'end',
                },
            },
            fill: { opacity: [1, 1] },
            markers: { size: [0, 0], hover: { size: 4 } },
            grid: {
                borderColor: '#e8e8ed',
                strokeDashArray: 4,
                padding: { top: -8, left: 4, right: 4 },
            },
            xaxis: {
                categories: year.value.map((m) => monthLabel(m.ym)),
                ...axisBase,
                labels: { style: { fontSize: '11px' } },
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
            legend: {
                position: 'top',
                horizontalAlign: 'right',
                fontSize: '11.5px',
                offsetY: -6,
            },
        });
    const cats =
        key.value === 'aging'
            ? ['Outstanding']
            : statements.value.map((s) => s.name);
    const colors =
        key.value === 'aging'
            ? BUCKETS.map((b) => b[3])
            : [C.accent, '#d9d9de'];
    return baseOptions({
        chart: {
            type: 'bar',
            height: mainHeight.value,
            stacked: true,
            sparkline: { enabled: false },
        },
        colors,
        plotOptions: {
            bar: {
                horizontal: true,
                barHeight: key.value === 'aging' ? '46%' : '42%',
                borderRadius: 6,
                borderRadiusApplication: 'around',
                borderRadiusWhenStacked: 'all',
            },
        },
        stroke: { width: 2, colors: ['#f5f5f7'] },
        dataLabels: {
            enabled: key.value === 'aging',
            formatter: (v: number) => (v ? compact(v) : ''),
            style: { fontSize: '11px', fontWeight: 600, colors: ['#ffffff'] },
        },
        grid: {
            show: false,
            padding: { top: -8, bottom: -6, left: 0, right: 0 },
        },
        xaxis: { categories: cats, labels: { show: false }, ...axisBase },
        yaxis: {
            labels: {
                style: { fontSize: '12px', fontWeight: 500, colors: '#1d1d1f' },
                maxWidth: 160,
            },
        },
        tooltip: {
            shared: false,
            y: { formatter: (v: number) => formatFCFA(v) },
        },
        legend: {
            position: 'top',
            horizontalAlign: 'right',
            fontSize: '11.5px',
            offsetY: -6,
        },
    });
});
const mainSeries = computed(() => {
    if (key.value === 'collection')
        return [
            {
                name: trans('Collected'),
                type: 'column',
                data: year.value.map((m) => m.collected),
            },
            {
                name: trans('Billed'),
                type: 'line',
                data: year.value.map((m) => m.billed),
            },
        ];
    if (key.value === 'aging')
        return aging.value.map((a) => ({ name: tr(a.label), data: [a.amount] }));
    return [
        {
            name: trans('Paid'),
            type: 'column',
            data: statements.value.map((s) => s.paid),
        },
        {
            name: trans('Outstanding'),
            type: 'column',
            data: statements.value.map((s) => Math.max(0, s.balance)),
        },
        {
            name: trans('Rate'),
            type: 'line',
            data: statements.value.map((s) => s.rate),
        },
    ];
});

const mainTitle = computed(
    () =>
        ({
            collection: 'Collection · last 12 months',
            aging: 'Outstanding by age',
            statement: 'Paid, outstanding and collection rate per tenant',
        })[key.value],
);
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
                >
                    {{ $t('Reports') }}
                </p>
                <h1
                    class="text-[28px] font-semibold tracking-tight text-slate-900"
                >
                    {{ $tr(heading[0]) }}
                </h1>
                <p class="text-sm text-slate-500">
                    {{
                        $t(':a · as of :b', {
                            a: String(heading[1]),
                            b: String(formatDate(TODAY)),
                        })
                    }}
                </p>
            </div>
            <button :class="btnPrimary" class="!rounded-xl" @click="exportCsv">
                {{ $t('Export CSV') }}
            </button>
        </div>

        <StatStrip :lead="strip.lead" :items="strip.items" />

        <div class="border-b border-slate-200/70 pb-6">
            <div>
                <h2 class="text-[15px] font-semibold">{{ $tr(mainTitle) }}</h2>
                <p class="mb-2 text-[12.5px] text-slate-500">
                    {{ $tr(heading[0]) }}
                </p>
                <VueApexCharts
                    :key="'m-' + key"
                    :type="chartType"
                    :height="mainHeight"
                    :options="mainOptions"
                    :series="mainSeries"
                />
            </div>
        </div>

        <section :class="card" class="w-full overflow-hidden">
            <div class="border-b border-slate-100 px-6 py-4">
                <h2 class="text-[15px] font-semibold">
                    {{ $t(':a detail', { a: String(heading[0]) }) }}
                </h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead
                        class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                    >
                        <tr>
                            <th
                                v-for="(h, i) in table.head"
                                :key="h.label"
                                class="p-3.5"
                                :class="[
                                    h.right ? 'text-right' : 'text-left',
                                    i === 0 ? 'pl-6' : '',
                                    i === table.head.length - 1 ? 'pr-6' : '',
                                ]"
                            >
                                {{ $tr(h.label) }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="(r, ri) in pageRows"
                            :key="ri"
                            class="transition hover:bg-slate-50/70"
                        >
                            <td
                                v-for="(c, ci) in r"
                                :key="ci"
                                class="p-3.5 tabular-nums"
                                :class="[
                                    table.head[ci].right ? 'text-right' : '',
                                    ci === 0
                                        ? 'pl-6 font-medium text-slate-900'
                                        : 'text-slate-700',
                                    ci === r.length - 1 ? 'pr-6' : '',
                                ]"
                            >
                                <div
                                    v-if="ci === 0 && table.tenantCol"
                                    class="flex items-center gap-2.5"
                                >
                                    <AvatarInitialsComponent
                                        :name="String(c)"
                                        size="sm"
                                        variant="soft"
                                    /><span>{{ $tr(c) }}</span>
                                </div>
                                <template v-else>{{ $tr(c) }}</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <PaginationComponent
                :current-page="page"
                :total-pages="pages"
                :total-items="table.rows.length"
                :items-per-page="PER"
                @change-page="page = $event"
            />
        </section>
    </div>
</template>
