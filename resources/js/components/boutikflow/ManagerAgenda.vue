<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { dateLocale } from '@/lib/dateLocale';
import {
    CalendarDays,
    Check,
    ChevronLeft,
    ChevronRight,
    Plus,
} from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';
import {
    TODAY,
    btnGhost,
    btnPrimary,
    card,
    daysBetween,
    formatDate,
} from './shared';
import PaginationComponent from './PaginationComponent.vue';
import StatStrip from './StatStrip.vue';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const props = defineProps<{
    commissionPayments?: { id: string; date: string; amount: number; months: string[]; by: string | null }[];
}>();

const {
    state,
    getTenantById,
    openPaymentDrawer,
    openReceiptModal,
    shopDetailId,
    managerTab,
    openRentShopModal,
    pushToast,
} = useBoutikFlowStore();
const openShopPage = (id: string) => {
    shopDetailId.value = id;
    managerTab.value = 'shops';
};

type Kind = 'overdue' | 'due' | 'paid' | 'commission' | 'lease_end' | 'lease_start';
type Ev = {
    id: string;
    date: string;
    kind: Kind;
    title: string;
    sub: string;
    amount?: number;
    tenantId?: string;
    shopCode?: string;
    run: () => void;
    action: string;
};

const KIND_DEFS: { k: Kind; label: string; short: string; color: string }[] = [
    { k: 'overdue', label: 'Overdue', short: 'Overdue', color: '#FF3B30' },
    { k: 'due', label: 'Rent due', short: 'Due', color: '#FF9500' },
    { k: 'paid', label: 'Payments', short: 'Paid', color: '#34C759' },
    { k: 'commission', label: 'Commission paid', short: 'Commission', color: '#0EA5A5' },
    { k: 'lease_end', label: 'Lease ends', short: 'Ends', color: '#5856D6' },
    {
        k: 'lease_start',
        label: 'Lease starts',
        short: 'Starts',
        color: '#0071E3',
    },
];
/** Event kinds with their names in the active language. */
const KINDS = computed(() =>
    KIND_DEFS.map((x) => ({
        ...x,
        label: trans(x.label),
        short: trans(x.short),
    })),
);
const kindOf = (k: Kind) => KINDS.value.find((x) => x.k === k)!;

// ── Dates ───────────────────────────────────────────────────────────
const at = (iso: string) => new Date(iso + 'T12:00:00');
const toIso = (d: Date) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const addDays = (iso: string, n: number) => {
    const d = at(iso);
    d.setDate(d.getDate() + n);
    return toIso(d);
};
/** One-letter weekday names, Monday first, in the active language. */
const weekdayInitials = computed(() =>
    Array.from({ length: 7 }, (_, i) =>
        new Date(2024, 0, 1 + i).toLocaleDateString(dateLocale(), {
            weekday: 'narrow',
        }),
    ),
);
const dnum = (iso: string) => at(iso).getDate();
const mondayOf = (iso: string) => addDays(iso, -((at(iso).getDay() + 6) % 7));
const rel = (iso: string) => {
    const n = daysBetween(TODAY, iso);
    return n === 0
        ? trans('Today')
        : n === 1
          ? trans('Tomorrow')
          : n === -1
            ? trans('Yesterday')
            : '';
};

// ── State ───────────────────────────────────────────────────────────
const TABS = [
    ['day', 'Day'],
    ['week', 'Week'],
    ['month', 'Month'],
    ['collect', 'To collect'],
] as const;
const tab = ref<(typeof TABS)[number][0]>('day');
const picked = ref(TODAY);
const kindFilter = ref<'all' | Kind>('all');
const showLeases = ref(true);

// ── Events ──────────────────────────────────────────────────────────
const all = computed<Ev[]>(() => {
    const out: Ev[] = [];
    for (const i of state.invoices) {
        const bal = i.amountDue - i.amountPaid;
        if (bal <= 0) continue;
        out.push({
            id: `i-${i.id}`,
            date: i.dueDate.slice(0, 10),
            kind: i.dueDate.slice(0, 10) < TODAY ? 'overdue' : 'due',
            title: getTenantById(i.tenantId)?.businessName ?? '',
            sub: `${trans('Shop :a', { a: i.shopCode })} · ${i.invoiceNumber} · ${i.periodLabel}`,
            amount: bal,
            tenantId: i.tenantId,
            shopCode: i.shopCode,
            run: () => openPaymentDrawer(i.id),
            action: 'Record Payment',
        });
    }
    // Receipts of one payment (several shops paid at once) are a single event.
    const byPayment = new Map<string, typeof state.receipts>();
    for (const r of state.receipts) {
        const key = r.paymentId ?? r.id;
        byPayment.set(key, [...(byPayment.get(key) ?? []), r]);
    }
    for (const [key, group] of byPayment) {
        const r = group[0];
        const codes = [...new Set(group.map((x) => x.shopCode))];
        out.push({
            id: `r-${key}`,
            date: r.paidAt.slice(0, 10),
            kind: 'paid',
            title: r.tenantBusinessName,
            sub:
                group.length > 1
                    ? `${trans(':a shops', { a: String(codes.length) })} (${codes.join(', ')}) · ${trans(':a receipts', { a: String(group.length) })}`
                    : `${trans('Shop :a', { a: r.shopCode })} · ${r.receiptNumber}`,
            amount: group.reduce((t, x) => t + x.amountPaid, 0),
            tenantId: r.tenantId,
            shopCode: r.shopCode,
            run: () => openReceiptModal(r.id),
            action: 'View Receipt',
        });
    }
    // Commission paid to administrators: one event per payment action.
    for (const c of props.commissionPayments ?? []) {
        out.push({
            id: `c-${c.id}`,
            date: c.date,
            kind: 'commission',
            title: trans('Commission payment'),
            sub: `${trans(':a months', { a: String(c.months.length) })} (${c.months.join(', ')})${c.by ? ' · ' + c.by : ''}`,
            amount: c.amount,
            run: () => router.visit('/commissions'),
            action: 'Open Commissions',
        });
    }
    if (showLeases.value) {
        for (const l of state.leases) {
            const t = getTenantById(l.tenantId)?.businessName ?? '';
            out.push({
                id: `le-${l.id}`,
                date: l.endDate,
                kind: 'lease_end',
                title: t,
                sub: `${trans('Shop :a', { a: l.shopCode })} · ${trans('lease expires')}`,
                tenantId: l.tenantId,
                shopCode: l.shopCode,
                run: () => openShopPage(l.shopId),
                action: 'Open Shop',
            });
            out.push({
                id: `ls-${l.id}`,
                date: l.startDate,
                kind: 'lease_start',
                title: t,
                sub: `${trans('Shop :a', { a: l.shopCode })} · ${trans('lease begins')}`,
                tenantId: l.tenantId,
                shopCode: l.shopCode,
                run: () => openShopPage(l.shopId),
                action: 'Open Shop',
            });
        }
    }
    return out;
});
const data = computed(() =>
    all.value.filter(
        (e) => kindFilter.value === 'all' || e.kind === kindFilter.value,
    ),
);
const byDay = computed(() => {
    const m = new Map<string, Ev[]>();
    for (const e of data.value)
        (m.get(e.date) ?? m.set(e.date, []).get(e.date)!).push(e);
    return m;
});
const kindCount = (k: 'all' | Kind) =>
    all.value.filter((e) => k === 'all' || e.kind === k).length;

// ── Derived ─────────────────────────────────────────────────────────
const order: Kind[] = ['overdue', 'due', 'paid', 'commission', 'lease_end', 'lease_start'];
const dayList = computed(() =>
    [...(byDay.value.get(picked.value) ?? [])].sort(
        (a, b) => order.indexOf(a.kind) - order.indexOf(b.kind),
    ),
);
const week = computed(() =>
    Array.from({ length: 7 }, (_, i) => addDays(mondayOf(picked.value), i)),
);
const toCollect = computed(() =>
    all.value
        .filter((e) => e.kind === 'overdue' || e.kind === 'due')
        .sort((a, b) => (a.date < b.date ? -1 : 1)),
);
// Lists show 8 events at a time.
const PER = 8;
const dayPage = ref(1);
const collectPage = ref(1);
const shownDay = computed(() => dayList.value.slice((dayPage.value - 1) * PER, dayPage.value * PER));
const shownCollect = computed(() => toCollect.value.slice((collectPage.value - 1) * PER, collectPage.value * PER));
watch([picked, kindFilter, showLeases], () => (dayPage.value = 1));
watch(tab, () => ((dayPage.value = 1), (collectPage.value = 1)));
const todayList = computed(() => all.value.filter((e) => e.date === TODAY));
const thisWeek = computed(() => {
    const w = Array.from({ length: 7 }, (_, i) => addDays(mondayOf(TODAY), i));
    return all.value.filter((e) => w.includes(e.date));
});
const leaseSoon = computed(() =>
    state.leases.filter(
        (l) =>
            daysBetween(TODAY, l.endDate) >= 0 &&
            daysBetween(TODAY, l.endDate) <= 90,
    ),
);
const overdueCount = computed(
    () => toCollect.value.filter((e) => e.kind === 'overdue').length,
);
const toCollectSum = computed(() =>
    toCollect.value.reduce((a, e) => a + (e.amount ?? 0), 0),
);

const cursor = ref({
    y: Number(TODAY.slice(0, 4)),
    m: Number(TODAY.slice(5, 7)) - 1,
});
const monthLabel = computed(() =>
    new Date(cursor.value.y, cursor.value.m, 1).toLocaleDateString(
        dateLocale(),
        { month: 'long', year: 'numeric' },
    ),
);
const cells = computed<(string | null)[]>(() => {
    const { y, m } = cursor.value;
    const lead = (new Date(y, m, 1).getDay() + 6) % 7;
    const n = new Date(y, m + 1, 0).getDate();
    return [
        ...Array(lead).fill(null),
        ...Array.from({ length: n }, (_, i) => toIso(new Date(y, m, i + 1))),
    ];
});
const monthCount = computed(
    () =>
        data.value.filter((e) =>
            e.date.startsWith(
                `${cursor.value.y}-${String(cursor.value.m + 1).padStart(2, '0')}`,
            ),
        ).length,
);
const shiftMonth = (n: number) => {
    const d = new Date(cursor.value.y, cursor.value.m + n, 1);
    cursor.value = { y: d.getFullYear(), m: d.getMonth() };
};
const shiftWeek = (n: number) => {
    picked.value = addDays(picked.value, n * 7);
};
const openDay = (d: string) => {
    picked.value = d;
    tab.value = 'day';
    const x = at(d);
    cursor.value = { y: x.getFullYear(), m: x.getMonth() };
};
const toToday = () => {
    picked.value = TODAY;
    cursor.value = {
        y: Number(TODAY.slice(0, 4)),
        m: Number(TODAY.slice(5, 7)) - 1,
    };
};
const weekLabel = computed(
    () =>
        `${at(week.value[0]!).toLocaleDateString(dateLocale(), { day: 'numeric', month: 'short' })} – ${at(week.value[6]!).toLocaleDateString(dateLocale(), { day: 'numeric', month: 'short' })}`,
);
const pickedLabel = computed(() =>
    at(picked.value).toLocaleDateString(dateLocale(), {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }),
);

// Real .ics export for "Sync calendar"
const syncCalendar = () => {
    const stamp = (d: string) => d.replace(/-/g, '');
    const lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//BoutikFlow//Agenda//EN',
    ];
    for (const e of all.value) {
        lines.push(
            'BEGIN:VEVENT',
            `UID:${e.id}@boutikflow`,
            `DTSTAMP:${stamp(TODAY)}T000000Z`,
            `DTSTART;VALUE=DATE:${stamp(e.date)}`,
            `SUMMARY:${kindOf(e.kind).short} — ${e.title}`,
            `DESCRIPTION:${e.sub}`,
            'END:VEVENT',
        );
    }
    lines.push('END:VCALENDAR');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(
        new Blob([lines.join('\r\n')], { type: 'text/calendar' }),
    );
    a.download = 'boutikflow-agenda.ics';
    a.click();
    pushToast(
        trans('Calendar exported'),
        trans(
            'boutikflow-agenda.ics — import it in Google, Outlook or Apple Calendar',
        ),
        'indigo',
    );
};
</script>

<template>
    <div class="pb-10">
        <!-- Hero -->
        <header class="flex flex-wrap items-end justify-between gap-4 pb-5">
            <div>
                <p
                    class="text-[11px] font-semibold tracking-[0.16em] text-bf-accent uppercase"
                >
                    {{ $t('Agenda') }}
                </p>
                <h1
                    class="mt-1 text-3xl font-semibold tracking-tight text-slate-900"
                >
                    {{ $t('Every due date,') }}
                    <em class="font-semibold text-bf-accent not-italic">{{
                        $t('in its place.')
                    }}</em>
                </h1>
            </div>
            <div class="flex gap-2">
                <button
                    type="button"
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="syncCalendar"
                >
                    <CalendarDays class="h-4 w-4" />{{ $t('Sync calendar') }}
                </button>
                <button
                    type="button"
                    :class="btnPrimary"
                    class="!rounded-xl"
                    @click="openRentShopModal()"
                >
                    <Plus class="h-4 w-4" />{{ $t('Plan a lease') }}
                </button>
            </div>
        </header>

        <!-- Stat strip (on the canvas, not in cards) -->
        <StatStrip
            class="mb-5 block"
            :lead="{
                label: $t('Outstanding to collect'),
                value: formatFCFA(toCollectSum),
                note: $t(':a invoices', { a: String(toCollect.length) }),
                tone: 'text-slate-900',
                onClick: () => (tab = 'collect'),
            }"
            :items="[
                {
                    label: $t('Today'),
                    value: todayList.length,
                    note: todayList.length
                        ? $t('scheduled')
                        : $t('a quiet day'),
                    onClick: () => {
                        toToday();
                        tab = 'day';
                    },
                },
                {
                    label: $t('This week'),
                    value: thisWeek.length,
                    note: $t('events Mon – Sun'),
                    onClick: () => {
                        toToday();
                        tab = 'week';
                    },
                },
                {
                    label: $t('Overdue'),
                    value: overdueCount,
                    note: $t('need follow-up'),
                    tone: overdueCount ? 'text-rose-600' : 'text-emerald-600',
                    onClick: () => {
                        kindFilter = 'overdue';
                        tab = 'collect';
                    },
                },
                {
                    label: $t('Lease ends'),
                    value: leaseSoon.length,
                    note: $t('within 90 days'),
                    tone: 'text-[#5856D6]',
                    onClick: () => (tab = 'month'),
                },
            ]"
        />

        <!-- Tabs -->
        <div class="flex gap-6 border-b border-slate-200" role="tablist">
            <button
                v-for="t in TABS"
                :key="t[0]"
                role="tab"
                :aria-selected="tab === t[0]"
                class="-mb-px border-b-2 px-0.5 py-2.5 text-sm font-medium transition-colors"
                :class="
                    tab === t[0]
                        ? 'border-bf-accent text-slate-900'
                        : 'border-transparent text-slate-500 hover:text-slate-800'
                "
                @click="tab = t[0]"
            >
                {{ $t(t[1]) }}
            </button>
            <button
                type="button"
                class="ml-auto self-center text-xs font-semibold text-slate-500 hover:text-slate-900"
                @click="toToday"
            >
                {{ $t('Today') }}
            </button>
        </div>

        <!-- Kind filter + layers -->
        <div
            class="flex flex-wrap items-center gap-1.5 pt-3"
            role="group"
            :aria-label="$t('Show')"
        >
            <button
                v-for="k in [
                    { k: 'all', label: $t('Everything'), color: '' },
                    ...KINDS,
                ]"
                :key="k.k"
                type="button"
                class="flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-[12.5px] transition-colors"
                :class="
                    kindFilter === k.k
                        ? 'bg-bf-accent text-white'
                        : 'text-slate-500 hover:bg-slate-900/[0.06] hover:text-slate-900'
                "
                :aria-pressed="kindFilter === k.k"
                @click="kindFilter = k.k as 'all' | Kind"
            >
                <span
                    v-if="k.color"
                    class="h-2 w-2 rounded-full"
                    :style="{ background: k.color }"
                />{{ k.label
                }}<span class="text-[11px] tabular-nums opacity-60">{{
                    kindCount(k.k as 'all' | Kind)
                }}</span>
            </button>
            <span class="mx-1 h-4 w-px bg-slate-200" />
            <span
                class="pl-1 text-[10.5px] tracking-[0.12em] text-slate-400 uppercase"
                >{{ $t('Also show') }}</span
            >
            <button
                type="button"
                class="flex items-center gap-1.5 rounded-xl border px-2.5 py-1 text-[12px] transition-colors"
                :class="
                    showLeases
                        ? 'border-transparent bg-slate-900/[0.08] text-slate-900'
                        : 'border-slate-300 text-slate-500'
                "
                :aria-pressed="showLeases"
                @click="showLeases = !showLeases"
            >
                <span
                    class="h-2 w-2 rounded-full border-2"
                    :style="{
                        borderColor: '#5856D6',
                        background: showLeases ? '#5856D6' : 'transparent',
                    }"
                />{{ $t('Lease milestones') }}
            </button>
        </div>

        <!-- Main column (+ rail beside the day) -->
        <div
            class="mt-4 lg:grid lg:gap-6"
            :class="tab === 'day' ? 'lg:grid-cols-[minmax(0,1fr)_300px]' : ''"
        >
            <div class="min-w-0">
                <!-- DAY · timeline -->
                <section v-if="tab === 'day'">
                    <div
                        class="mb-3 flex items-baseline justify-between gap-3 px-1"
                    >
                        <p class="text-[15px]">
                            {{ rel(picked) ? `${rel(picked)} · ` : ''
                            }}<span class="text-slate-500">{{
                                pickedLabel
                            }}</span>
                        </p>
                        <p
                            v-if="dayList.length"
                            class="shrink-0 text-xs text-slate-500 tabular-nums"
                        >
                            {{ dayList.length }}
                            {{ $t(dayList.length === 1 ? 'event' : 'events') }}
                        </p>
                    </div>
                    <ol v-if="dayList.length" class="relative">
                        <li
                            v-for="(e, i) in shownDay"
                            :key="e.id"
                            class="relative flex gap-3"
                        >
                            <span
                                class="w-14 shrink-0 pt-3.5 text-right text-[11.5px] font-medium text-slate-500"
                                >{{ kindOf(e.kind).short }}</span
                            >
                            <span class="relative w-3 shrink-0">
                                <span
                                    class="absolute top-0 bottom-0 left-1/2 w-px -translate-x-1/2 bg-slate-200"
                                    :class="[
                                        i === 0 && 'top-4',
                                        i === shownDay.length - 1 &&
                                            'bottom-auto h-4',
                                    ]"
                                />
                                <span
                                    class="absolute top-[17px] left-1/2 h-2.5 w-2.5 -translate-x-1/2 rounded-full ring-4 ring-bf-canvas"
                                    :style="{
                                        background: kindOf(e.kind).color,
                                    }"
                                />
                            </span>
                            <button
                                type="button"
                                :class="card"
                                class="mb-2.5 min-w-0 flex-1 !rounded-xl px-4 py-3 text-left transition hover:shadow-md"
                                :title="$t(e.action)"
                                @click="e.run()"
                            >
                                <span
                                    class="flex items-center justify-between gap-3"
                                >
                                    <span
                                        class="truncate text-[14.5px] font-medium"
                                        >{{ e.title }}</span
                                    >
                                    <b
                                        v-if="e.amount"
                                        class="shrink-0 text-[13px] tabular-nums"
                                        >{{ formatFCFA(e.amount) }}</b
                                    >
                                </span>
                                <span
                                    class="mt-1 flex items-center gap-1.5 truncate text-[12px] text-slate-500 tabular-nums"
                                >
                                    <span
                                        class="font-semibold"
                                        :style="{ color: kindOf(e.kind).color }"
                                        >{{ kindOf(e.kind).label }}</span>·
                                    {{ e.sub }}
                                </span>
                            </button>
                        </li>
                    </ol>
                    <div
                        v-else
                        :class="card"
                        class="flex w-full flex-col items-center px-6 py-12 text-center"
                    >
                        <span
                            class="grid h-12 w-12 place-items-center rounded-full bg-slate-900/[0.05] text-slate-500"
                            ><CalendarDays class="h-5 w-5"
                        /></span>
                        <span class="mt-3 text-[15px] font-medium">{{
                            $t('A free day.')
                        }}</span>
                        <span class="mt-1 text-xs text-slate-500">{{
                            $t(
                                'No rent due, payments or lease milestones on :a.',
                                { a: String(formatDate(picked)) },
                            )
                        }}</span>
                    </div>
                    <PaginationComponent
                        v-if="dayList.length > PER"
                        :current-page="dayPage"
                        :total-pages="Math.ceil(dayList.length / PER)"
                        :total-items="dayList.length"
                        :items-per-page="PER"
                        class="mt-3"
                        @change-page="dayPage = $event"
                    />
                </section>

                <!-- WEEK -->
                <section v-else-if="tab === 'week'">
                    <div class="mb-3 flex items-center justify-between">
                        <button
                            type="button"
                            class="grid h-9 w-9 place-items-center rounded-xl hover:bg-slate-900/[0.06]"
                            :aria-label="$t('Previous week')"
                            @click="shiftWeek(-1)"
                        >
                            <ChevronLeft class="h-4 w-4" />
                        </button>
                        <p class="text-[14px] tabular-nums">{{ weekLabel }}</p>
                        <button
                            type="button"
                            class="grid h-9 w-9 place-items-center rounded-xl hover:bg-slate-900/[0.06]"
                            :aria-label="$t('Next week')"
                            @click="shiftWeek(1)"
                        >
                            <ChevronRight class="h-4 w-4" />
                        </button>
                    </div>
                    <div
                        :class="card"
                        class="divide-y divide-slate-100 overflow-hidden lg:grid lg:grid-cols-7 lg:divide-x lg:divide-y-0"
                    >
                        <div
                            v-for="d in week"
                            :key="d"
                            class="flex gap-3 px-3.5 py-3 lg:min-h-[240px] lg:min-w-0 lg:flex-col lg:gap-2.5 lg:px-2.5"
                        >
                            <button
                                type="button"
                                class="flex w-10 shrink-0 flex-col items-center pt-0.5 lg:w-full"
                                @click="openDay(d)"
                            >
                                <span
                                    class="text-[10px] tracking-[0.12em] text-slate-500 uppercase"
                                    >{{
                                        at(d).toLocaleDateString(dateLocale(), {
                                            weekday: 'short',
                                        })
                                    }}</span
                                >
                                <span
                                    class="grid h-8 w-8 place-items-center rounded-full text-[16px] tabular-nums"
                                    :class="
                                        d === TODAY
                                            ? 'bg-bf-accent text-white'
                                            : ''
                                    "
                                    >{{ dnum(d) }}</span
                                >
                            </button>
                            <div class="min-w-0 flex-1 space-y-1.5">
                                <button
                                    v-for="e in byDay.get(d) ?? []"
                                    :key="e.id"
                                    type="button"
                                    class="flex w-full items-center gap-2.5 rounded-xl bg-slate-900/[0.04] px-2.5 py-2 text-left transition hover:bg-slate-900/[0.07]"
                                    @click="e.run()"
                                >
                                    <span
                                        class="h-6 w-1 shrink-0 rounded-full"
                                        :style="{
                                            background: kindOf(e.kind).color,
                                        }"
                                    />
                                    <span class="min-w-0 flex-1"
                                        ><span
                                            class="block truncate text-[13px]"
                                            >{{ e.title }}</span
                                        ><span
                                            class="block truncate text-[10.5px] text-slate-500"
                                            >{{ kindOf(e.kind).label
                                            }}<template v-if="e.amount">
                                                ·
                                                {{
                                                    formatFCFA(e.amount)
                                                }}</template
                                            ></span
                                        ></span
                                    >
                                </button>
                                <p
                                    v-if="!byDay.get(d)"
                                    class="pt-2 text-xs text-slate-300"
                                >
                                    —
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- MONTH -->
                <section v-else-if="tab === 'month'">
                    <div class="p-3 sm:p-4">
                        <div class="mb-2 flex items-center justify-between">
                            <button
                                type="button"
                                class="grid h-9 w-9 place-items-center rounded-xl hover:bg-slate-900/[0.06]"
                                :aria-label="$t('Previous month')"
                                @click="shiftMonth(-1)"
                            >
                                <ChevronLeft class="h-4 w-4" />
                            </button>
                            <p class="text-[15px] font-medium">
                                {{ monthLabel }}
                                <span
                                    class="text-xs text-slate-500 tabular-nums"
                                    >· {{ monthCount }}</span
                                >
                            </p>
                            <button
                                type="button"
                                class="grid h-9 w-9 place-items-center rounded-xl hover:bg-slate-900/[0.06]"
                                :aria-label="$t('Next month')"
                                @click="shiftMonth(1)"
                            >
                                <ChevronRight class="h-4 w-4" />
                            </button>
                        </div>
                        <div class="grid grid-cols-7 gap-1 text-center">
                            <span
                                v-for="(d, i) in weekdayInitials"
                                :key="i"
                                class="py-1 text-[10px] font-semibold tracking-wider text-slate-400 uppercase"
                                >{{ d }}</span
                            >
                            <template v-for="(c, i) in cells" :key="i">
                                <span v-if="!c" />
                                <button
                                    v-else
                                    type="button"
                                    class="flex aspect-square min-h-[44px] flex-col items-center justify-start rounded-xl pt-1.5 text-[13.5px] transition-colors lg:aspect-auto lg:min-h-[78px] lg:pt-2"
                                    :class="[
                                        c === picked
                                            ? 'bg-bf-accent text-white'
                                            : byDay.get(c)
                                              ? 'bg-slate-900/[0.04] hover:bg-slate-900/[0.07]'
                                              : 'hover:bg-slate-900/[0.04]',
                                        c === TODAY &&
                                            c !== picked &&
                                            'font-semibold text-bf-accent',
                                    ]"
                                    @click="openDay(c)"
                                >
                                    <span class="tabular-nums">{{
                                        dnum(c)
                                    }}</span>
                                    <span
                                        v-if="byDay.get(c)"
                                        class="mt-auto mb-1.5 flex w-full flex-col gap-[2px] px-1.5"
                                    >
                                        <span
                                            v-for="(e, j) in byDay
                                                .get(c)!
                                                .slice(0, 3)"
                                            :key="j"
                                            class="h-[3px] w-full rounded-full"
                                            :style="{
                                                background:
                                                    c === picked
                                                        ? 'currentColor'
                                                        : kindOf(e.kind).color,
                                            }"
                                        />
                                    </span>
                                </button>
                            </template>
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-x-3 gap-y-1 px-1">
                        <span
                            v-for="k in KINDS"
                            :key="k.k"
                            class="flex items-center gap-1.5 text-[11px] text-slate-500"
                            ><span
                                class="h-2 w-2 rounded-full"
                                :style="{ background: k.color }"
                            />{{ k.label }}</span
                        >
                    </div>
                </section>

                <!-- TO COLLECT -->
                <section
                    v-else
                    class="space-y-2 lg:grid lg:grid-cols-3 lg:items-start lg:gap-3 lg:space-y-0"
                >
                    <article
                        v-for="e in shownCollect"
                        :key="e.id"
                        :class="card"
                        class="overflow-hidden !rounded-xl"
                    >
                        <button
                            type="button"
                            class="flex w-full items-start gap-3 p-4 text-left"
                            @click="e.run()"
                        >
                            <span
                                class="grid h-10 w-10 shrink-0 place-items-center rounded-xl text-white"
                                :style="{ background: kindOf(e.kind).color }"
                                ><CalendarDays class="h-4 w-4"
                            /></span>
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-[15px] font-medium"
                                    >{{ e.title }}</span
                                >
                                <span
                                    class="block text-xs text-slate-500 tabular-nums"
                                    >{{ formatDate(e.date) }} ·
                                    {{ kindOf(e.kind).label }}</span
                                >
                                <span
                                    class="block truncate text-xs text-slate-500"
                                    >{{ e.sub }}</span
                                >
                                <b class="mt-1 block text-sm tabular-nums">{{
                                    formatFCFA(e.amount ?? 0)
                                }}</b>
                            </span>
                        </button>
                        <div class="grid grid-cols-2 border-t border-slate-100">
                            <button
                                type="button"
                                class="h-10 text-[13px] text-slate-500 hover:bg-slate-50"
                                @click="
                                    pushToast(
                                        'Reminder sent',
                                        `${e.title} was notified by SMS & email`,
                                        'amber',
                                    )
                                "
                            >
                                {{ $t('Send reminder') }}
                            </button>
                            <button
                                type="button"
                                class="h-10 border-l border-slate-100 text-[13px] font-semibold text-bf-accent hover:bg-blue-50"
                                @click="e.run()"
                            >
                                {{ $t('Record payment') }}
                            </button>
                        </div>
                    </article>
                    <div
                        v-if="!toCollect.length"
                        :class="card"
                        class="px-6 py-12 text-center lg:col-span-full"
                    >
                        <Check class="mx-auto h-6 w-6 text-emerald-500" />
                        <p class="mt-3 text-[15px] font-medium">
                            {{ $t('Nothing to collect.') }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $t('Every invoice is settled.') }}
                        </p>
                    </div>
                </section>
                <PaginationComponent
                    v-if="tab === 'collect' && toCollect.length > PER"
                    :current-page="collectPage"
                    :total-pages="Math.ceil(toCollect.length / PER)"
                    :total-items="toCollect.length"
                    :items-per-page="PER"
                    class="mt-3"
                    @change-page="collectPage = $event"
                />
            </div>

            <!-- Desktop rail: jump to any day, and what is waiting -->
            <aside
                v-if="tab === 'day'"
                class="mt-4 hidden space-y-4 lg:mt-0 lg:block"
            >
                <div class="p-4">
                    <div class="mb-2 flex items-center justify-between">
                        <button
                            type="button"
                            class="grid h-8 w-8 place-items-center rounded-xl hover:bg-slate-900/[0.06]"
                            :aria-label="$t('Previous month')"
                            @click="shiftMonth(-1)"
                        >
                            <ChevronLeft class="h-3.5 w-3.5" />
                        </button>
                        <p class="text-[13.5px] font-medium">
                            {{ monthLabel }}
                        </p>
                        <button
                            type="button"
                            class="grid h-8 w-8 place-items-center rounded-xl hover:bg-slate-900/[0.06]"
                            :aria-label="$t('Next month')"
                            @click="shiftMonth(1)"
                        >
                            <ChevronRight class="h-3.5 w-3.5" />
                        </button>
                    </div>
                    <div class="grid grid-cols-7 gap-0.5 text-center">
                        <span
                            v-for="(d, i) in weekdayInitials"
                            :key="i"
                            class="py-1 text-[9px] font-semibold tracking-wider text-slate-400 uppercase"
                            >{{ d }}</span
                        >
                        <template v-for="(c, i) in cells" :key="i">
                            <span v-if="!c" />
                            <button
                                v-else
                                type="button"
                                class="relative grid aspect-square place-items-center rounded-lg text-[12px] transition-colors"
                                :class="[
                                    c === picked
                                        ? 'bg-bf-accent text-white'
                                        : 'hover:bg-slate-900/[0.06]',
                                    c === TODAY &&
                                        c !== picked &&
                                        'font-semibold text-bf-accent',
                                ]"
                                @click="picked = c"
                            >
                                <span class="tabular-nums">{{ dnum(c) }}</span>
                                <span
                                    v-if="byDay.get(c)"
                                    class="absolute bottom-[3px] h-1 w-1 rounded-full"
                                    :style="{
                                        background:
                                            c === picked
                                                ? 'currentColor'
                                                : kindOf(byDay.get(c)![0]!.kind)
                                                      .color,
                                    }"
                                />
                            </button>
                        </template>
                    </div>
                    <button
                        type="button"
                        class="mt-3 w-full rounded-lg py-1.5 text-center text-xs font-medium text-bf-accent hover:bg-slate-900/[0.05]"
                        @click="toToday"
                    >
                        {{ $t('Back to today') }}
                    </button>
                </div>

                <div class="p-4">
                    <div class="flex items-center justify-between">
                        <p
                            class="text-[9px] font-semibold tracking-wider text-slate-500 uppercase"
                        >
                            {{ $t('To collect') }}
                        </p>
                        <button
                            v-if="toCollect.length"
                            type="button"
                            class="text-xs font-medium text-bf-accent"
                            @click="tab = 'collect'"
                        >
                            {{ $t('See all') }}
                        </button>
                    </div>
                    <ul v-if="toCollect.length" class="mt-2 space-y-1">
                        <li v-for="e in toCollect.slice(0, 3)" :key="e.id">
                            <button
                                type="button"
                                class="flex w-full items-center gap-2.5 rounded-lg px-1.5 py-1.5 text-left hover:bg-slate-900/[0.05]"
                                @click="e.run()"
                            >
                                <span
                                    class="h-6 w-1 shrink-0 rounded-full"
                                    :style="{
                                        background: kindOf(e.kind).color,
                                    }"
                                />
                                <span class="min-w-0 flex-1"
                                    ><span class="block truncate text-[13px]">{{
                                        e.title
                                    }}</span
                                    ><span
                                        class="block truncate text-[11px] text-slate-500 tabular-nums"
                                        >{{ formatFCFA(e.amount ?? 0) }} ·
                                        {{ formatDate(e.date) }}</span
                                    ></span
                                >
                            </button>
                        </li>
                    </ul>
                    <p v-else class="mt-2 text-[12.5px] text-slate-500">
                        {{ $t('Nothing waiting to be collected.') }}
                    </p>
                </div>
            </aside>
        </div>
    </div>
</template>
