<script setup lang="ts">
import {
    ArrowRight,
    Banknote,
    FileText,
    Handshake,
    Mail,
    Monitor,
    Phone,
    Send,
    ShieldAlert,
    Smartphone,
    Store,
    LogIn,
} from '@lucide/vue';
import type { ApexOptions } from 'apexcharts';
import { computed, ref } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import { baseOptions, monthLabel } from '../../chartTheme';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import InvoiceRow from '../InvoiceRow.vue';
import MPage from '../MPage.vue';
import MReportHero from '../MReportHero.vue';
import ReceiptRow from '../ReceiptRow.vue';
import { openSheet, push } from '../nav';
import {
    TODAY,
    formatDate,
    leaseProgress,
    shopStatusStyle,
} from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

// Desktop tenant page: identity, key facts, Activity / Shops / Debts / Payments / Login log, plus the side rail.
const props = defineProps<{ id: string }>();
const { state, getTenantById, pushToast } = useBoutikFlowStore();
const t = computed(() => getTenantById(props.id)!);
const shops = computed(() =>
    state.shops.filter((s) => s.tenantId === props.id),
);
const invoices = computed(() =>
    state.invoices.filter((i) => i.tenantId === props.id),
);
const receipts = computed(() =>
    state.receipts.filter((r) => r.tenantId === props.id),
);
const leases = computed(() =>
    state.leases.filter((l) => l.tenantId === props.id),
);
const billed = computed(() =>
    invoices.value.reduce((a, i) => a + i.amountDue, 0),
);
const paid = computed(() =>
    invoices.value.reduce((a, i) => a + i.amountPaid, 0),
);
const balance = computed(() => billed.value - paid.value);
const pct = computed(() =>
    billed.value ? Math.round((paid.value / billed.value) * 100) : 0,
);
const unpaid = computed(() =>
    invoices.value
        .filter((i) => i.amountDue > i.amountPaid)
        .sort((a, b) => a.dueDate.localeCompare(b.dueDate)),
);

const timeline = computed(() => {
    const ev: { at: string; text: string; color: string; icon: unknown }[] = [];
    receipts.value.forEach((r) =>
        ev.push({
            at: r.paidAt,
            text: `Paid ${formatFCFA(r.amountPaid)} · ${r.receiptNumber}`,
            color: '#34C759',
            icon: Banknote,
        }),
    );
    leases.value.forEach((l) =>
        ev.push({
            at: l.startDate,
            text: `Lease started on ${l.shopCode}`,
            color: '#5856D6',
            icon: Handshake,
        }),
    );
    invoices.value.forEach((i) =>
        ev.push({
            at: i.dueDate,
            text: `${i.invoiceNumber} ${i.status === 'Overdue' ? 'overdue' : 'issued'} · ${formatFCFA(i.amountDue)}`,
            color: i.status === 'Overdue' ? '#FF3B30' : '#FF9500',
            icon: FileText,
        }),
    );
    return ev.sort((a, b) => (a.at < b.at ? 1 : -1)).slice(0, 12);
});
const groups = computed(() => {
    const g: { label: string; items: typeof timeline.value }[] = [];
    for (const e of timeline.value) {
        const last = g[g.length - 1];
        last?.label === e.at
            ? last.items.push(e)
            : g.push({ label: e.at, items: [e] });
    }
    return g;
});

const loginLog = computed(() => {
    let h = 0;
    for (const ch of String(props.id)) h = (h * 31 + ch.charCodeAt(0)) >>> 0;
    const devices: [string, string][] = [
        ['Chrome · Windows', 'desktop'],
        ['Safari · iPhone', 'mobile'],
        ['Chrome · Android', 'mobile'],
        ['Edge · Windows', 'desktop'],
    ];
    const cities = ['Douala', 'Yaoundé', 'Douala', 'Bafoussam'];
    return Array.from({ length: 12 }, (_, i) => {
        const n = (h >>> (i % 8)) + i * 7;
        const d = new Date(TODAY + 'T00:00:00');
        d.setDate(d.getDate() - Math.floor(i * 1.7 + (n % 2)));
        const dev = devices[n % devices.length];
        return {
            at: d.toISOString().slice(0, 10),
            time: `${String(7 + (n % 12)).padStart(2, '0')}:${String((n * 13) % 60).padStart(2, '0')}`,
            device: dev[0],
            kind: dev[1],
            city: cities[n % cities.length],
            ok: i % 6 !== 4,
        };
    });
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
        receipts.value
            .filter((r) => r.paidAt.slice(0, 7) === k)
            .reduce((a, r) => a + r.amountPaid, 0),
    ),
);
const sixTotal = computed(() => monthSeries.value.reduce((a, b) => a + b, 0));
const chartOptions = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'area', height: 150, sparkline: { enabled: false } },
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
        markers: {
            size: 0,
            hover: { size: 6 },
            colors: ['#fff'],
            strokeColors: '#0071e3',
            strokeWidth: 3,
        },
        dataLabels: { enabled: false },
        legend: { show: false },
        xaxis: {
            categories: monthKeys.value.map((k) => monthLabel(k)),
            labels: { style: { fontSize: '10.5px', colors: '#a3a3a3' } },
            axisBorder: { show: false },
            axisTicks: { show: false },
            tooltip: { enabled: false },
            crosshairs: { show: false },
        },
        yaxis: { show: false, min: 0 },
        grid: {
            show: false,
            padding: { top: 8, right: 14, bottom: 0, left: 14 },
        },
        tooltip: { y: { formatter: (v: number) => formatFCFA(v) } },
    }),
);

const TABS = computed(() => [
    { key: 'activity', label: 'Activity', n: timeline.value.length },
    { key: 'shops', label: 'Shops', n: shops.value.length },
    { key: 'debts', label: 'Debts', n: unpaid.value.length },
    { key: 'payments', label: 'Payments', n: receipts.value.length },
    { key: 'logins', label: 'Login log', n: loginLog.value.length },
    { key: 'rent', label: 'Rent roll', n: leases.value.length },
]);
const tab = ref<
    'activity' | 'shops' | 'debts' | 'payments' | 'logins' | 'rent'
>('activity');
const card =
    'rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
const H = 'text-[11.5px] font-semibold tracking-wide text-[#737373] uppercase';
</script>

<template>
    <MPage :title="t.contactName" :large="false">
        <div class="space-y-4 px-4 pt-2 pb-8">
            <!-- Identity -->
            <section class="flex items-center gap-3.5 px-1">
                <div class="relative shrink-0">
                    <AvatarInitialsComponent
                        :name="t.contactName"
                        size="xl"
                        variant="solid"
                    />
                    <span
                        class="absolute right-0 bottom-0 size-3.5 rounded-full border-2 border-white"
                        :class="balance > 0 ? 'bg-rose-500' : 'bg-emerald-500'"
                    />
                </div>
                <div class="min-w-0 flex-1">
                    <h1
                        class="text-[21px] leading-tight font-bold tracking-tight break-words"
                    >
                        {{ t.contactName }}
                    </h1>
                    <p class="text-[13px] text-[#737373]">
                        <template v-if="t.businessName">{{ t.businessName }} · </template>{{ $t(t.category) }}
                    </p>
                    <span
                        class="mt-1.5 inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-semibold"
                        :class="
                            balance > 0
                                ? 'bg-rose-50 text-rose-700'
                                : 'bg-emerald-50 text-emerald-700'
                        "
                        ><i
                            class="size-1.5 rounded-full"
                            :class="
                                balance > 0 ? 'bg-rose-500' : 'bg-emerald-500'
                            "
                        />{{
                            balance > 0 ? $t('In arrears') : $t('Settled')
                        }}</span
                    >
                </div>
            </section>

            <MReportHero
                :label="$t('Outstanding')"
                :pill="$t('Since :a', { a: String(formatDate(t.joinedDate)) })"
                :value="formatFCFA(Math.max(0, balance))"
                :context="
                    $t(':a% of billed amount collected', { a: String(pct) })
                "
                :ring="pct"
                :facts="[
                    { label: $t('Total billed'), value: formatFCFA(billed) },
                    {
                        label: $t('Total paid'),
                        value: formatFCFA(paid),
                        tone: '#0071e3',
                    },
                    { label: $t('Shops'), value: shops.length },
                ]"
            />

            <!-- Quick actions -->
            <div class="grid grid-cols-4 gap-2">
                <a
                    :href="`tel:${t.phone}`"
                    class="m-ripple flex flex-col items-center gap-1 rounded-xl bg-[#0071e3]/10 py-2.5 text-[#0071e3]"
                    ><Phone :size="19" /><span
                        class="text-[11.5px] font-semibold"
                        >{{ $t('Call') }}</span
                    ></a
                >
                <a
                    :href="`mailto:${t.email}`"
                    class="m-ripple flex flex-col items-center gap-1 rounded-xl bg-[#0071e3]/10 py-2.5 text-[#0071e3]"
                    ><Mail :size="19" /><span
                        class="text-[11.5px] font-semibold"
                        >{{ $t('Email') }}</span
                    ></a
                >
                <button
                    class="m-ripple flex flex-col items-center gap-1 rounded-xl bg-[#0071e3]/10 py-2.5 text-[#0071e3]"
                    @click="
                        pushToast('Statement sent', `to ${t.email}`, 'indigo')
                    "
                >
                    <Send :size="19" /><span
                        class="text-[11.5px] font-semibold"
                        >{{ $t('Statement') }}</span
                    >
                </button>
                <button
                    class="m-ripple flex flex-col items-center gap-1 rounded-xl bg-[#0071e3] py-2.5 text-white"
                    @click="openSheet('RentSheet')"
                >
                    <Store :size="19" /><span
                        class="text-[11.5px] font-semibold"
                        >{{ $t('Rent') }}</span
                    >
                </button>
            </div>

            <!-- Contact -->
            <section
                :class="card"
                class="divide-y divide-black/[.07] text-[13.5px]"
            >
                <a
                    :href="`tel:${t.phone}`"
                    class="flex items-center gap-3 px-4 py-3"
                    ><Phone :size="16" class="text-[#a3a3a3]" />{{ t.phone }}</a
                >
                <a
                    :href="`mailto:${t.email}`"
                    class="flex items-center gap-3 px-4 py-3 text-[#0071e3]"
                    ><Mail :size="16" class="text-[#a3a3a3]" /><span
                        class="truncate"
                        >{{ t.email }}</span
                    ></a
                >
            </section>

            <!-- Payments chart -->
            <section class="px-1">
                <div class="flex items-baseline justify-between">
                    <div>
                        <h2 :class="H">{{ $t('Payments') }}</h2>
                        <p class="text-[11.5px] text-[#a3a3a3]">
                            {{ $t('Last 6 months') }}
                        </p>
                    </div>
                    <span
                        class="text-[13px] font-bold text-[#0071e3] tabular-nums"
                        >{{ formatFCFA(sixTotal) }}</span
                    >
                </div>
                <VueApexCharts
                    type="area"
                    height="150"
                    :options="chartOptions"
                    :series="[{ name: 'Paid', data: monthSeries }]"
                />
            </section>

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
                    @click="tab = x.key as typeof tab"
                >
                    {{ $t(x.label)
                    }}<span
                        class="rounded-full bg-black/[.06] px-1.5 text-[11px] tabular-nums"
                        >{{ x.n }}</span
                    >
                    <span
                        v-if="tab === x.key"
                        class="absolute inset-x-2 bottom-0 h-[2.5px] rounded-full bg-[#0071e3]"
                    />
                </button>
            </div>

            <!-- Activity -->
            <section v-if="tab === 'activity'" :class="card" class="px-4 pb-4">
                <div v-for="g in groups" :key="g.label" class="pt-4">
                    <h3 :class="H" class="mb-2.5">{{ formatDate(g.label) }}</h3>
                    <ol>
                        <li
                            v-for="(e, i) in g.items"
                            :key="e.text"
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
                            <p
                                class="min-w-0 flex-1 pt-1.5 text-[13.5px] leading-5 font-medium break-words"
                            >
                                {{ $t(e.text) }}
                            </p>
                        </li>
                    </ol>
                </div>
                <p
                    v-if="!timeline.length"
                    class="py-12 text-center text-[13px] text-[#a3a3a3]"
                >
                    {{ $t('Nothing recorded yet.') }}
                </p>
            </section>

            <!-- Shops -->
            <section v-if="tab === 'shops'" class="space-y-3">
                <button
                    v-for="s in shops"
                    :key="s.id"
                    :class="card"
                    class="block w-full px-4 py-3.5 text-left"
                    @click="push('MShopDetail', { id: s.id })"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-[16px] font-bold tabular-nums">
                                {{ s.code }}
                            </p>
                            <p class="truncate text-[12px] text-[#737373]">
                                {{ s.complexName }} · {{ s.floor }}
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <span
                                class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                :class="shopStatusStyle[s.status].badge"
                                >{{ $t(shopStatusStyle[s.status].label) }}</span
                            ><ArrowRight :size="15" class="text-[#c4c6cc]" />
                        </div>
                    </div>
                    <p class="mt-1 text-[13px] font-semibold tabular-nums">
                        {{ formatFCFA(s.monthlyRent) }}
                        <span class="font-normal text-[#a3a3a3]"
                            >/ {{ $t('mo') }}</span
                        >
                    </p>
                    <template
                        v-for="l in leases.filter((x) => x.shopCode === s.code)"
                        :key="l.id"
                        ><div class="mt-2 h-1.5 rounded-full bg-black/[.07]">
                            <div
                                class="h-full rounded-full bg-[#0071e3]"
                                :style="{ width: leaseProgress(l) + '%' }"
                            />
                        </div>
                        <p class="mt-1 text-[11px] text-[#a3a3a3]">
                            {{
                                $t('ends :a', {
                                    a: String(formatDate(l.endDate)),
                                })
                            }}
                        </p></template
                    >
                </button>
                <p
                    v-if="!shops.length"
                    :class="card"
                    class="px-4 py-12 text-center text-[13px] text-[#a3a3a3]"
                >
                    {{ $t('This tenant has no shops yet.') }}
                </p>
            </section>

            <!-- Debts -->
            <section
                v-if="tab === 'debts'"
                :class="card"
                class="overflow-hidden"
            >
                <InvoiceRow v-for="i in unpaid" :key="i.id" :inv="i" />
                <p
                    v-if="!unpaid.length"
                    class="px-4 py-12 text-center text-[13px] text-[#a3a3a3]"
                >
                    {{ $t('No debts — this tenant has paid everything.') }}
                </p>
            </section>

            <!-- Payments -->
            <section
                v-if="tab === 'payments'"
                :class="card"
                class="overflow-hidden"
            >
                <ReceiptRow v-for="r in receipts" :key="r.id" :r="r" />
                <p
                    v-if="!receipts.length"
                    class="px-4 py-12 text-center text-[13px] text-[#a3a3a3]"
                >
                    {{ $t('No payments yet.') }}
                </p>
            </section>

            <!-- Rent roll -->
            <section v-if="tab === 'rent'" :class="card" class="p-4">
                <h2 :class="H">{{ $t('Rent roll') }}</h2>
                <dl class="mt-3 space-y-2 text-[13px]">
                    <div class="flex justify-between">
                        <dt class="text-[#737373]">{{ $t('Monthly rent') }}</dt>
                        <dd class="font-medium tabular-nums">
                            {{
                                formatFCFA(
                                    shops.reduce(
                                        (a, s) => a + s.monthlyRent,
                                        0,
                                    ),
                                )
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-[#737373]">
                            {{ $t('Active leases') }}
                        </dt>
                        <dd class="font-medium tabular-nums">
                            {{ leases.length }}
                        </dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-[#737373]">{{ $t('Receipts') }}</dt>
                        <dd class="font-medium tabular-nums">
                            {{ receipts.length }}
                        </dd>
                    </div>
                </dl>
            </section>
            <!-- Login log -->
            <section
                v-if="tab === 'logins'"
                :class="card"
                class="divide-y divide-black/[.07] overflow-hidden"
            >
                <div
                    v-for="(l, i) in loginLog"
                    :key="i"
                    class="flex items-center gap-3 px-4 py-3"
                >
                    <span
                        class="grid size-9 shrink-0 place-items-center rounded-full bg-black/[.05] text-[#737373]"
                        ><component
                            :is="l.kind === 'mobile' ? Smartphone : Monitor"
                            :size="17"
                    /></span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-[13.5px] font-semibold">
                            {{ l.device }}
                        </p>
                        <p class="text-[11.5px] text-[#a3a3a3] tabular-nums">
                            {{ formatDate(l.at) }} · {{ l.time }} · {{ l.city }}
                        </p>
                    </div>
                    <span
                        class="inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold"
                        :class="
                            l.ok
                                ? 'bg-emerald-50 text-emerald-700'
                                : 'bg-red-50 text-red-600'
                        "
                        ><component
                            :is="l.ok ? LogIn : ShieldAlert"
                            :size="11"
                        />{{ l.ok ? $t('Signed in') : $t('Failed') }}</span
                    >
                </div>
            </section>
        </div>
    </MPage>
</template>
