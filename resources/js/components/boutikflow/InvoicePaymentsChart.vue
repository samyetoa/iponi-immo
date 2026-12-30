<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import type { ApexOptions } from 'apexcharts';
import { computed } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import { C, baseOptions, compact, monthLabel } from './chartTheme';
import { TODAY } from './shared';
import { formatFCFA } from './useBoutikFlowStore';

const props = defineProps<{
    invoices: { dueDate: string; amountDue: number }[];
    receipts: { paidAt: string; amountPaid: number }[];
}>();

const months = computed(() => {
    const [y, m] = TODAY.split('-').map(Number);
    return Array.from({ length: 12 }, (_, i) => {
        const d = new Date(y, m - 1 - (11 - i), 1);
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    });
});
const paid = computed(() =>
    months.value.map((ym) =>
        props.receipts
            .filter((r) => r.paidAt.slice(0, 7) === ym)
            .reduce((a, r) => a + r.amountPaid, 0),
    ),
);
const billed = computed(() =>
    months.value.map((ym) =>
        props.invoices
            .filter((i) => i.dueDate.slice(0, 7) === ym)
            .reduce((a, i) => a + i.amountDue, 0),
    ),
);
const total = computed(() => paid.value.reduce((a, b) => a + b, 0));
const series = computed(() => [
    { name: trans('Paid'), type: 'area', data: paid.value },
    { name: trans('Billed'), type: 'line', data: billed.value },
]);
const options = computed<ApexOptions>(() =>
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
</script>

<template>
    <section class="border-b border-slate-200/70 pb-6">
        <div class="mb-2 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{ $t('Payments · last 12 months') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{
                        $t(':a paid against what was billed.', {
                            a: String(formatFCFA(total)),
                        })
                    }}
                </p>
            </div>
            <div class="flex items-center gap-4 text-[12px] text-slate-600">
                <span class="inline-flex items-center gap-1.5"
                    ><i class="h-2 w-2 rounded-full bg-bf-accent" />{{
                        $t('Paid')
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
            :options="options"
            :series="series"
        />
    </section>
</template>
