<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { tr } from '@/lib/locale';
import { dateLocale } from '@/lib/dateLocale';
import type { ApexOptions } from 'apexcharts';
import { Banknote, Download, Mail, MapPin, Phone } from '@lucide/vue';
import { computed, ref } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import { C, baseOptions } from '../../chartTheme';
import MPage from '../MPage.vue';
import { push } from '../nav';
import { TODAY, formatDate } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';
import { users } from '../../usersData';
import { zones } from '../../zonesData';

// Desktop "collector detail": identity, key facts, activity / receipts / zones, 6-month chart, method split, contact.
const props = defineProps<{ id: string; period?: string }>();
const { state, pushToast } = useBoutikFlowStore();

const period = props.period ?? 'all';
const inPeriod = (date: string) =>
    period === 'all' || date.slice(0, 7) === period;
const UNASSIGNED = '__none';
const collectorOf = (name: string) =>
    zones.find((z) => z.name === name)?.managerId ?? UNASSIGNED;
const mine = (name: string) => collectorOf(name) === props.id;

const user = computed(() => users.find((u) => u.id === props.id) ?? null);
const name = computed(() => user.value?.name ?? trans('Unassigned'));
const myZones = computed(() => zones.filter((z) => z.managerId === props.id));
const receipts = computed(() =>
    state.receipts.filter((r) => inPeriod(r.paidAt) && mine(r.complexName)),
);
const billed = computed(() =>
    state.invoices
        .filter((i) => inPeriod(i.dueDate) && mine(i.complexName))
        .reduce((a, i) => a + i.amountDue, 0),
);
const collected = computed(() =>
    receipts.value.reduce((a, r) => a + r.amountPaid, 0),
);
const pct = computed(() =>
    billed.value
        ? Math.min(100, Math.round((collected.value / billed.value) * 100))
        : 0,
);
const outstanding = computed(() => Math.max(0, billed.value - collected.value));
const byMethod = (m: string) =>
    receipts.value
        .filter((r) => r.paymentMethod === m)
        .reduce((a, r) => a + r.amountPaid, 0);
const methods = computed(
    () =>
        [
            ['Cash', byMethod('Cash'), '#fbbf24'],
            ['Mobile Money', byMethod('Mobile Money'), '#0071e3'],
            ['Bank transfer', byMethod('Bank Transfer'), '#10b981'],
        ] as const,
);
const zoneTotals = computed(() =>
    myZones.value.map((z) => ({
        z,
        amount: receipts.value
            .filter((x) => x.complexName === z.name)
            .reduce((a, x) => a + x.amountPaid, 0),
        shops: state.shops.filter((s) => s.complexId === z.id).length,
    })),
);

const monthLabel = (k: string) =>
    new Date(`${k}-01T00:00:00`).toLocaleDateString(dateLocale(), {
        month: 'long',
        year: 'numeric',
    });
const longDate = (d: string) =>
    new Date(d).toLocaleDateString(dateLocale(), {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

const TABS = [
    ['activity', 'Activity'],
    ['receipts', 'Receipts'],
    ['zones', 'Zones'],
] as const;
const tab = ref<(typeof TABS)[number][0]>('activity');
const count = (k: string) =>
    k === 'zones' ? myZones.value.length : receipts.value.length;
const sorted = computed(() =>
    [...receipts.value].sort((a, b) => b.paidAt.localeCompare(a.paidAt)),
);
const groups = computed(() => {
    const g: { label: string; items: typeof sorted.value }[] = [];
    for (const x of sorted.value) {
        const label = longDate(x.paidAt);
        const last = g[g.length - 1];
        last?.label === label
            ? last.items.push(x)
            : g.push({ label, items: [x] });
    }
    return g;
});

// Last 6 months (all periods, like desktop)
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
            .filter((x) => mine(x.complexName) && x.paidAt.slice(0, 7) === k)
            .reduce((a, x) => a + x.amountPaid, 0),
    ),
);
const chartOptions = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'bar', height: 130 },
        plotOptions: {
            bar: {
                borderRadius: 5,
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
            labels: { style: { fontSize: '11px' } },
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

const exportCsv = () => {
    const head = [
        'Receipt',
        'Tenant',
        'Zone',
        'Shop',
        'Method',
        'Date',
        'Amount',
    ];
    const lines = sorted.value.map((x) => [
        x.receiptNumber,
        x.tenantContactName,
        x.complexName,
        x.shopCode,
        x.paymentMethod,
        x.paidAt,
        x.amountPaid,
    ]);
    const csv = [head, ...lines]
        .map((l) => l.map((c) => `"${tr(c)}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = `boutikflow-collector-${props.id}-${period}.csv`;
    a.click();
    pushToast('Collections exported', a.download, 'indigo');
};

const cardCls =
    'rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
</script>

<template>
    <MPage :title="name" bleed hero :large="false">
        <template #trailing>
            <button :aria-label="$t('Export CSV')" @click="exportCsv">
                <Download :size="21" />
            </button>
        </template>

        <div class="flex flex-col gap-3 px-4 pb-4">
            <!-- Hero: identity + collected -->
            <section
                class="-mx-4 bg-[linear-gradient(180deg,#0071e3_0%,#1f86ee_32%,#8cc2f6_62%,#f5f5f7_92%)] px-5 pb-5"
                style="padding-top: calc(var(--safe-top) + 64px)"
            >
                <div class="flex items-center gap-3">
                    <div class="relative shrink-0">
                        <AvatarInitialsComponent
                            :name="name"
                            size="xl"
                            variant="solid"
                        />
                        <span
                            class="absolute right-0 bottom-0 size-3.5 rounded-full border-2 border-white"
                            :class="
                                outstanding > 0
                                    ? 'bg-rose-500'
                                    : 'bg-emerald-500'
                            "
                        />
                    </div>
                    <div class="min-w-0 flex-1 text-white">
                        <h1
                            class="text-[22px] leading-7 font-bold tracking-tight break-words"
                        >
                            {{ name }}
                        </h1>
                        <p
                            class="text-[12.5px] leading-5 break-words text-white/85"
                        >
                            {{ user?.role ?? '—' }} ·
                            {{
                                period === 'all'
                                    ? $t('All time')
                                    : monthLabel(period)
                            }}
                        </p>
                    </div>
                </div>
                <p class="mt-5 text-[13px] text-white/80">
                    {{ $t('Collected') }}
                </p>
                <p
                    class="flex flex-wrap items-center gap-x-2 text-[32px] leading-10 font-bold tracking-tight text-white tabular-nums"
                >
                    {{ formatFCFA(collected)
                    }}<span
                        class="rounded-full bg-white/20 px-2.5 py-0.5 text-[13px] font-semibold"
                        >{{ pct }}%</span
                    >
                </p>
                <div
                    class="mt-4 h-2 overflow-hidden rounded-full bg-[#0071e3]/15"
                >
                    <div
                        class="h-full rounded-full bg-[#0071e3]"
                        :style="{ width: pct + '%' }"
                    />
                </div>
                <p class="mt-2 text-[12.5px] text-[#525252]">
                    {{
                        outstanding > 0
                            ? $t('Balance outstanding')
                            : $t('Fully collected')
                    }}
                </p>
            </section>

            <!-- Key facts -->
            <div
                class="-mx-4 flex snap-x snap-mandatory scroll-px-4 [scrollbar-width:none] gap-2.5 overflow-x-auto px-4 pb-1 [&::-webkit-scrollbar]:hidden"
            >
                <div
                    class="w-[calc((100%-0.625rem)/2)] min-w-0 shrink-0 snap-start rounded-2xl border border-black/10 p-3.5"
                >
                    <p class="truncate text-[12.5px] text-[#737373]">
                        {{ $t('Billed') }}
                    </p>
                    <p
                        class="mt-0.5 truncate text-[19px] leading-7 font-bold tabular-nums"
                    >
                        {{ formatFCFA(billed) }}
                    </p>
                </div>
                <div
                    class="w-[calc((100%-0.625rem)/2)] min-w-0 shrink-0 snap-start rounded-2xl border border-black/10 p-3.5"
                >
                    <p class="truncate text-[12.5px] text-[#737373]">
                        {{ $t('Collection rate') }}
                    </p>
                    <p
                        class="mt-0.5 truncate text-[19px] leading-7 font-bold tabular-nums"
                    >
                        {{ pct }}%
                    </p>
                </div>
                <div
                    class="w-[calc((100%-0.625rem)/2)] min-w-0 shrink-0 snap-start rounded-2xl border border-black/10 p-3.5"
                >
                    <p class="truncate text-[12.5px] text-[#737373]">
                        {{ $t('Outstanding') }}
                    </p>
                    <p
                        class="mt-0.5 truncate text-[19px] leading-7 font-bold tabular-nums"
                        :class="
                            outstanding > 0
                                ? 'text-[#ef4444]'
                                : 'text-[#16a34a]'
                        "
                    >
                        {{ formatFCFA(outstanding) }}
                    </p>
                </div>
            </div>

            <!-- Last 6 months -->
            <div :class="cardCls" class="p-4">
                <div class="flex items-baseline justify-between gap-2">
                    <div>
                        <h2 class="text-[15px] font-bold">
                            {{ $t('Collected') }}
                        </h2>
                        <p class="text-[12px] text-[#737373]">
                            {{ $t('Last 6 months') }}
                        </p>
                    </div>
                    <span
                        class="text-[13px] font-semibold text-[#0071e3] tabular-nums"
                        >{{
                            formatFCFA(monthSeries.reduce((a, v) => a + v, 0))
                        }}</span
                    >
                </div>
                <VueApexCharts
                    type="bar"
                    height="130"
                    :options="chartOptions"
                    :series="[{ name: $t('Collected'), data: monthSeries }]"
                />
            </div>

            <!-- Tabs: activity · receipts · zones -->
            <div :class="cardCls" class="overflow-hidden">
                <div role="tablist" class="flex border-b border-[#f0f0f2] px-2">
                    <button
                        v-for="t in TABS"
                        :key="t[0]"
                        role="tab"
                        class="relative flex h-12 flex-1 items-center justify-center gap-1.5 text-[13.5px] font-semibold"
                        :class="
                            tab === t[0] ? 'text-[#0071e3]' : 'text-[#737373]'
                        "
                        @click="tab = t[0]"
                    >
                        {{ $t(t[1])
                        }}<span
                            class="rounded-full bg-[#f0f0f2] px-1.5 text-[11px] text-[#44474e] tabular-nums"
                            >{{ count(t[0]) }}</span
                        >
                        <i
                            v-if="tab === t[0]"
                            class="absolute inset-x-3 bottom-0 h-0.5 rounded-full bg-[#0071e3]"
                        />
                    </button>
                </div>

                <div v-if="tab === 'activity'" class="px-4 pb-4">
                    <section v-for="g in groups" :key="g.label" class="pt-4">
                        <h3
                            class="mb-2 text-[11.5px] font-semibold tracking-wide text-[#737373] uppercase"
                        >
                            {{ $tr(g.label) }}
                        </h3>
                        <button
                            v-for="x in g.items"
                            :key="x.id"
                            class="m-ripple flex w-full gap-3 rounded-xl py-2 text-left active:bg-black/[.03]"
                            @click="push('MReceiptDetail', { id: x.id })"
                        >
                            <span
                                class="grid size-9 shrink-0 place-items-center rounded-full bg-emerald-500/10 text-emerald-600"
                                ><Banknote :size="18"
                            /></span>
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block text-[13.5px] leading-5 font-medium break-words"
                                    >{{
                                        $t('Collected :a from :b', {
                                            a: String(formatFCFA(x.amountPaid)),
                                            b: String(x.tenantContactName),
                                        })
                                    }}</span
                                >
                                <span
                                    class="block text-[11.5px] leading-4 break-words text-[#737373]"
                                    >{{ x.receiptNumber }} ·
                                    {{ x.complexName }} · {{ x.shopCode }} ·
                                    {{ $tr(x.paymentMethod) }}</span
                                >
                            </span>
                        </button>
                    </section>
                    <p
                        v-if="!groups.length"
                        class="py-10 text-center text-[13px] text-[#a3a3a3]"
                    >
                        {{ $t('No money collected in this period.') }}
                    </p>
                </div>

                <div
                    v-else-if="tab === 'receipts'"
                    class="divide-y divide-[#f0f0f2]"
                >
                    <button
                        v-for="x in sorted"
                        :key="x.id"
                        class="m-ripple block w-full px-4 py-3 text-left active:bg-black/[.03]"
                        @click="push('MReceiptDetail', { id: x.id })"
                    >
                        <span class="flex items-baseline justify-between gap-3">
                            <span
                                class="min-w-0 text-[14px] font-semibold break-words"
                                >{{ x.tenantContactName }}</span
                            >
                            <span
                                class="shrink-0 text-[14px] font-bold tabular-nums"
                                >{{ formatFCFA(x.amountPaid) }}</span
                            >
                        </span>
                        <span
                            class="mt-0.5 block text-[12px] leading-4 break-words text-[#737373]"
                            >{{ x.complexName }} · {{ x.shopCode }} ·
                            {{ $tr(x.paymentMethod) }} ·
                            {{ formatDate(x.paidAt) }}</span
                        >
                        <span
                            class="block text-[11.5px] font-medium text-[#0071e3]"
                            >{{ x.receiptNumber }}</span
                        >
                    </button>
                    <p
                        v-if="!sorted.length"
                        class="py-10 text-center text-[13px] text-[#a3a3a3]"
                    >
                        {{ $t('No money collected in this period.') }}
                    </p>
                </div>

                <div v-else class="divide-y divide-[#f0f0f2]">
                    <div
                        v-for="t in zoneTotals"
                        :key="t.z.id"
                        class="px-4 py-3"
                    >
                        <div class="flex items-baseline justify-between gap-3">
                            <p
                                class="min-w-0 text-[14px] font-semibold break-words"
                            >
                                {{ t.z.name }}
                            </p>
                            <p
                                class="shrink-0 text-[14px] font-bold tabular-nums"
                            >
                                {{ formatFCFA(t.amount) }}
                            </p>
                        </div>
                        <p
                            class="text-[12px] leading-4 break-words text-[#737373]"
                        >
                            {{ t.z.address }} · {{ t.z.town }} ·
                            {{ $t(':a shops', { a: String(t.shops) }) }}
                        </p>
                    </div>
                    <p
                        v-if="!zoneTotals.length"
                        class="py-10 text-center text-[13px] text-[#a3a3a3]"
                    >
                        {{ $t('No zones assigned.') }}
                    </p>
                </div>
            </div>

            <!-- By payment method -->
            <div :class="cardCls" class="p-4">
                <h2 class="mb-3 text-[15px] font-bold">
                    {{ $t('By payment method') }}
                </h2>
                <ul class="space-y-3">
                    <li v-for="m in methods" :key="m[0]">
                        <div
                            class="flex items-baseline justify-between gap-3 text-[13px]"
                        >
                            <span class="flex items-center gap-1.5"
                                ><i
                                    class="size-2 rounded-full"
                                    :style="{ background: m[2] }"
                                />{{ $t(m[0]) }}</span
                            ><span class="font-semibold tabular-nums">{{
                                formatFCFA(m[1])
                            }}</span>
                        </div>
                        <div
                            class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-[#e8e8ec]"
                        >
                            <i
                                class="block h-full rounded-full"
                                :style="{
                                    width:
                                        (collected
                                            ? (m[1] / collected) * 100
                                            : 0) + '%',
                                    background: m[2],
                                }"
                            />
                        </div>
                    </li>
                </ul>
            </div>

            <!-- Contact -->
            <div v-if="user" :class="cardCls" class="p-4">
                <h2 class="mb-3 text-[15px] font-bold">{{ $t('Contact') }}</h2>
                <a
                    :href="`tel:${user.phone}`"
                    class="flex items-center gap-3 py-1.5 text-[14px]"
                    ><Phone :size="17" class="shrink-0 text-[#737373]" />{{
                        user.phone
                    }}</a
                >
                <a
                    :href="`mailto:${user.email}`"
                    class="flex items-center gap-3 py-1.5 text-[14px] break-all text-[#0071e3]"
                    ><Mail :size="17" class="shrink-0 text-[#737373]" />{{
                        user.email
                    }}</a
                >
                <p
                    v-for="z in myZones"
                    :key="z.id"
                    class="flex items-center gap-3 py-1.5 text-[14px]"
                >
                    <MapPin :size="17" class="shrink-0 text-[#737373]" />{{
                        z.name
                    }}
                </p>
            </div>
        </div>
    </MPage>
</template>
