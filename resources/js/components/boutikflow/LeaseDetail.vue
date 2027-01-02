<script setup lang="ts">
import { tr } from '@/lib/locale';
import { trans, transChoice } from 'laravel-vue-i18n';
import { dateLocale } from '@/lib/dateLocale';
import {
    Banknote,
    ChevronRight,
    CircleCheck,
    CircleDashed,
    Clock,
    FileText,
    Flag,
    Handshake,
    Hourglass,
    KeyRound,
    Mail,
    Phone,
    Store,
    TriangleAlert,
} from '@lucide/vue';
import type { ApexOptions } from 'apexcharts';
import { computed, ref } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import InvoiceList from './InvoiceList.vue';
import EndLeaseModal from './EndLeaseModal.vue';
import PaymentsList from './PaymentsList.vue';
import { C, baseOptions } from './chartTheme';
import {
    TODAY,
    btnGhost,
    card,
    daysBetween,
    formatDate, formatStart,
    leaseProgress,
} from './shared';
import { reminderLog, type Level } from './reminders';
import {
    billingSettings,
    formatFCFA,
    useBoutikFlowStore,
} from './useBoutikFlowStore';

const props = defineProps<{ leaseId: string }>();
const emit = defineEmits<{ back: [] }>();

const {
    state,
    getTenantById,
    openReceiptModal,
    tenantDetailId,
    shopDetailId,
    leaseDetailId,
    managerTab,
} = useBoutikFlowStore();
const endShopId = ref<string | null>(null);
const openShopPage = (id: string) => {
    shopDetailId.value = id;
    leaseDetailId.value = null;
    managerTab.value = 'shops';
};

// The page describes the subscriber: every shop they rent, with money and history combined.
const lease = computed(
    () => state.leases.find((l) => l.id === props.leaseId) ?? null,
);
const tenant = computed(() =>
    lease.value ? getTenantById(lease.value.tenantId) : null,
);
const leases = computed(() =>
    state.leases.filter((l) => l.tenantId === lease.value?.tenantId),
);
const leaseIds = computed(() => new Set(leases.value.map((l) => l.id)));
const invoices = computed(() =>
    state.invoices
        .filter((i) => leaseIds.value.has(i.leaseId))
        .sort((a, b) => b.dueDate.localeCompare(a.dueDate)),
);
const receipts = computed(() => {
    const ids = new Set(invoices.value.map((i) => i.id));
    return state.receipts
        .filter((r) => ids.has(r.invoiceId))
        .sort((a, b) => b.paidAt.localeCompare(a.paidAt));
});

// ── Invoice status: fully paid, partly paid, overdue or not yet due ──
type St = 'Paid' | 'Partial' | 'Overdue' | 'Due Soon';
const stOf = (i: (typeof invoices.value)[number]): St =>
    i.amountPaid >= i.amountDue
        ? 'Paid'
        : i.amountPaid > 0
          ? 'Partial'
          : i.status === 'Overdue'
            ? 'Overdue'
            : 'Due Soon';
const stIcon: Record<St, unknown> = {
    Paid: CircleCheck,
    Partial: CircleDashed,
    Overdue: TriangleAlert,
    'Due Soon': Clock,
};
const stText = (i: (typeof invoices.value)[number]) => {
    const st = stOf(i);
    if (st === 'Paid') return 'Fully paid';
    if (st === 'Partial')
        return i.status === 'Overdue'
            ? trans('Partly paid · overdue :ad', { a: String(i.daysLate) })
            : 'Partly paid';
    if (st === 'Overdue') return trans('Overdue :ad', { a: String(i.daysLate) });
    return 'Not yet due';
};
const stTone = (i: (typeof invoices.value)[number]) =>
    stOf(i) === 'Paid'
        ? 'text-emerald-600'
        : stOf(i) === 'Overdue' ||
            (stOf(i) === 'Partial' && i.status === 'Overdue')
          ? 'text-rose-600'
          : stOf(i) === 'Partial'
            ? 'text-amber-500'
            : 'text-sky-600';
const paymentsOf = (id: string) =>
    receipts.value
        .filter((r) => r.invoiceId === id)
        .sort((a, b) => a.paidAt.localeCompare(b.paidAt));
const barTone = (i: (typeof invoices.value)[number]) =>
    i.amountPaid >= i.amountDue
        ? 'bg-emerald-500'
        : i.status === 'Overdue'
          ? 'bg-[#FF3B30]'
          : 'bg-[#FF9500]';
const barFill = (i: (typeof invoices.value)[number]) =>
    i.amountPaid > 0
        ? Math.max(
              4,
              Math.min(100, Math.round((i.amountPaid / i.amountDue) * 100)),
          )
        : 0;

// ── Rental terms (combined over the subscriber's shops) ──
const CYCLE_N = { Monthly: 1, Quarterly: 3, Yearly: 12 } as const;
const shopOf = (id: string) => state.shops.find((s) => s.id === id) ?? null;
const totalRent = computed(() =>
    leases.value.reduce((a, l) => a + l.monthlyRent, 0),
);
const totalDeposit = computed(() =>
    leases.value.reduce((a, l) => a + l.securityDeposit, 0),
);
const firstStart = computed(
    () => leases.value.map((l) => l.startDate).sort()[0] ?? TODAY,
);
const nearestEnd = computed(
    () => leases.value.map((l) => l.endDate).sort()[0] ?? TODAY,
);
const nextInvoice = computed(() => {
    const y = Number(TODAY.slice(0, 4)),
        m = Number(TODAY.slice(5, 7)) - 1;
    return (
        leases.value
            .map((l) => {
                const n = CYCLE_N[l.billingCycle];
                const start =
                    l.billingCycle === 'Yearly' ? 0 : Math.floor(m / n) * n;
                return new Date(Date.UTC(y, start + n, 1))
                    .toISOString()
                    .slice(0, 10);
            })
            .sort()[0] ?? TODAY
    );
});
const renewalTone = (d: string) => {
    const n = daysBetween(TODAY, d);
    return n < 0
        ? 'bg-rose-50 text-rose-700'
        : n <= 60
          ? 'bg-amber-50 text-amber-800'
          : 'bg-slate-100 text-slate-600';
};
const renewalText = (d: string) => {
    const n = daysBetween(TODAY, d);
    return n < 0
        ? trans('Ended :ad ago', { a: String(-n) })
        : n === 0
          ? 'Today'
          : n <= 60
            ? trans('Renew in :ad', { a: String(n) })
            : trans('in :a', { a: String(human(n)) });
};
const shopDebt = (id: string) =>
    invoices.value
        .filter((i) => i.leaseId === id)
        .reduce((a, i) => a + Math.max(0, i.amountDue - i.amountPaid), 0);

// ── Time as a subscriber ──
const spent = computed(() => Math.max(0, daysBetween(firstStart.value, TODAY)));
const left = computed(() => daysBetween(TODAY, nearestEnd.value));
const human = (days: number) => {
    const m = Math.floor(days / 30),
        d = days % 30;
    if (!m) return transChoice(':a day|:a days', d, { a: String(d) });
    const months = transChoice(':a month|:a months', m, { a: String(m) });
    return d ? trans(':a :b d', { a: months, b: String(d) }) : months;
};

// ── Money ──
const billed = computed(() =>
    invoices.value.reduce((a, i) => a + i.amountDue, 0),
);
const paid = computed(() =>
    invoices.value.reduce((a, i) => a + i.amountPaid, 0),
);
const balance = computed(() => Math.max(0, billed.value - paid.value));
const pct = computed(() =>
    billed.value ? Math.round((paid.value / billed.value) * 100) : 0,
);
const unpaid = computed(() =>
    invoices.value.filter((i) => i.amountPaid < i.amountDue),
);
const debts = computed(() =>
    unpaid.value.map((i) => ({
        i,
        late: Math.max(0, daysBetween(i.dueDate, TODAY)),
        owed: i.amountDue - i.amountPaid,
    })),
);

// ── Prolongations without paying: the tenant stayed in the shop while rent was unpaid or paid after its due date ──
const prolongations = computed(() => {
    const rows: {
        id: string;
        inv: (typeof invoices.value)[number];
        days: number;
        kind: 'Running' | 'Settled late';
        amount: number;
    }[] = [];
    for (const i of invoices.value) {
        const rcp = receipts.value.filter((r) => r.invoiceId === i.id);
        if (i.amountPaid < i.amountDue) {
            const days = daysBetween(i.dueDate, TODAY);
            if (days > 0)
                rows.push({
                    id: i.id,
                    inv: i,
                    days,
                    kind: 'Running',
                    amount: i.amountDue - i.amountPaid,
                });
        } else if (rcp.length) {
            const lastPaid = rcp
                .map((r) => r.paidAt)
                .sort()
                .at(-1)!;
            const days = daysBetween(i.dueDate, lastPaid);
            if (days > 0)
                rows.push({
                    id: i.id,
                    inv: i,
                    days,
                    kind: 'Settled late',
                    amount: i.amountDue,
                });
        }
    }
    return rows.sort((a, b) => b.days - a.days);
});
const graceDays = computed(() =>
    prolongations.value.reduce((a, p) => a + p.days, 0),
);
const onTime = computed(() => {
    const done = invoices.value.filter(
        (i) => i.amountPaid >= i.amountDue,
    ).length;
    return invoices.value.length
        ? Math.round(
              ((invoices.value.length - prolongations.value.length) /
                  invoices.value.length) *
                  100,
          )
        : done;
});

// ── Reminders sent for this subscription's invoices ──
const reminderRows = computed(() => {
    const ids = new Set(invoices.value.map((i) => i.id));
    return reminderLog.filter((r) => ids.has(r.invoiceId));
});
const levelBadge: Record<Level, string> = {
    Friendly: 'bg-sky-50 text-sky-700',
    Firm: 'bg-amber-50 text-amber-700',
    'Final notice': 'bg-rose-50 text-rose-700',
};

// ── History log ──
type Ev = {
    at: string;
    text: string;
    sub: string;
    color: string;
    icon: unknown;
};
const history = computed(() => {
    const ev: Ev[] = [];
    leases.value.forEach((l) => {
        if (!l.startUnknown) {
        ev.push({
            at: l.startDate,
            text: trans('Lease started · Shop :a', { a: String(l.shopCode) }),
            sub: trans(':a billing · :b / mo', { a: tr(l.billingCycle), b: formatFCFA(l.monthlyRent) }),
            color: '#0071E3',
            icon: Handshake,
        });
        ev.push({
            at: l.startDate,
            text: trans('Security deposit received · Shop :a', { a: String(l.shopCode) }),
            sub: formatFCFA(l.securityDeposit),
            color: '#34C759',
            icon: KeyRound,
        });
        }
        const n = daysBetween(TODAY, l.endDate);
        ev.push({
            at: l.endDate,
            text: trans(n < 0 ? 'Lease ended · Shop :a' : 'Lease ends · Shop :a', { a: l.shopCode }),
            sub: n < 0 ? trans(':a days ago', { a: String(-n) }) : trans('in :a days', { a: String(n) }),
            color: '#FF9500',
            icon: Flag,
        });
    });
    invoices.value.forEach((i) => {
        ev.push({
            at: i.dueDate,
            text: trans('Invoice :a due', { a: String(i.invoiceNumber) }),
            sub: trans('Shop :a · :b · :c', { a: String(i.shopCode), b: tr(i.periodLabel), c: formatFCFA(i.amountDue) }),
            color: '#8e8e93',
            icon: FileText,
        });
        if (i.amountPaid < i.amountDue && daysBetween(i.dueDate, TODAY) > 0)
            ev.push({
                at: TODAY,
                text: trans(':a overdue :b days', { a: String(i.invoiceNumber), b: String(daysBetween(i.dueDate, TODAY)) }),
                sub: trans(':a still owed', { a: formatFCFA(i.amountDue - i.amountPaid) }),
                color: '#FF3B30',
                icon: TriangleAlert,
            });
    });
    receipts.value.forEach((r) =>
        ev.push({
            at: r.paidAt,
            text: trans('Paid :a', { a: formatFCFA(r.amountPaid) }),
            sub: trans('Shop :a · :b · :c', { a: String(r.shopCode), b: String(r.receiptNumber), c: tr(r.paymentMethod) }),
            color: '#34C759',
            icon: Banknote,
        }),
    );
    return ev.sort((a, b) => b.at.localeCompare(a.at));
});
const historyGroups = computed(() => {
    const g: { date: string; items: Ev[] }[] = [];
    history.value.forEach((e) => {
        const last = g.at(-1);
        last && last.date === e.at
            ? last.items.push(e)
            : g.push({ date: e.at, items: [e] });
    });
    return g;
});

// ── Chart: billed vs paid, month by month ──
const monthKeys = computed(() => {
    const [y, m] = TODAY.split('-').map(Number);
    return Array.from({ length: 12 }, (_, i) => {
        const d = new Date(y, m - 1 - (11 - i), 1);
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    });
});
const paidSeries = computed(() =>
    monthKeys.value.map((k) =>
        receipts.value
            .filter((r) => r.paidAt.slice(0, 7) === k)
            .reduce((a, r) => a + r.amountPaid, 0),
    ),
);
const billedSeries = computed(() =>
    monthKeys.value.map((k) =>
        invoices.value
            .filter((i) => i.dueDate.slice(0, 7) === k)
            .reduce((a, i) => a + i.amountDue, 0),
    ),
);
const mlabel = (k: string) =>
    new Date(`${k}-01T00:00:00`).toLocaleDateString(dateLocale(), {
        month: 'short',
    });
const series = computed(() => [
    { name: trans('Paid'), type: 'column', data: paidSeries.value },
    { name: trans('Billed'), type: 'line', data: billedSeries.value },
]);
const chartOptions = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'line', height: 210, stacked: false },
        stroke: { width: [0, 2.5], curve: 'smooth', dashArray: [0, 4] },
        plotOptions: {
            bar: {
                borderRadius: 4,
                borderRadiusApplication: 'end',
                columnWidth: '46%',
            },
        },
        colors: [C.accent, '#FF9500'],
        dataLabels: { enabled: false },
        legend: {
            show: true,
            position: 'top',
            horizontalAlign: 'right',
            markers: { size: 5 },
        },
        xaxis: {
            categories: monthKeys.value.map(mlabel),
            axisBorder: { show: false },
            axisTicks: { show: false },
        },
        yaxis: {
            labels: {
                formatter: (v: number) =>
                    v >= 1000 ? `${Math.round(v / 1000)}k` : String(v),
            },
        },
        tooltip: {
            shared: true,
            y: { formatter: (v: number) => formatFCFA(v) },
        },
    }),
);

const longDate = (d: string) =>
    new Date(d).toLocaleDateString(dateLocale(), {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

// ── Tabs ──
const TABS = [
    ['shops', 'Shops'],
    ['history', 'History log'],
    ['receipts', 'Payments'],
    ['debts', 'Debts'],
    ['reminders', 'Reminders'],
] as const;
const tab = ref<(typeof TABS)[number][0]>('shops');
const count = (k: string) =>
    k === 'shops'
        ? leases.value.length
        : k === 'history'
          ? history.value.length
          : k === 'receipts'
            ? receipts.value.length
            : k === 'debts'
              ? debts.value.length
              : reminderRows.value.length;

const openTenant = () => {
    if (!tenant.value) return;
    tenantDetailId.value = tenant.value.id;
    managerTab.value = 'tenants';
};
</script>

<template>
    <div v-if="lease" class="space-y-6">
        <!-- Header -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav
                :aria-label="$t('Breadcrumb')"
                class="flex min-w-0 items-center gap-2 text-[15px]"
            >
                <button
                    class="text-slate-500 transition hover:text-slate-900"
                    @click="emit('back')"
                >
                    {{ $t('Subscriptions') }}
                </button>
                <ChevronRight class="h-4 w-4 shrink-0 text-slate-300" />
                <span class="truncate font-semibold text-slate-900">{{
                    tenant?.contactName
                }}</span>
            </nav>
            <div class="flex flex-wrap gap-2">
                <button
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="openTenant"
                >
                    <Handshake class="h-4 w-4" />{{ $t('Open tenant') }}
                </button>
            </div>
        </div>

        <!-- Hero -->
        <section class="flex flex-wrap items-center gap-5 pt-1">
            <div class="relative shrink-0">
                <AvatarInitialsComponent
                    :name="tenant?.contactName ?? '?'"
                    size="xl"
                    variant="solid"
                />
                <span
                    class="absolute right-0.5 bottom-0.5 h-3.5 w-3.5 rounded-full border-2 border-white"
                    :class="balance > 0 ? 'bg-rose-500' : 'bg-emerald-500'"
                />
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1
                        class="text-[24px] leading-tight font-semibold tracking-[-0.02em] text-slate-900"
                    >
                        {{ tenant?.contactName }}
                    </h1>
                    <span
                        class="inline-flex h-6 items-center rounded-full bg-slate-100 px-2.5 text-[12px] font-medium text-slate-700"
                        >{{
                            $t(leases.length === 1 ? ':a shop' : ':a shops', {
                                a: String(leases.length),
                            })
                        }}</span
                    >
                    <span
                        class="inline-flex h-6 items-center rounded-full px-2.5 text-[12px] font-medium"
                        :class="
                            leases.every((l) => l.status === 'Active')
                                ? 'bg-emerald-50 text-emerald-700'
                                : 'bg-amber-50 text-amber-800'
                        "
                        >{{
                            leases.every((l) => l.status === 'Active')
                                ? $t('Active')
                                : $t('Expiring soon')
                        }}</span
                    >
                    <span
                        v-if="balance > 0"
                        class="inline-flex h-6 items-center rounded-full bg-rose-50 px-2.5 text-[12px] font-medium text-rose-700"
                        >{{ $t('In arrears') }}</span
                    >
                </div>
                <p
                    class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-slate-500"
                >
                    <span class="font-medium text-slate-700">{{
                        leases.map((l) => l.shopCode).join(' · ')
                    }}</span>
                    <span>{{ formatFCFA(totalRent) }} {{ $t('/ month') }}</span>
                    <span>{{
                        $t('Since :a', { a: String(formatDate(firstStart)) })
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
                    {{ $t('Subscriber for') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                >
                    {{ $tr(human(spent)) }}
                </dd>
            </div>
            <div class="border-l border-slate-200/70 px-6 py-4">
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Total paid') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-bf-accent tabular-nums"
                >
                    {{ formatFCFA(paid)
                    }}<span
                        class="ml-1.5 text-[12px] font-medium text-slate-400"
                        >{{ pct }}%</span
                    >
                </dd>
            </div>
            <div
                class="border-t border-slate-200/70 py-4 pr-6 lg:border-t-0 lg:border-l lg:px-6"
            >
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Debt') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold tabular-nums"
                    :class="balance > 0 ? 'text-rose-600' : 'text-emerald-600'"
                >
                    {{ formatFCFA(balance) }}
                </dd>
            </div>
            <div
                class="border-t border-l border-slate-200/70 px-6 py-4 lg:border-t-0"
            >
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Days without paying') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                >
                    {{ graceDays }}
                </dd>
            </div>
        </dl>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_310px]">
            <!-- Left card: chart + tabs -->
            <section :class="card" class="min-w-0 overflow-hidden">
                <div
                    role="tablist"
                    class="flex flex-wrap items-center gap-1 border-b border-slate-100 px-3.5"
                >
                    <button
                        v-for="t in TABS"
                        :key="t[0]"
                        role="tab"
                        class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                        :class="
                            tab === t[0]
                                ? 'text-slate-900'
                                : 'text-slate-500 hover:text-slate-800'
                        "
                        @click="tab = t[0]"
                    >
                        {{ $t(t[1])
                        }}<span
                            class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                            >{{ count(t[0]) }}</span
                        >
                        <span
                            v-if="tab === t[0]"
                            class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                        />
                    </button>
                </div>

                <div class="border-b border-slate-100 px-6 pt-5 pb-2">
                    <div class="flex items-baseline justify-between">
                        <div>
                            <h3
                                class="text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                            >
                                {{ $t('Financial transactions') }}
                            </h3>
                            <p class="mt-0.5 text-[11.5px] text-slate-500">
                                {{ $t('Paid vs billed, last 12 months') }}
                            </p>
                        </div>
                        <span
                            class="text-[12.5px] font-semibold text-bf-accent tabular-nums"
                            >{{ formatFCFA(paid) }}
                            <span class="font-normal text-slate-400">{{
                                $t('of :a', { a: String(formatFCFA(billed)) })
                            }}</span></span
                        >
                    </div>
                    <VueApexCharts
                        type="line"
                        height="200"
                        :options="chartOptions"
                        :series="series"
                    />
                </div>

                <!-- Shops: each shop of the subscriber with its own terms -->
                <div v-if="tab === 'shops'" class="space-y-3 px-6 py-5">
                    <article
                        v-for="l in leases"
                        :key="l.id"
                        class="rounded-xl border border-slate-100 bg-slate-50/60 p-4"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <div class="flex items-center gap-3">
                                <span
                                    class="grid h-9 w-9 place-items-center rounded-xl bg-bf-accent text-white"
                                    ><Store class="h-4 w-4"
                                /></span>
                                <div>
                                    <p
                                        class="text-[14px] font-semibold text-slate-900"
                                    >
                                        {{
                                            $t('Shop :a', {
                                                a: String(l.shopCode),
                                            })
                                        }}
                                    </p>
                                    <p class="text-[12px] text-slate-500">
                                        {{ l.complexName
                                        }}<template v-if="shopOf(l.shopId)">
                                            ·
                                            {{
                                                shopOf(l.shopId)!.areaSqm
                                            }}
                                            m²</template
                                        >
                                    </p>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                    :class="
                                        l.status === 'Active'
                                            ? 'bg-emerald-50 text-emerald-700'
                                            : 'bg-amber-50 text-amber-800'
                                    "
                                    >{{
                                        l.status === 'Active'
                                            ? $t('Active')
                                            : $t('Expiring soon')
                                    }}</span
                                >
                                <span
                                    v-if="shopDebt(l.id) > 0"
                                    class="rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700"
                                    >{{
                                        $t('Owes :a', {
                                            a: String(
                                                formatFCFA(shopDebt(l.id)),
                                            ),
                                        })
                                    }}</span
                                >
                                <button
                                    type="button"
                                    class="h-8 rounded-xl border border-slate-200 bg-white px-3 text-[12px] font-medium text-slate-700 transition hover:bg-slate-50"
                                    @click="openShopPage(l.shopId)"
                                >
                                    {{ $t('Open shop') }}
                                </button>
                                <button
                                    type="button"
                                    class="h-8 rounded-xl border border-rose-200 bg-white px-3 text-[12px] font-medium text-rose-700 transition hover:bg-rose-50"
                                    @click="endShopId = l.shopId"
                                >
                                    {{ $t('End & return caution') }}
                                </button>
                            </div>
                        </div>
                        <div
                            class="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-200"
                        >
                            <div
                                class="h-full rounded-full bg-bf-accent"
                                :style="{ width: leaseProgress(l) + '%' }"
                            />
                        </div>
                        <div
                            class="mt-1.5 flex justify-between text-[11px] text-slate-400"
                        >
                            <span>{{ formatStart(l.startDate, l.startUnknown) }}</span
                            ><span
                                class="rounded-full px-2 py-0.5 font-medium"
                                :class="renewalTone(l.endDate)"
                                >{{ $t(renewalText(l.endDate)) }}</span
                            ><span>{{ formatDate(l.endDate) }}</span>
                        </div>
                        <dl
                            class="mt-3 grid grid-cols-2 gap-x-6 gap-y-2 text-[12.5px] sm:grid-cols-4"
                        >
                            <div>
                                <dt class="text-slate-500">
                                    {{ $t('Monthly rent') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ formatFCFA(l.monthlyRent) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">
                                    {{ $t('Billing cycle') }}
                                </dt>
                                <dd class="font-medium">
                                    {{ $t(l.billingCycle)
                                    }}<span
                                        v-if="l.billingCycle !== 'Monthly'"
                                        class="text-slate-400"
                                    >
                                        ·
                                        {{
                                            formatFCFA(
                                                l.monthlyRent *
                                                    CYCLE_N[l.billingCycle],
                                            )
                                        }}</span
                                    >
                                </dd>
                            </div>
                            <div v-if="l.activity">
                                <dt class="text-slate-500">
                                    {{ $t('Activity') }}
                                </dt>
                                <dd class="font-medium">{{ $tr(l.activity) }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">
                                    {{ $t('Security deposit') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ formatFCFA(l.securityDeposit) }}
                                </dd>
                            </div>
                            <div v-if="shopOf(l.shopId)">
                                <dt class="text-slate-500">
                                    {{ $t('Rent per m²') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{
                                        formatFCFA(
                                            Math.round(
                                                l.monthlyRent /
                                                    shopOf(l.shopId)!.areaSqm,
                                            ),
                                        )
                                    }}
                                </dd>
                            </div>
                        </dl>
                    </article>
                </div>

                <!-- History log -->
                <div v-else-if="tab === 'history'" class="px-6 pb-6">
                    <section
                        v-for="g in historyGroups"
                        :key="g.date"
                        class="pt-5"
                    >
                        <h3
                            class="mb-3 text-[11.5px] font-semibold tracking-[0.06em] text-slate-400 uppercase"
                        >
                            {{ longDate(g.date) }}
                        </h3>
                        <ol>
                            <li
                                v-for="(e, i) in g.items"
                                :key="e.text + i"
                                class="relative flex gap-3 pb-3.5 last:pb-0"
                            >
                                <span
                                    v-if="i < g.items.length - 1"
                                    class="absolute top-9 left-4 h-[calc(100%-26px)] w-px bg-slate-200/80"
                                />
                                <span
                                    class="grid h-8 w-8 shrink-0 place-items-center rounded-full"
                                    :style="{
                                        background: e.color + '1f',
                                        color: e.color,
                                    }"
                                    ><component :is="e.icon" class="h-4 w-4"
                                /></span>
                                <div class="min-w-0 flex-1 pt-1">
                                    <p
                                        class="text-[13px] font-medium text-slate-800"
                                    >
                                        {{ $t(e.text) }}
                                    </p>
                                    <p class="text-[12px] text-slate-500">
                                        {{ $tr(e.sub) }}
                                    </p>
                                </div>
                            </li>
                        </ol>
                    </section>
                </div>

                <!-- Debts: unpaid and partly paid invoices -->
                <InvoiceList
                    v-else-if="tab === 'debts'"
                    :invoices="debts.map((d) => d.i)"
                    show-shop
                    :empty="$t('No debts — this subscription is fully paid.')"
                />

                <!-- Reminders log -->
                <div v-else-if="tab === 'reminders'" class="overflow-x-auto">
                    <table v-if="reminderRows.length" class="w-full text-sm">
                        <thead
                            class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                        >
                            <tr>
                                <th class="p-3.5 pl-6 text-left">
                                    {{ $t('Sent') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Invoice') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Channel') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Level') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Message') }}
                                </th>
                                <th class="p-3.5 pr-6 text-left">
                                    {{ $t('By') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="r in reminderRows"
                                :key="r.id"
                                class="transition hover:bg-slate-50/70"
                            >
                                <td
                                    class="p-3.5 pl-6 text-slate-700 tabular-nums"
                                >
                                    {{ formatDate(r.sentAt) }}
                                </td>
                                <td class="p-3.5">
                                    <p class="font-semibold text-bf-accent">
                                        {{ r.invoiceNumber }}
                                    </p>
                                    <p
                                        class="text-xs text-slate-400 tabular-nums"
                                    >
                                        {{ formatFCFA(r.amount) }}
                                    </p>
                                </td>
                                <td class="p-3.5 text-slate-600">
                                    {{ $tr(r.channel) }}
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[11px] font-medium"
                                        :class="levelBadge[r.level]"
                                        >{{ $tr(r.level) }}</span
                                    >
                                </td>
                                <td
                                    class="max-w-xs truncate p-3.5 text-slate-500"
                                    :title="r.message"
                                >
                                    {{ r.message }}
                                </td>
                                <td class="p-3.5 pr-6 text-slate-500">
                                    {{ $tr(r.by) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p
                        v-else
                        class="py-14 text-center text-[13px] text-slate-400"
                    >
                        {{
                            $t(
                                'No reminder has been sent for this subscription.',
                            )
                        }}
                    </p>
                </div>

                <!-- Payments made -->
                <PaymentsList v-else :receipts="receipts" />
            </section>

            <!-- Right rail -->
            <aside
                class="min-w-0 divide-y divide-slate-200/70 lg:sticky lg:top-0 lg:self-start"
            >
                <section class="pb-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Subscriber for') }}
                    </h2>
                    <p
                        class="text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                    >
                        {{ $tr(human(spent)) }}
                    </p>
                    <div
                        class="mt-2 flex justify-between text-[11px] text-slate-400"
                    >
                        <span>{{ formatDate(firstStart) }}</span
                        ><span
                            >{{ $t('First renewal') }}
                            {{ formatDate(nearestEnd) }}</span
                        >
                    </div>
                    <p class="mt-1.5 text-[12px] text-slate-500">
                        {{
                            left < 0
                                ? $t('A lease ended :a days ago', { a: String(-left) })
                                : left === 0
                                  ? 'A lease ends today'
                                  : $t('Next renewal in :a', { a: String(human(left)) })
                        }}
                    </p>
                </section>
                <section class="py-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Contract terms') }}
                    </h2>
                    <dl class="space-y-2 text-[12.5px]">
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Shops') }}</dt>
                            <dd class="font-medium tabular-nums">
                                {{ leases.length }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Total monthly rent') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ formatFCFA(totalRent) }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Security deposits') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ formatFCFA(totalDeposit) }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Next invoice') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ formatDate(nextInvoice) }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Payment due') }}
                            </dt>
                            <dd class="font-medium">
                                {{
                                    $t(':a days after invoice', {
                                        a: String(billingSettings.dueInDays),
                                    })
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Start date') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ formatDate(firstStart) }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Renewal date') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ formatDate(nearestEnd) }}
                            </dd>
                        </div>
                        <div class="flex justify-end">
                            <span
                                class="rounded-full px-2 py-0.5 text-[11px] font-medium"
                                :class="renewalTone(nearestEnd)"
                                >{{ $t(renewalText(nearestEnd)) }}</span
                            >
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Paid on time') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ onTime }}%
                            </dd>
                        </div>
                    </dl>
                </section>
                <section v-if="tenant" class="pt-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Tenant') }}
                    </h2>
                    <div class="flex items-center gap-3">
                        <AvatarInitialsComponent
                            :name="tenant.contactName"
                            size="md"
                        />
                        <div class="min-w-0">
                            <p class="truncate text-[13px] font-semibold">
                                {{ tenant.contactName }}
                            </p>
                        </div>
                    </div>
                    <p
                        class="mt-3 flex items-center gap-2 text-[12.5px] text-slate-600"
                    >
                        <Phone class="h-3.5 w-3.5 text-slate-400" />{{
                            tenant.phone
                        }}
                    </p>
                    <p
                        class="mt-1.5 flex items-center gap-2 text-[12.5px] text-slate-600"
                    >
                        <Mail class="h-3.5 w-3.5 text-slate-400" /><a
                            :href="`mailto:${tenant.email}`"
                            class="truncate text-bf-accent hover:underline"
                            >{{ tenant.email }}</a
                        >
                    </p>
                </section>
            </aside>
        </div>
        <EndLeaseModal :shop-id="endShopId" @close="endShopId = null" />
    </div>
</template>
