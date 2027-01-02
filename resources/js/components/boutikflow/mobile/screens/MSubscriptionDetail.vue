<script setup lang="ts">
import { dateLocale } from '@/lib/dateLocale';
import { trans, transChoice } from 'laravel-vue-i18n';
import { tr } from '@/lib/locale';
import {
    Banknote,
    CircleCheck,
    CircleDashed,
    Clock,
    FileText,
    Flag,
    Handshake,
    KeyRound,
    Mail,
    Phone,
    Store,
    TriangleAlert,
    UserRound,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import type { Component } from 'vue';
import InvoiceRow from '../InvoiceRow.vue';
import MArea from '../MArea.vue';
import MAvatar from '../MAvatar.vue';
import MGroup from '../MGroup.vue';
import MPage from '../MPage.vue';
import MPill from '../MPill.vue';
import ReceiptRow from '../ReceiptRow.vue';
import { openSheet, push } from '../nav';
import { COLORS } from '../ui';
import { reminderLog } from '../../reminders';
import { daysBetween, formatDate, formatStart, leaseProgress, TODAY } from '../../shared';
import {
    billingSettings,
    formatFCFA,
    useBoutikFlowStore,
} from '../../useBoutikFlowStore';

const props = defineProps<{ leaseId: string }>();
const { state, getTenantById } = useBoutikFlowStore();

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
const human = (days: number) => {
    const m = Math.floor(days / 30),
        d = days % 30;
    if (!m) return transChoice(':a day|:a days', d, { a: String(d) });
    const months = transChoice(':a month|:a months', m, { a: String(m) });
    return d ? trans(':a :b d', { a: months, b: String(d) }) : months;
};
const renewalColor = (d: string) => {
    const n = daysBetween(TODAY, d);
    return n < 0 ? COLORS.red : n <= 60 ? COLORS.orange : COLORS.grey;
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

const spent = computed(() => Math.max(0, daysBetween(firstStart.value, TODAY)));
const left = computed(() => daysBetween(TODAY, nearestEnd.value));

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

// ── Days without paying: stayed in the shop while rent was unpaid or paid after its due date ──
const prolongations = computed(() => {
    const rows: { id: string; days: number }[] = [];
    for (const i of invoices.value) {
        const rcp = receipts.value.filter((r) => r.invoiceId === i.id);
        if (i.amountPaid < i.amountDue) {
            const days = daysBetween(i.dueDate, TODAY);
            if (days > 0) rows.push({ id: i.id, days });
        } else if (rcp.length) {
            const days = daysBetween(
                i.dueDate,
                rcp
                    .map((r) => r.paidAt)
                    .sort()
                    .at(-1)!,
            );
            if (days > 0) rows.push({ id: i.id, days });
        }
    }
    return rows;
});
const graceDays = computed(() =>
    prolongations.value.reduce((a, p) => a + p.days, 0),
);
const onTime = computed(() =>
    invoices.value.length
        ? Math.round(
              ((invoices.value.length - prolongations.value.length) /
                  invoices.value.length) *
                  100,
          )
        : 0,
);

const reminderRows = computed(() => {
    const ids = new Set(invoices.value.map((i) => i.id));
    return reminderLog.filter((r) => ids.has(r.invoiceId));
});
const levelColor: Record<string, string> = {
    Friendly: '#0ea5e9',
    Firm: COLORS.orange,
    'Final notice': COLORS.red,
};

// ── History log ──
type Ev = {
    at: string;
    text: string;
    sub: string;
    color: string;
    icon: Component;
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

// ── Chart: paid vs billed, last 12 months ──
const monthKeys = computed(() => {
    const [y, m] = TODAY.split('-').map(Number);
    return Array.from({ length: 12 }, (_, i) => {
        const d = new Date(y, m - 1 - (11 - i), 1);
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    });
});
const MONTHS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
];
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
const longDate = (d: string) =>
    new Date(d).toLocaleDateString(dateLocale(), {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

// ── Tabs (M3 scrollable primary tabs) ──
const TABS = [
    ['shops', 'Shops'],
    ['history', 'History log'],
    ['receipts', 'Payments'],
    ['debts', 'Debts'],
    ['reminders', 'Reminders'],
] as const;
type TabKey = (typeof TABS)[number][0];
const tab = ref<TabKey>('shops');
const count = (k: TabKey) =>
    k === 'shops'
        ? leases.value.length
        : k === 'history'
          ? history.value.length
          : k === 'receipts'
            ? receipts.value.length
            : k === 'debts'
              ? unpaid.value.length
              : reminderRows.value.length;

const payNext = () => {
    const i = [...unpaid.value].sort((a, b) =>
        a.dueDate.localeCompare(b.dueDate),
    )[0];
    if (i) openSheet('PaySheet', { invoiceId: i.id });
};
const allActive = computed(() =>
    leases.value.every((l) => l.status === 'Active'),
);
const card = 'mx-4 rounded-2xl bg-white p-4 shadow-[0_1px_2px_rgba(0,0,0,.05)]';
const h =
    'mb-2.5 text-[12px] font-semibold tracking-[0.06em] text-[#737373] uppercase';
</script>

<template>
    <MPage :title="$t('Subscription')" :bell="false">
        <template v-if="lease">
            <!-- Hero -->
            <section class="flex items-center gap-4 px-4 pt-1 pb-4">
                <div class="relative shrink-0">
                    <MAvatar
                        :initials="tenant?.avatarInitials ?? '?'"
                        :color="tenant?.accentColor"
                        :size="64"
                    />
                    <span
                        class="absolute right-0 bottom-0 size-4 rounded-full border-2 border-[#f5f5f7]"
                        :class="balance > 0 ? 'bg-[#ef4444]' : 'bg-[#65a30d]'"
                    />
                </div>
                <div class="min-w-0 flex-1">
                    <h2
                        class="truncate text-[20px] leading-6 font-bold tracking-tight"
                    >
                        {{ tenant?.contactName }}
                    </h2>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        <MPill :color="COLORS.grey">{{
                            $t(leases.length === 1 ? ':a shop' : ':a shops', {
                                a: String(leases.length),
                            })
                        }}</MPill>
                        <MPill
                            :color="allActive ? COLORS.green : COLORS.orange"
                            >{{
                                allActive ? $t('Active') : $t('Expiring soon')
                            }}</MPill
                        >
                        <MPill v-if="balance > 0" :color="COLORS.red">{{
                            $t('In arrears')
                        }}</MPill>
                    </div>
                    <p class="mt-1.5 truncate text-[12.5px] text-[#737373]">
                        <b class="font-semibold text-[#171717]">{{
                            leases.map((l) => l.shopCode).join(' · ')
                        }}</b>
                        · {{ formatFCFA(totalRent) }} {{ $t('/ month') }} ·
                        {{
                            $t('Since :a', {
                                a: String(formatDate(firstStart)),
                            })
                        }}
                    </p>
                </div>
            </section>

            <!-- Key facts -->
            <dl
                class="mx-4 grid grid-cols-2 overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05)]"
            >
                <div class="border-r border-b border-[#f0f0f2] p-3.5">
                    <dt class="text-[11px] font-medium text-[#737373]">
                        {{ $t('Subscriber for') }}
                    </dt>
                    <dd
                        class="mt-1 text-[18px] leading-6 font-bold tabular-nums"
                    >
                        {{ $tr(human(spent)) }}
                    </dd>
                </div>
                <div class="border-b border-[#f0f0f2] p-3.5">
                    <dt class="text-[11px] font-medium text-[#737373]">
                        {{ $t('Total paid') }}
                    </dt>
                    <dd
                        class="mt-1 text-[18px] leading-6 font-bold text-[#0071e3] tabular-nums"
                    >
                        {{ formatFCFA(paid) }}
                        <span class="text-[11px] font-medium text-[#a3a3a3]"
                            >{{ pct }}%</span
                        >
                    </dd>
                </div>
                <div class="border-r border-[#f0f0f2] p-3.5">
                    <dt class="text-[11px] font-medium text-[#737373]">
                        {{ $t('Debt') }}
                    </dt>
                    <dd
                        class="mt-1 text-[18px] leading-6 font-bold tabular-nums"
                        :class="
                            balance > 0 ? 'text-[#ef4444]' : 'text-[#65a30d]'
                        "
                    >
                        {{ formatFCFA(balance) }}
                    </dd>
                </div>
                <div class="p-3.5">
                    <dt class="text-[11px] font-medium text-[#737373]">
                        {{ $t('Days without paying') }}
                    </dt>
                    <dd
                        class="mt-1 text-[18px] leading-6 font-bold tabular-nums"
                    >
                        {{ graceDays }}
                    </dd>
                </div>
            </dl>

            <!-- Financial transactions chart -->
            <section :class="card" class="mt-4">
                <div class="flex items-baseline justify-between gap-2">
                    <div>
                        <h3
                            class="text-[11px] font-semibold tracking-[0.06em] text-[#737373] uppercase"
                        >
                            {{ $t('Financial transactions') }}
                        </h3>
                        <p class="text-[12px] text-[#737373]">
                            {{ $t('Paid vs billed, last 12 months') }}
                        </p>
                    </div>
                    <span
                        class="shrink-0 text-[12px] font-semibold text-[#0071e3] tabular-nums"
                        >{{ formatFCFA(paid) }}</span
                    >
                </div>
                <div class="mt-3">
                    <MArea
                        :collected="paidSeries"
                        :billed="billedSeries"
                        :height="120"
                    />
                </div>
                <div
                    class="mt-1.5 flex justify-between text-[10.5px] font-medium text-[#a3a3a3]"
                >
                    <span
                        v-for="(k, i) in monthKeys"
                        :key="k"
                        :class="i % 2 ? 'opacity-0' : ''"
                        >{{ $tr(MONTHS[Number(k.slice(5, 7)) - 1]) }}</span
                    >
                </div>
                <p class="mt-2 flex gap-4 text-[11.5px] text-[#737373]">
                    <span class="flex items-center gap-1.5"
                        ><i class="h-0.5 w-4 rounded bg-[#0071e3]" />{{
                            $t('Paid')
                        }}</span
                    ><span class="flex items-center gap-1.5"
                        ><i
                            class="h-0 w-4 border-t-2 border-dashed border-[#f97316]"
                        />{{ $t('Billed') }}</span
                    >
                </p>
            </section>

            <!-- Tabs -->
            <div
                role="tablist"
                class="no-scrollbar mt-4 flex overflow-x-auto border-b border-[#e5e5e5]"
            >
                <button
                    v-for="t in TABS"
                    :key="t[0]"
                    role="tab"
                    :aria-selected="tab === t[0]"
                    class="m-ripple relative h-12 shrink-0 px-4 text-[14px] font-medium whitespace-nowrap transition-colors"
                    :class="tab === t[0] ? 'text-[#0071e3]' : 'text-[#737373]'"
                    @click="tab = t[0]"
                >
                    {{ $t(t[1])
                    }}<span
                        class="ml-1.5 text-[12px] tabular-nums"
                        :class="
                            tab === t[0] ? 'text-[#0071e3]' : 'text-[#a3a3a3]'
                        "
                        >{{ count(t[0]) }}</span
                    >
                    <i
                        v-if="tab === t[0]"
                        class="absolute inset-x-3 bottom-0 h-[3px] rounded-t-full bg-[#0071e3]"
                    />
                </button>
            </div>

            <!-- Shops -->
            <div v-if="tab === 'shops'" class="space-y-2 px-4 pt-3">
                <button
                    v-for="l in leases"
                    :key="l.id"
                    class="m-ripple block w-full rounded-2xl bg-white px-3.5 py-3 text-left shadow-[0_1px_2px_rgba(0,0,0,.05)] active:bg-black/[.03]"
                    @click="push('MShopDetail', { id: l.shopId })"
                >
                    <span class="flex items-center gap-3">
                        <span
                            class="grid size-8 shrink-0 place-items-center rounded-lg bg-[#0071e3] text-white"
                            ><Store :size="16"
                        /></span>
                        <span class="min-w-0 flex-1">
                            <span
                                class="block text-[14.5px] leading-5 font-bold"
                                >{{
                                    $t('Shop :a', { a: String(l.shopCode) })
                                }}</span
                            >
                            <span
                                class="block truncate text-[12px] text-[#737373]"
                                >{{ l.complexName
                                }}<template v-if="shopOf(l.shopId)">
                                    ·
                                    {{ shopOf(l.shopId)!.areaSqm }} m²</template
                                ></span
                            >
                        </span>
                        <span class="flex shrink-0 flex-col items-end gap-0.5">
                            <MPill
                                :color="
                                    l.status === 'Active'
                                        ? COLORS.green
                                        : COLORS.orange
                                "
                                >{{
                                    l.status === 'Active'
                                        ? $t('Active')
                                        : $t('Expiring soon')
                                }}</MPill
                            >
                            <span
                                v-if="shopDebt(l.id) > 0"
                                class="text-[11px] font-semibold text-[#ef4444] tabular-nums"
                                >{{
                                    $t('Owes :a', {
                                        a: String(formatFCFA(shopDebt(l.id))),
                                    })
                                }}</span
                            >
                        </span>
                    </span>
                    <span
                        class="mt-2.5 block h-1 overflow-hidden rounded-full bg-[#f0f0f2]"
                        ><i
                            class="block h-full rounded-full bg-[#0071e3]"
                            :style="{ width: leaseProgress(l) + '%' }"
                    /></span>
                    <span
                        class="mt-1 flex items-center justify-between text-[10.5px] text-[#a3a3a3] tabular-nums"
                    >
                        <span>{{ formatStart(l.startDate, l.startUnknown) }}</span>
                        <span
                            class="font-semibold"
                            :style="{ color: renewalColor(l.endDate) }"
                            >{{ $t(renewalText(l.endDate)) }}</span
                        >
                        <span>{{ formatDate(l.endDate) }}</span>
                    </span>
                    <span
                        class="mt-2 grid grid-cols-3 gap-2 border-t border-[#f0f0f2] pt-2 text-[12px]"
                    >
                        <span class="min-w-0"
                            ><span class="block text-[10.5px] text-[#737373]">{{
                                $t('Monthly rent')
                            }}</span
                            ><b
                                class="block truncate font-semibold tabular-nums"
                                >{{ formatFCFA(l.monthlyRent) }}</b
                            ></span
                        >
                        <span class="min-w-0"
                            ><span class="block text-[10.5px] text-[#737373]">{{
                                $t('Billing cycle')
                            }}</span
                            ><b class="block truncate font-semibold">{{
                                $t(l.billingCycle)
                            }}</b></span
                        >
                        <span v-if="l.activity" class="min-w-0"
                            ><span class="block text-[10.5px] text-[#737373]">{{
                                $t('Activity')
                            }}</span
                            ><b class="block truncate font-semibold">{{
                                $tr(l.activity)
                            }}</b></span
                        >
                        <span class="min-w-0"
                            ><span class="block text-[10.5px] text-[#737373]">{{
                                $t('Security deposit')
                            }}</span
                            ><b
                                class="block truncate font-semibold tabular-nums"
                                >{{ formatFCFA(l.securityDeposit) }}</b
                            ></span
                        >
                    </span>
                </button>
            </div>

            <!-- History log -->
            <div v-else-if="tab === 'history'" class="px-4 pt-1 pb-2">
                <section v-for="g in historyGroups" :key="g.date" class="pt-4">
                    <h3
                        class="mb-2.5 text-[11.5px] font-semibold tracking-[0.06em] text-[#737373] uppercase"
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
                                class="absolute top-9 left-4 h-[calc(100%-26px)] w-px bg-[#e5e5e5]"
                            />
                            <span
                                class="grid size-8 shrink-0 place-items-center rounded-full"
                                :style="{
                                    background: e.color + '1f',
                                    color: e.color,
                                }"
                                ><component :is="e.icon" :size="16"
                            /></span>
                            <div class="min-w-0 flex-1 pt-0.5">
                                <p class="text-[14px] leading-5 font-medium">
                                    {{ $t(e.text) }}
                                </p>
                                <p class="text-[12.5px] text-[#737373]">
                                    {{ $tr(e.sub) }}
                                </p>
                            </div>
                        </li>
                    </ol>
                </section>
            </div>

            <!-- Payments -->
            <MGroup v-else-if="tab === 'receipts'" class="pt-3">
                <ReceiptRow v-for="r in receipts" :key="r.id" :r="r" />
                <p
                    v-if="!receipts.length"
                    class="px-8 py-12 text-center text-[14px] text-[#737373]"
                >
                    {{ $t('No payments yet.') }}
                </p>
            </MGroup>

            <!-- Debts -->
            <MGroup v-else-if="tab === 'debts'" class="pt-3">
                <InvoiceRow v-for="i in unpaid" :key="i.id" :inv="i" />
                <p
                    v-if="!unpaid.length"
                    class="flex items-center justify-center gap-2 px-8 py-12 text-center text-[14px] text-[#737373]"
                >
                    <CircleCheck :size="18" class="text-[#65a30d]" />{{
                        $t('No debts — this subscription is fully paid.')
                    }}
                </p>
            </MGroup>

            <!-- Reminders -->
            <div v-else class="space-y-2 px-4 pt-4">
                <article
                    v-for="r in reminderRows"
                    :key="r.id"
                    class="rounded-2xl bg-white p-3.5 shadow-[0_1px_2px_rgba(0,0,0,.05)]"
                >
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-[14px] font-bold text-[#0071e3]">
                            {{ r.invoiceNumber }}
                            <span
                                class="font-normal text-[#a3a3a3] tabular-nums"
                                >· {{ formatFCFA(r.amount) }}</span
                            >
                        </p>
                        <MPill :color="levelColor[r.level] ?? COLORS.grey">{{
                            $tr(r.level)
                        }}</MPill>
                    </div>
                    <p class="mt-1 line-clamp-2 text-[13px] text-[#525252]">
                        {{ r.message }}
                    </p>
                    <p class="mt-1.5 text-[11.5px] text-[#737373]">
                        {{ formatDate(r.sentAt) }} · {{ $tr(r.channel) }} ·
                        {{ $tr(r.by) }}
                    </p>
                </article>
                <p
                    v-if="!reminderRows.length"
                    class="px-8 py-12 text-center text-[14px] text-[#737373]"
                >
                    {{ $t('No reminder has been sent for this subscription.') }}
                </p>
            </div>

            <!-- Contract terms -->
            <section :class="card" class="mt-5">
                <h3 :class="h">{{ $t('Contract terms') }}</h3>
                <dl class="space-y-2.5 text-[13.5px]">
                    <div class="flex justify-between gap-4">
                        <dt class="text-[#737373]">{{ $t('Shops') }}</dt>
                        <dd class="font-semibold tabular-nums">
                            {{ leases.length }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-[#737373]">
                            {{ $t('Total monthly rent') }}
                        </dt>
                        <dd class="font-semibold tabular-nums">
                            {{ formatFCFA(totalRent) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-[#737373]">
                            {{ $t('Security deposits') }}
                        </dt>
                        <dd class="font-semibold tabular-nums">
                            {{ formatFCFA(totalDeposit) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-[#737373]">{{ $t('Next invoice') }}</dt>
                        <dd class="font-semibold tabular-nums">
                            {{ formatDate(nextInvoice) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-[#737373]">{{ $t('Payment due') }}</dt>
                        <dd class="text-right font-semibold">
                            {{
                                $t(':a days after invoice', {
                                    a: String(billingSettings.dueInDays),
                                })
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-[#737373]">{{ $t('Start date') }}</dt>
                        <dd class="font-semibold tabular-nums">
                            {{ formatDate(firstStart) }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-[#737373]">{{ $t('Renewal date') }}</dt>
                        <dd
                            class="flex items-center gap-2 font-semibold tabular-nums"
                        >
                            {{ formatDate(nearestEnd)
                            }}<MPill :color="renewalColor(nearestEnd)">{{
                                $t(renewalText(nearestEnd))
                            }}</MPill>
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-[#737373]">{{ $t('Paid on time') }}</dt>
                        <dd class="font-semibold tabular-nums">
                            {{ onTime }}%
                        </dd>
                    </div>
                </dl>
                <p
                    class="mt-3 border-t border-[#f0f0f2] pt-3 text-[12.5px] text-[#737373]"
                >
                    {{
                        left < 0
                            ? $t('A lease ended :a days ago', { a: String(-left) })
                            : left === 0
                              ? 'A lease ends today'
                              : $t('Next renewal in :a', { a: String(human(left)) })
                    }}
                </p>
            </section>

            <!-- Tenant -->
            <section v-if="tenant" :class="card" class="mt-3">
                <h3 :class="h">{{ $t('Tenant') }}</h3>
                <div class="flex items-center gap-3">
                    <MAvatar
                        :initials="tenant.avatarInitials"
                        :color="tenant.accentColor"
                        :size="42"
                    />
                    <div class="min-w-0">
                        <p class="truncate text-[15px] leading-5 font-bold">
                            {{ tenant.contactName }}
                        </p>
                    </div>
                </div>
                <a
                    :href="`tel:${tenant.phone}`"
                    class="m-ripple mt-3 flex items-center gap-3 text-[14px]"
                    ><Phone :size="16" class="text-[#a3a3a3]" />{{
                        tenant.phone
                    }}</a
                >
                <a
                    :href="`mailto:${tenant.email}`"
                    class="m-ripple mt-2.5 flex items-center gap-3 text-[14px] text-[#0071e3]"
                    ><Mail :size="16" class="text-[#a3a3a3]" /><span
                        class="truncate"
                        >{{ tenant.email }}</span
                    ></a
                >
            </section>
        </template>
        <p v-else class="px-8 py-20 text-center text-[#737373]">
            {{ $t('Subscription not found.') }}
        </p>

        <!-- Actions (same as desktop header: Open tenant · Record payment) -->
        <template v-if="lease" #bottom>
            <div
                class="flex gap-2.5 border-t border-black/5 bg-[#f5f5f7] px-4 pt-3 pb-3"
            >
                <button
                    class="m-ripple flex h-12 flex-1 items-center justify-center gap-2 rounded-xl bg-white text-[15px] font-semibold shadow-[0_0_0_1px_rgba(0,0,0,.1)]"
                    @click="push('MTenantDetail', { id: lease.tenantId })"
                >
                    <UserRound :size="18" />{{ $t('Open tenant') }}
                </button>
                <button
                    class="m-ripple flex h-12 flex-1 items-center justify-center gap-2 rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white disabled:opacity-40"
                    :disabled="!unpaid.length"
                    @click="payNext"
                >
                    <Banknote :size="18" />{{ $t('Record payment') }}
                </button>
            </div>
        </template>
    </MPage>
</template>
