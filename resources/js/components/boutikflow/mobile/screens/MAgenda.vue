<script setup lang="ts">
import { dateLocale } from '@/lib/dateLocale';
import {
    CalendarDays,
    Check,
    ChevronLeft,
    ChevronRight,
    Download,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import MPage from '../MPage.vue';
import { AGENDA_KINDS, kindOf, useAgendaEvents } from '../agenda';
import type { AgendaEv, AgendaKindKey } from '../agenda';
import { openSheet, push, vibrate } from '../nav';
import { TODAY, daysBetween, formatDate } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

const { state, pushToast } = useBoutikFlowStore();
const allEvents = useAgendaEvents();

const TABS = [
    ['day', 'Day'],
    ['week', 'Week'],
    ['month', 'Month'],
    ['collect', 'To collect'],
] as const;
type Tab = (typeof TABS)[number][0];
const tab = ref<Tab>('day');
const picked = ref(TODAY);
const kindFilter = ref<'all' | AgendaKindKey>('all');
const showLeases = ref(true);

const at = (iso: string) => new Date(iso + 'T12:00:00');
const toIso = (d: Date) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const addDays = (iso: string, n: number) => {
    const d = at(iso);
    d.setDate(d.getDate() + n);
    return toIso(d);
};
const dnum = (iso: string) => at(iso).getDate();
const mondayOf = (iso: string) => addDays(iso, -((at(iso).getDay() + 6) % 7));
const rel = (iso: string) => {
    const n = daysBetween(TODAY, iso);
    return n === 0
        ? 'Today'
        : n === 1
          ? 'Tomorrow'
          : n === -1
            ? 'Yesterday'
            : '';
};

const all = computed(() =>
    allEvents.value.filter(
        (e) =>
            showLeases.value ||
            (e.kind !== 'lease_end' && e.kind !== 'lease_start'),
    ),
);
const data = computed(() =>
    all.value.filter(
        (e) => kindFilter.value === 'all' || e.kind === kindFilter.value,
    ),
);
const byDay = computed(() => {
    const m = new Map<string, AgendaEv[]>();
    for (const e of data.value)
        (m.get(e.date) ?? m.set(e.date, []).get(e.date)!).push(e);
    return m;
});
const kindCount = (k: 'all' | AgendaKindKey) =>
    all.value.filter((e) => k === 'all' || e.kind === k).length;

const order: AgendaKindKey[] = [
    'overdue',
    'due',
    'paid',
    'lease_end',
    'lease_start',
];
const dayList = computed(() =>
    [...(byDay.value.get(picked.value) ?? [])].sort(
        (a, b) => order.indexOf(a.kind) - order.indexOf(b.kind),
    ),
);
const week = computed(() =>
    Array.from({ length: 7 }, (_, i) => addDays(mondayOf(picked.value), i)),
);
const toCollect = computed(() =>
    allEvents.value
        .filter((e) => e.kind === 'overdue' || e.kind === 'due')
        .sort((a, b) => (a.date < b.date ? -1 : 1)),
);
const collectList = computed(() =>
    toCollect.value.filter(
        (x) => kindFilter.value === 'all' || x.kind === kindFilter.value,
    ),
);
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
const todayCount = computed(
    () => all.value.filter((e) => e.date === TODAY).length,
);

const cursor = ref({ y: 2026, m: 11 });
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
    vibrate(4);
    const d = new Date(cursor.value.y, cursor.value.m + n, 1);
    cursor.value = { y: d.getFullYear(), m: d.getMonth() };
};
const shiftWeek = (n: number) => {
    vibrate(4);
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
    cursor.value = { y: 2026, m: 11 };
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
const wd = (d: string) =>
    at(d).toLocaleDateString(dateLocale(), { weekday: 'short' });

const run = (e: AgendaEv) => {
    if (e.go.type === 'invoice') openSheet('PaySheet', { invoiceId: e.go.id });
    else if (e.go.type === 'receipt') push('MReceiptDetail', { id: e.go.id });
    else push('MShopDetail', { id: e.go.id });
};
const open = (e: AgendaEv) => push('MAgendaDetail', { id: e.id });

const syncCalendar = () => {
    const stamp = (d: string) => d.replace(/-/g, '');
    const lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//BoutikFlow//Agenda//EN',
    ];
    for (const e of all.value)
        lines.push(
            'BEGIN:VEVENT',
            `UID:${e.id}@boutikflow`,
            `DTSTAMP:${stamp(TODAY)}T000000Z`,
            `DTSTART;VALUE=DATE:${stamp(e.date)}`,
            `SUMMARY:${kindOf(e.kind).short} — ${e.title}`,
            `DESCRIPTION:${e.sub}`,
            'END:VEVENT',
        );
    lines.push('END:VCALENDAR');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(
        new Blob([lines.join('\r\n')], { type: 'text/calendar' }),
    );
    a.download = 'boutikflow-agenda.ics';
    a.click();
    pushToast('Calendar exported', 'boutikflow-agenda.ics', 'indigo');
};
const card =
    'rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
const stat =
    'shrink-0 rounded-xl bg-white px-3 py-2 text-left shadow-[0_1px_2px_rgba(0,0,0,.05)]';
</script>

<template>
    <MPage :title="$t('Agenda')">
        <template #trailing>
            <button
                class="grid size-10 place-items-center rounded-full active:bg-black/10"
                :aria-label="$t('Sync calendar')"
                @click="syncCalendar"
            >
                <Download :size="22" :stroke-width="2.1" />
            </button>
        </template>

        <!-- Stats -->
        <div class="no-scrollbar flex gap-2 overflow-x-auto px-4 pb-3">
            <button :class="stat" @click="tab = 'collect'">
                <span class="block text-[11px] text-[#737373]">{{
                    $t('To collect')
                }}</span
                ><b class="text-[14px] tabular-nums">{{
                    formatFCFA(toCollectSum)
                }}</b>
            </button>
            <button
                :class="stat"
                @click="
                    toToday();
                    tab = 'day';
                "
            >
                <span class="block text-[11px] text-[#737373]">{{
                    $t('Today')
                }}</span
                ><b class="text-[14px] tabular-nums">{{ todayCount }}</b>
            </button>
            <button
                :class="stat"
                @click="
                    toToday();
                    tab = 'week';
                "
            >
                <span class="block text-[11px] text-[#737373]">{{
                    $t('This week')
                }}</span
                ><b class="text-[14px] tabular-nums">{{ thisWeek.length }}</b>
            </button>
            <button
                :class="stat"
                @click="
                    kindFilter = 'overdue';
                    tab = 'collect';
                "
            >
                <span class="block text-[11px] text-[#737373]">{{
                    $t('Overdue')
                }}</span
                ><b
                    class="text-[14px] tabular-nums"
                    :class="overdueCount ? 'text-[#ef4444]' : 'text-[#65a30d]'"
                    >{{ overdueCount }}</b
                >
            </button>
            <button :class="stat" @click="tab = 'month'">
                <span class="block text-[11px] text-[#737373]"
                    >{{ $t('Lease ends') }} · 90d</span
                ><b class="text-[14px] text-[#5856D6] tabular-nums">{{
                    leaseSoon.length
                }}</b>
            </button>
        </div>

        <!-- M3 tabs -->
        <div role="tablist" class="flex border-b border-[#e5e5e5]">
            <button
                v-for="t in TABS"
                :key="t[0]"
                role="tab"
                :aria-selected="tab === t[0]"
                class="m-ripple relative h-12 flex-1 px-1 text-[14px] font-medium whitespace-nowrap transition-colors"
                :class="tab === t[0] ? 'text-[#0071e3]' : 'text-[#737373]'"
                @click="tab = t[0]"
            >
                {{ $t(t[1])
                }}<i
                    v-if="tab === t[0]"
                    class="absolute inset-x-3 bottom-0 h-[3px] rounded-t-full bg-[#0071e3]"
                />
            </button>
        </div>

        <!-- Kind chips -->
        <div
            class="no-scrollbar flex items-center gap-2 overflow-x-auto px-4 py-3"
        >
            <button
                v-for="k in [
                    { k: 'all', label: 'Everything', color: '' },
                    ...AGENDA_KINDS,
                ]"
                :key="k.k"
                type="button"
                class="flex h-8 shrink-0 items-center gap-1.5 rounded-lg px-3 text-[13px] font-medium transition-colors"
                :class="
                    kindFilter === k.k
                        ? 'bg-[#0071e3]/10 text-[#0071e3] shadow-[inset_0_0_0_1px_rgba(0,113,227,.35)]'
                        : 'bg-white text-[#44474e] shadow-[inset_0_0_0_1px_rgba(0,0,0,.1)]'
                "
                :aria-pressed="kindFilter === k.k"
                @click="kindFilter = k.k as 'all' | AgendaKindKey"
            >
                <i
                    v-if="k.color"
                    class="size-2 rounded-full"
                    :style="{ background: k.color }"
                />{{ $t(k.label)
                }}<span class="text-[11.5px] tabular-nums opacity-60">{{
                    kindCount(k.k as 'all' | AgendaKindKey)
                }}</span>
            </button>
            <button
                type="button"
                class="flex h-8 shrink-0 items-center gap-1.5 rounded-lg px-3 text-[13px] font-medium shadow-[inset_0_0_0_1px_rgba(0,0,0,.1)]"
                :class="
                    showLeases
                        ? 'bg-[#5856D6]/10 text-[#5856D6]'
                        : 'bg-white text-[#737373]'
                "
                :aria-pressed="showLeases"
                @click="showLeases = !showLeases"
            >
                <i
                    class="size-2 rounded-full border-2"
                    :style="{
                        borderColor: '#5856D6',
                        background: showLeases ? '#5856D6' : 'transparent',
                    }"
                />{{ $t('Lease milestones') }}
            </button>
        </div>

        <section class="px-4 pb-4">
            <!-- DAY -->
            <template v-if="tab === 'day'">
                <div class="mb-1 flex items-center gap-1">
                    <button
                        class="grid size-10 place-items-center rounded-full active:bg-black/10"
                        :aria-label="$t('Previous day')"
                        @click="picked = addDays(picked, -1)"
                    >
                        <ChevronLeft :size="20" />
                    </button>
                    <p class="min-w-0 flex-1 text-center text-[15px]">
                        <b>{{ rel(picked) ? `${$t(rel(picked))} · ` : '' }}</b
                        ><span class="text-[#737373]">{{ pickedLabel }}</span>
                    </p>
                    <button
                        class="grid size-10 place-items-center rounded-full active:bg-black/10"
                        :aria-label="$t('Next day')"
                        @click="picked = addDays(picked, 1)"
                    >
                        <ChevronRight :size="20" />
                    </button>
                </div>
                <div
                    class="mb-2 flex items-center justify-between px-1 text-[12.5px] text-[#737373]"
                >
                    <span v-if="dayList.length" class="tabular-nums"
                        >{{ dayList.length }}
                        {{
                            dayList.length === 1 ? $t('event') : $t('events')
                        }}</span
                    ><span v-else />
                    <button
                        class="font-semibold text-[#0071e3]"
                        @click="toToday"
                    >
                        {{ $t('Today') }}
                    </button>
                </div>
                <div v-if="dayList.length" class="flex flex-col gap-2">
                    <button
                        v-for="e in dayList"
                        :key="e.id"
                        :class="card"
                        class="m-ripple flex w-full items-stretch gap-3 px-3.5 py-3 text-left active:bg-black/[.03]"
                        @click="open(e)"
                    >
                        <span
                            class="w-1 shrink-0 rounded-full"
                            :style="{ background: kindOf(e.kind).color }"
                        />
                        <span class="min-w-0 flex-1">
                            <span
                                class="flex items-center justify-between gap-3"
                                ><span class="truncate text-[15px] font-bold">{{
                                    e.title
                                }}</span
                                ><b
                                    v-if="e.amount"
                                    class="shrink-0 text-[13.5px] tabular-nums"
                                    >{{ formatFCFA(e.amount) }}</b
                                ></span
                            >
                            <span
                                class="mt-0.5 block truncate text-[12.5px] text-[#737373]"
                                ><b
                                    class="font-semibold"
                                    :style="{ color: kindOf(e.kind).color }"
                                    >{{ $t(kindOf(e.kind).label) }}</b
                                >
                                · {{ e.sub }}</span
                            >
                        </span>
                    </button>
                </div>
                <div
                    v-else
                    :class="card"
                    class="flex flex-col items-center px-6 py-12 text-center"
                >
                    <span
                        class="grid size-12 place-items-center rounded-full bg-[#f0f0f2] text-[#737373]"
                        ><CalendarDays :size="22"
                    /></span>
                    <span class="mt-3 text-[15px] font-bold">{{
                        $t('A free day.')
                    }}</span>
                    <span class="mt-1 text-[12.5px] text-[#737373]">{{
                        $t('No rent due, payments or lease milestones on :a.', {
                            a: String(formatDate(picked)),
                        })
                    }}</span>
                </div>
            </template>

            <!-- WEEK -->
            <template v-else-if="tab === 'week'">
                <div class="mb-2 flex items-center justify-between">
                    <button
                        class="grid size-10 place-items-center rounded-full active:bg-black/10"
                        :aria-label="$t('Previous week')"
                        @click="shiftWeek(-1)"
                    >
                        <ChevronLeft :size="20" />
                    </button>
                    <p class="text-[14px] tabular-nums">{{ weekLabel }}</p>
                    <button
                        class="grid size-10 place-items-center rounded-full active:bg-black/10"
                        :aria-label="$t('Next week')"
                        @click="shiftWeek(1)"
                    >
                        <ChevronRight :size="20" />
                    </button>
                </div>
                <div
                    :class="card"
                    class="divide-y divide-[#f0f0f2] overflow-hidden"
                >
                    <div
                        v-for="d in week"
                        :key="d"
                        class="flex gap-3 px-3 py-2.5"
                    >
                        <button
                            class="flex w-10 shrink-0 flex-col items-center pt-0.5"
                            @click="openDay(d)"
                        >
                            <span
                                class="text-[10px] tracking-wider text-[#737373] uppercase"
                                >{{ wd(d) }}</span
                            >
                            <span
                                class="grid size-8 place-items-center rounded-full text-[15px] tabular-nums"
                                :class="
                                    d === TODAY ? 'bg-[#0071e3] text-white' : ''
                                "
                                >{{ dnum(d) }}</span
                            >
                        </button>
                        <div class="min-w-0 flex-1 space-y-1.5">
                            <button
                                v-for="e in byDay.get(d) ?? []"
                                :key="e.id"
                                class="flex w-full items-center gap-2.5 rounded-xl bg-[#f5f5f7] px-2.5 py-2 text-left active:bg-black/10"
                                @click="open(e)"
                            >
                                <span
                                    class="h-6 w-1 shrink-0 rounded-full"
                                    :style="{
                                        background: kindOf(e.kind).color,
                                    }"
                                />
                                <span class="min-w-0 flex-1"
                                    ><span
                                        class="block truncate text-[13px] font-medium"
                                        >{{ e.title }}</span
                                    ><span
                                        class="block truncate text-[11px] text-[#737373]"
                                        >{{ $t(kindOf(e.kind).label)
                                        }}<template v-if="e.amount">
                                            ·
                                            {{ formatFCFA(e.amount) }}</template
                                        ></span
                                    ></span
                                >
                            </button>
                            <p
                                v-if="!byDay.get(d)"
                                class="pt-2 text-xs text-[#d4d4d4]"
                            >
                                —
                            </p>
                        </div>
                    </div>
                </div>
            </template>

            <!-- MONTH -->
            <template v-else-if="tab === 'month'">
                <div :class="card" class="p-3">
                    <div class="mb-2 flex items-center justify-between">
                        <button
                            class="grid size-10 place-items-center rounded-full active:bg-black/10"
                            :aria-label="$t('Previous month')"
                            @click="shiftMonth(-1)"
                        >
                            <ChevronLeft :size="20" />
                        </button>
                        <p class="text-[15px] font-bold">
                            {{ monthLabel }}
                            <span
                                class="text-xs font-normal text-[#737373] tabular-nums"
                                >· {{ monthCount }}</span
                            >
                        </p>
                        <button
                            class="grid size-10 place-items-center rounded-full active:bg-black/10"
                            :aria-label="$t('Next month')"
                            @click="shiftMonth(1)"
                        >
                            <ChevronRight :size="20" />
                        </button>
                    </div>
                    <div class="grid grid-cols-7 gap-1 text-center">
                        <span
                            v-for="(d, i) in [
                                'M',
                                'T',
                                'W',
                                'T',
                                'F',
                                'S',
                                'S',
                            ]"
                            :key="i"
                            class="py-1 text-[10px] font-semibold tracking-wider text-[#a3a3a3]"
                            >{{ d }}</span
                        >
                        <template v-for="(c, i) in cells" :key="i">
                            <span v-if="!c" />
                            <button
                                v-else
                                type="button"
                                class="flex aspect-square flex-col items-center justify-start rounded-xl pt-1.5 text-[13.5px] transition-colors"
                                :class="[
                                    c === picked
                                        ? 'bg-[#0071e3] text-white'
                                        : byDay.get(c)
                                          ? 'bg-[#f5f5f7]'
                                          : '',
                                    c === TODAY && c !== picked
                                        ? 'font-bold text-[#0071e3]'
                                        : '',
                                ]"
                                @click="openDay(c)"
                            >
                                <span class="tabular-nums">{{ dnum(c) }}</span>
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
                        v-for="k in AGENDA_KINDS"
                        :key="k.k"
                        class="flex items-center gap-1.5 text-[11px] text-[#737373]"
                        ><i
                            class="size-2 rounded-full"
                            :style="{ background: k.color }"
                        />{{ $t(k.label) }}</span
                    >
                </div>
            </template>

            <!-- TO COLLECT -->
            <template v-else>
                <div class="flex flex-col gap-2">
                    <article
                        v-for="e in collectList"
                        :key="e.id"
                        :class="card"
                        class="overflow-hidden"
                    >
                        <button
                            class="flex w-full items-start gap-3 p-3.5 text-left active:bg-black/[.03]"
                            @click="open(e)"
                        >
                            <span
                                class="grid size-10 shrink-0 place-items-center rounded-xl text-white"
                                :style="{ background: kindOf(e.kind).color }"
                                ><CalendarDays :size="18"
                            /></span>
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-[15px] font-bold"
                                    >{{ e.title }}</span
                                >
                                <span
                                    class="block text-[12px] text-[#737373] tabular-nums"
                                    >{{ formatDate(e.date) }} ·
                                    {{ $t(kindOf(e.kind).label) }}</span
                                >
                                <span
                                    class="block truncate text-[12px] text-[#737373]"
                                    >{{ e.sub }}</span
                                >
                            </span>
                            <b class="shrink-0 text-[14px] tabular-nums">{{
                                formatFCFA(e.amount ?? 0)
                            }}</b>
                        </button>
                        <div class="grid grid-cols-2 border-t border-[#f0f0f2]">
                            <button
                                class="h-11 text-[13.5px] text-[#737373] active:bg-black/5"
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
                                class="h-11 border-l border-[#f0f0f2] text-[13.5px] font-semibold text-[#0071e3] active:bg-[#0071e3]/10"
                                @click="run(e)"
                            >
                                {{ $t('Record payment') }}
                            </button>
                        </div>
                    </article>
                </div>
                <div
                    v-if="!collectList.length"
                    :class="card"
                    class="px-6 py-12 text-center"
                >
                    <Check class="mx-auto text-[#34C759]" :size="26" />
                    <p class="mt-3 text-[15px] font-bold">
                        {{ $t('Nothing to collect.') }}
                    </p>
                    <p class="mt-1 text-[12.5px] text-[#737373]">
                        {{ $t('Every invoice is settled.') }}
                    </p>
                </div>
            </template>
        </section>
    </MPage>
</template>
