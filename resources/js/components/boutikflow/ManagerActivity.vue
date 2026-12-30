<script lang="ts">
/** One row of the activity log, as the server sends it. */
export type ActivityEvent = {
    id: number;
    at: string;
    kind: 'payment' | 'invoice' | 'lease' | 'shop' | 'issue' | 'operation';
    title: string;
    by: string;
    shop: string;
    tenant: string;
    amount: number | null;
    ref: string;
    action: string;
    issueId: number | null;
    changes: Record<string, { from: unknown; to: unknown }> | null;
    internal: boolean;
};
</script>

<script setup lang="ts">
import { tr } from '@/lib/locale';
import { trans, transChoice } from 'laravel-vue-i18n';
import {
    Banknote,
    CalendarDays,
    ChevronDown,
    Store,
    User,
    Download,
    Receipt,
    Search,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    TODAY,
    btnGhost,
    btnPrimary,
    card,
    daysBetween,
    formatDate,
    inputCls,
} from './shared';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import PaginationComponent from './PaginationComponent.vue';
import StatStrip from './StatStrip.vue';
import ActivityIssueSummary, { type IssueInfo } from './ActivityIssueSummary.vue';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const { state, getTenantById, pushToast, openPaymentDrawer } =
    useBoutikFlowStore();
const payNext = () => {
    const i = [...state.invoices]
        .filter((x) => x.amountDue > x.amountPaid)
        .sort((a, b) => (a.dueDate < b.dueDate ? -1 : 1))[0];
    if (i) openPaymentDrawer(i.id);
    else pushToast('Nothing to collect', 'All invoices are settled', 'emerald');
};
type Kind = 'payment' | 'invoice' | 'lease' | 'shop' | 'issue' | 'operation';
type Ev = {
    at: string;
    kind: Kind;
    title: string;
    who: string; // the user who did it
    tenant: string;
    shop: string;
    amount?: number;
    ref: string;
    id: number;
    action: string;
    issueId: number | null;
    changes: ActivityEvent['changes'];
    internal: boolean;
};

const props = defineProps<{ entries: ActivityEvent[]; issues?: Record<number, IssueInfo> }>();

const KINDS: { k: Kind; label: string; color: string }[] = [
    { k: 'payment', label: 'Payments', color: '#34C759' },
    { k: 'invoice', label: 'Invoices', color: '#FF9500' },
    { k: 'lease', label: 'Leases', color: '#5856D6' },
    { k: 'shop', label: 'Shops & zones', color: '#0071E3' },
    { k: 'issue', label: 'Issues', color: '#FF3B30' },
    { k: 'operation', label: 'Operations', color: '#8e8e93' },
];
const colorOf = (k: Kind) => KINDS.find((x) => x.k === k)!.color;
const labelOf = (k: Kind) => KINDS.find((x) => x.k === k)!.label;

// Every row comes from the activity log table.
const events = computed<Ev[]>(() =>
    props.entries.map((e) => ({
        at: e.at,
        kind: e.kind,
        title: e.title,
        who: e.by,
        tenant: e.tenant,
        shop: e.shop || '—',
        amount: e.amount ?? undefined,
        ref: e.ref,
        id: e.id,
        action: e.action,
        issueId: e.issueId,
        changes: e.changes,
        internal: e.internal,
    })),
);
// Full history of the issue an event belongs to (newest log rows only)
const issueOf = (e: Ev) => (e.issueId ? props.issues?.[e.issueId] : undefined);
const issueHistory = (e: Ev) =>
    events.value
        .filter((x) => x.issueId === e.issueId)
        .map((x) => ({ at: x.at, by: x.who, action: x.action, title: x.title, changes: x.changes, internal: x.internal, current: x.id === e.id }));

const kind = ref<'all' | Kind>('all');
const q = ref('');
const page = ref(1);
const PER = 8;

const showFilters = ref(false);
const tenantF = ref('');
const shopF = ref('');
const fromF = ref('');
const toF = ref('');
const tenantOpts = computed(() =>
    [...new Set(events.value.map((e) => e.who))].sort(),
);
const shopOpts = computed(() =>
    [...new Set(events.value.map((e) => e.shop))].sort(),
);
const activeFilterCount = computed(
    () =>
        [tenantF.value, shopF.value, fromF.value, toF.value].filter(Boolean)
            .length,
);
const resetFilters = () => {
    tenantF.value = shopF.value = fromF.value = toF.value = '';
    q.value = '';
    kind.value = 'all';
    page.value = 1;
};
const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return events.value.filter(
        (e) =>
            (kind.value === 'all' || e.kind === kind.value) &&
            (!tenantF.value || e.who === tenantF.value) &&
            (!shopF.value || e.shop === shopF.value) &&
            (!fromF.value || e.at.slice(0, 10) >= fromF.value) &&
            (!toF.value || e.at.slice(0, 10) <= toF.value) &&
            (!s ||
                `${e.title} ${e.who} ${e.tenant} ${e.shop} ${e.ref}`
                    .toLowerCase()
                    .includes(s)),
    );
});
watch([tenantF, shopF, fromF, toF], () => {
    page.value = 1;
});
const pages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / PER)),
);
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
const count = (k: Kind) => events.value.filter((e) => e.kind === k).length;
const within = (days: number) =>
    events.value.filter((e) => {
        const n = daysBetween(e.at, TODAY);
        return n >= 0 && n <= days;
    }).length;
const collected = computed(() =>
    events.value
        .filter((e) => e.kind === 'payment')
        .reduce((a, e) => a + (e.amount ?? 0), 0),
);

const expanded = ref<Set<string>>(new Set());
const key = (e: Ev) => `${e.kind}|${e.ref}|${e.at}`;
const toggle = (e: Ev) => {
    const n = new Set(expanded.value);
    n.has(key(e)) ? n.delete(key(e)) : n.add(key(e));
    expanded.value = n;
};
const ago = (iso: string) => {
    const n = daysBetween(iso, TODAY);
    return n === 0
        ? trans('today')
        : n > 0
          ? transChoice(':a day ago|:a days ago', n, { a: String(n) })
          : transChoice('in :a day|in :a days', -n, { a: String(-n) });
};
const selected = ref<Set<string>>(new Set());
const allKeys = computed(() => filtered.value.map(key));
const isAll = computed(
    () =>
        allKeys.value.length > 0 &&
        allKeys.value.every((k) => selected.value.has(k)),
);
const some = computed(() => selected.value.size > 0);
const toggleSel = (e: Ev) => {
    const n = new Set(selected.value);
    n.has(key(e)) ? n.delete(key(e)) : n.add(key(e));
    selected.value = n;
};
const toggleAll = () => {
    selected.value = isAll.value ? new Set() : new Set(allKeys.value);
};
const selectedEvents = computed(() =>
    events.value.filter((e) => selected.value.has(key(e))),
);
const selectedTotal = computed(() =>
    selectedEvents.value.reduce((a, e) => a + (e.amount ?? 0), 0),
);
// What the person behind an event has been doing overall
const actorStats = (e: Ev) => {
    const mine = events.value.filter((x) => x.who === e.who);
    const mix = KINDS.map((x) => ({ k: x.k, n: mine.filter((m) => m.kind === x.k).length }))
        .filter((m) => m.n)
        .sort((a, b) => b.n - a.n)
        .map((m) => ({ ...m, pct: Math.round((m.n / mine.length) * 100) }));
    const ago = (x: Ev) => daysBetween(x.at, TODAY);
    return {
        total: mine.length,
        today: mine.filter((x) => ago(x) === 0).length,
        week: mine.filter((x) => ago(x) >= 0 && ago(x) <= 7).length,
        mix,
        last: mine.reduce((a, x) => (x.at > a ? x.at : a), mine[0]?.at ?? e.at),
    };
};
const related = (e: Ev) =>
    events.value
        .filter((x) => x.shop === e.shop && key(x) !== key(e))
        .slice(0, 4);
const tenantTotals = (e: Ev) => {
    const inv = state.invoices.filter(
        (i) => {
            const t = getTenantById(i.tenantId);
            // Older log lines name the company.
            return !!t && [t.contactName, t.businessName].includes(e.tenant);
        },
    );
    const due = inv.reduce((a, i) => a + i.amountDue, 0);
    const paid = inv.reduce((a, i) => a + i.amountPaid, 0);
    return {
        due,
        paid,
        pct: due ? Math.min(100, Math.round((paid / due) * 100)) : 0,
    };
};
const setKind = (k: 'all' | Kind) => {
    kind.value = k;
    page.value = 1;
    expanded.value = new Set();
};

const exportCsv = (onlySelected = false) => {
    const src = onlySelected === true ? selectedEvents.value : filtered.value;
    const csv = [
        ['Date', 'Type', 'Event', 'User', 'Shop', 'Amount', 'Reference'],
        ...src.map((e) => [
            e.at,
            labelOf(e.kind),
            e.title,
            e.who,
            e.shop,
            e.amount ?? '',
            e.ref,
        ]),
    ]
        .map((r) => r.map((c) => `"${tr(c)}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = 'boutikflow-activity.csv';
    a.click();
    pushToast('Activity exported', 'boutikflow-activity.csv', 'indigo');
};
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
                >
                    {{ $t('Audit trail') }}
                </p>
                <h1
                    class="text-[28px] font-semibold tracking-tight text-slate-900"
                >
                    {{ $t('Activity Log') }}
                </h1>
                <p class="text-sm text-slate-500">
                    {{ $t('Everything that happened across your portfolio') }}
                </p>
            </div>
            <div class="flex gap-2">
                <button
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="exportCsv()"
                >
                    <Download class="h-4 w-4" />{{ $t('Export') }}
                </button>
                <button
                    :class="btnPrimary"
                    class="!rounded-xl"
                    @click="payNext()"
                >
                    <Banknote class="h-4 w-4" />{{ $t('Record payment') }}
                </button>
            </div>
        </div>

        <StatStrip
            :lead="{ label: 'Collected in log', value: formatFCFA(collected) }"
            :items="[
                { label: 'Total events', value: events.length },
                { label: 'Last 30 days', value: within(30) },
                {
                    label: 'Payments',
                    value: count('payment'),
                    tone: 'text-emerald-600',
                    onClick: () => setKind('payment'),
                },
                {
                    label: 'Invoices',
                    value: count('invoice'),
                    tone: 'text-amber-600',
                    onClick: () => setKind('invoice'),
                },
            ]"
        />

        <!-- Breakdown bar on canvas -->
        <div>
            <p
                class="mb-2 text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
            >
                {{ $t('Event breakdown') }}
            </p>
            <div
                class="flex h-2 w-full overflow-hidden rounded-full bg-slate-200/70"
            >
                <button
                    v-for="k in KINDS"
                    :key="k.k"
                    type="button"
                    class="h-full transition-opacity"
                    :style="{
                        background: k.color,
                        width:
                            Math.max(
                                events.length
                                    ? (count(k.k) / events.length) * 100
                                    : 0,
                                1,
                            ) + '%',
                    }"
                    :class="kind !== 'all' && kind !== k.k ? 'opacity-25' : ''"
                    @click="setKind(kind === k.k ? 'all' : k.k)"
                />
            </div>
        </div>

        <!-- Title + search -->
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{ $t('Portfolio events') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{ $t('Click an event to see its details.') }}
                </p>
            </div>
            <div class="relative w-full sm:w-80">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                />
                <input
                    v-model="q"
                    :class="inputCls"
                    class="!pl-9"
                    :placeholder="$t('User, tenant, shop, reference…')"
                    @input="page = 1"
                />
            </div>
        </div>

        <!-- One full-width card with the table -->
        <section :class="card" class="w-full overflow-hidden">
            <div
                class="flex flex-wrap items-center gap-1 border-b border-slate-100 px-3.5"
            >
                <button
                    v-for="k in [
                        { k: 'all', label: 'All', color: '' },
                        ...KINDS,
                    ]"
                    :key="k.k"
                    class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                    :class="
                        kind === k.k
                            ? 'text-slate-900'
                            : 'text-slate-500 hover:text-slate-800'
                    "
                    @click="setKind(k.k as 'all' | Kind)"
                >
                    <i
                        v-if="k.color"
                        class="h-2 w-2 rounded-full"
                        :style="{ background: k.color }"
                    />{{ $tr(k.label) }}
                    <span
                        class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                        >{{
                            k.k === 'all' ? events.length : count(k.k as Kind)
                        }}</span
                    >
                    <span
                        v-if="kind === k.k"
                        class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                    />
                </button>
                <button
                    type="button"
                    class="ml-auto flex h-8 items-center gap-1.5 px-1 text-[12.5px] font-medium whitespace-nowrap transition"
                    :class="
                        showFilters
                            ? 'text-bf-accent'
                            : 'text-slate-600 hover:text-slate-900'
                    "
                    @click="showFilters = !showFilters"
                >
                    {{ $t('Sort & filter') }}
                    <span
                        v-if="activeFilterCount"
                        class="grid h-[18px] min-w-[18px] place-items-center rounded-full bg-bf-accent px-1 text-[10.5px] font-semibold text-white"
                        >{{ activeFilterCount }}</span
                    >
                    <ChevronDown
                        class="h-4 w-4 transition-transform duration-300"
                        :class="showFilters ? 'rotate-180' : ''"
                    />
                </button>
            </div>

            <Transition name="bf-fade">
                <div
                    v-if="showFilters"
                    class="border-b border-slate-100 bg-slate-50/70 px-6 py-4"
                >
                    <div class="flex flex-wrap items-end gap-x-5 gap-y-4">
                        <div class="w-56">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                
                                >{{ $t('User') }}</label
                            >
                            <div class="relative">
                                <User
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><select
                                    v-model="tenantF"
                                    :class="inputCls"
                                    class="!pl-9"
                                >
                                    <option value="">
                                        {{ $t('All users') }}
                                    </option>
                                    <option
                                        v-for="t in tenantOpts"
                                        :key="t"
                                        :value="t"
                                    >
                                        {{ $tr(t) }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div class="w-40">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('Shop') }}</label
                            >
                            <div class="relative">
                                <Store
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><select
                                    v-model="shopF"
                                    :class="inputCls"
                                    class="!pl-9"
                                >
                                    <option value="">
                                        {{ $t('All shops') }}
                                    </option>
                                    <option
                                        v-for="t in shopOpts"
                                        :key="t"
                                        :value="t"
                                    >
                                        {{ $tr(t) }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div class="w-44">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('From') }}</label
                            >
                            <div class="relative">
                                <CalendarDays
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><input
                                    v-model="fromF"
                                    type="date"
                                    :class="inputCls"
                                    class="!pl-9"
                                />
                            </div>
                        </div>
                        <div class="w-44">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('To') }}</label
                            >
                            <div class="relative">
                                <CalendarDays
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><input
                                    v-model="toF"
                                    type="date"
                                    :class="inputCls"
                                    class="!pl-9"
                                />
                            </div>
                        </div>
                        <button
                            v-if="activeFilterCount || q || kind !== 'all'"
                            type="button"
                            class="ml-auto h-[38px] rounded-xl px-3 text-[12px] font-medium text-slate-500 transition hover:bg-slate-200/60 hover:text-slate-800"
                            @click="resetFilters"
                        >
                            {{ $t('Reset filters') }}
                        </button>
                    </div>
                </div>
            </Transition>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead
                        class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                    >
                        <tr>
                            <th class="w-12 p-3.5 pl-6">
                                <input
                                    type="checkbox"
                                    class="bf-check"
                                    :checked="isAll"
                                    :indeterminate="some && !isAll"
                                    :disabled="!filtered.length"
                                    :aria-label="$t('Select all')"
                                    @change="toggleAll"
                                />
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Event') }}</th>
                            <th class="p-3.5 text-left">{{ $t('User') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Shop') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Date') }}</th>
                            <th class="p-3.5 pr-6 text-right">
                                {{ $t('Amount') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template v-for="e in rows" :key="key(e)">
                            <tr
                                class="cursor-pointer transition"
                                :class="
                                    expanded.has(key(e))
                                        ? 'bg-slate-50'
                                        : selected.has(key(e))
                                          ? 'bg-bf-accent/[0.04]'
                                          : 'hover:bg-slate-50/70'
                                "
                                @click="toggle(e)"
                            >
                                <td class="w-12 p-3.5 pl-6" @click.stop>
                                    <input
                                        type="checkbox"
                                        class="bf-check"
                                        :checked="selected.has(key(e))"
                                        :aria-label="$t('Select :a', { a: String(e.ref) })"
                                        @change="toggleSel(e)"
                                    />
                                </td>
                                <td class="p-3.5">
                                    <div class="flex items-center gap-3">
                                        <span
                                            class="h-2.5 w-2.5 shrink-0 rounded-full"
                                            :style="{
                                                background: colorOf(e.kind),
                                            }"
                                        />
                                        <div>
                                            <p
                                                class="font-medium text-slate-900"
                                            >
                                                {{ $tr(e.title) }}
                                            </p>
                                            <p
                                                class="text-xs text-slate-400 tabular-nums"
                                            >
                                                {{ e.ref }}
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <div class="flex items-center gap-2.5">
                                        <AvatarInitialsComponent
                                            :name="e.who"
                                            size="sm"
                                            variant="soft"
                                        /><span class="text-slate-700">{{
                                            $tr(e.who)
                                        }}</span>
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="rounded-lg bg-slate-100 px-2 py-0.5 text-xs font-semibold tabular-nums"
                                        >{{ e.shop }}</span
                                    >
                                </td>
                                <td class="p-3.5 text-slate-500 tabular-nums">
                                    {{ formatDate(e.at) }}
                                </td>
                                <td
                                    class="p-3.5 pr-6 text-right font-medium tabular-nums"
                                    :class="
                                        e.kind === 'payment'
                                            ? 'text-emerald-600'
                                            : ''
                                    "
                                >
                                    {{
                                        e.amount
                                            ? (e.kind === 'payment'
                                                  ? '+ '
                                                  : '') + formatFCFA(e.amount)
                                            : '—'
                                    }}
                                </td>
                            </tr>
                            <Transition
                                name="bf-unfold"
                                :duration="{ enter: 380, leave: 200 }"
                            >
                                <tr v-if="expanded.has(key(e))">
                                    <td
                                        colspan="6"
                                        class="border-t border-slate-100 bg-slate-50 p-0"
                                    >
                                        <div class="bf-unfold-grid">
                                            <div class="bf-unfold-inner">
                                                <ActivityIssueSummary v-if="issueOf(e)" :issue="issueOf(e)!" :history="issueHistory(e)" :today="TODAY" />
                                                <div v-else class="px-6 pt-5 pb-6">
                                                    <div
                                                        class="mb-4 flex flex-wrap items-center justify-between gap-3"
                                                    >
                                                        <p
                                                            class="text-[13px] text-slate-500"
                                                        >
                                                            <span
                                                                class="font-medium text-slate-900"
                                                                >{{
                                                                    $tr(e.title)
                                                                }}</span
                                                            >
                                                            · {{ $tr(e.who) }} ·
                                                            <span
                                                                class="tabular-nums"
                                                                >{{
                                                                    e.shop
                                                                }}</span
                                                            >
                                                        </p>
                                                    </div>
                                                    <div
                                                        class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4"
                                                    >
                                                        <div
                                                            class="rounded-xl border border-slate-100 bg-white p-4"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                            >
                                                                {{
                                                                    $t('Event')
                                                                }}
                                                            </p>
                                                            <dl
                                                                class="space-y-2 text-[12.5px]"
                                                            >
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Type',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="flex items-center gap-1.5 font-medium"
                                                                    >
                                                                        <i
                                                                            class="h-2 w-2 rounded-full"
                                                                            :style="{
                                                                                background:
                                                                                    colorOf(
                                                                                        e.kind,
                                                                                    ),
                                                                            }"
                                                                        />{{
                                                                            $tr(labelOf(
                                                                                e.kind,
                                                                            ))
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Reference',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            e.ref
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Date',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatDate(
                                                                                e.at,
                                                                            )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'When',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium"
                                                                    >
                                                                        {{
                                                                            $tr(ago(
                                                                                e.at,
                                                                            ))
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                            </dl>
                                                        </div>
                                                        <div
                                                            v-if="e.tenant"
                                                            class="rounded-xl border border-slate-100 bg-white p-4"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                            >
                                                                {{
                                                                    $t(
                                                                        'Tenant account',
                                                                    )
                                                                }}
                                                            </p>
                                                            <dl
                                                                class="space-y-2 text-[12.5px]"
                                                            >
                                                                <div
                                                                    class="flex items-center justify-between gap-3"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Tenant',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="flex min-w-0 items-center gap-2 font-medium"
                                                                    >
                                                                        <AvatarInitialsComponent
                                                                            :name="
                                                                                e.tenant
                                                                            "
                                                                            size="xs"
                                                                            variant="soft"
                                                                        /><span
                                                                            class="truncate"
                                                                            >{{
                                                                                e.tenant
                                                                            }}</span
                                                                        >
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Billed',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                tenantTotals(
                                                                                    e,
                                                                                )
                                                                                    .due,
                                                                            )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Paid',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                tenantTotals(
                                                                                    e,
                                                                                )
                                                                                    .paid,
                                                                            )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                            </dl>
                                                            <div
                                                                class="mt-4 h-1.5 rounded-full bg-slate-200"
                                                            >
                                                                <div
                                                                    class="h-full rounded-full bg-bf-accent"
                                                                    :style="{
                                                                        width:
                                                                            tenantTotals(
                                                                                e,
                                                                            )
                                                                                .pct +
                                                                            '%',
                                                                    }"
                                                                />
                                                            </div>
                                                            <p
                                                                class="mt-1.5 text-[11px] text-slate-400"
                                                            >
                                                                {{
                                                                    $t(
                                                                        ':a% collected',
                                                                        {
                                                                            a: String(
                                                                                tenantTotals(
                                                                                    e,
                                                                                )
                                                                                    .pct,
                                                                            ),
                                                                        },
                                                                    )
                                                                }}
                                                            </p>
                                                        </div>
                                                        <div
                                                            class="rounded-xl bg-white p-4 ring-1 ring-bf-accent/25 ring-inset"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-bf-accent uppercase"
                                                            >
                                                                {{
                                                                    $t(
                                                                        'This record',
                                                                    )
                                                                }}
                                                            </p>
                                                            <dl
                                                                class="space-y-2 text-[12.5px]"
                                                            >
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Shop',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            e.shop
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between border-t border-bf-accent/15 pt-2"
                                                                >
                                                                    <dt
                                                                        class="text-slate-700"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Amount',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="text-[14px] font-semibold tabular-nums"
                                                                    >
                                                                        {{
                                                                            e.amount
                                                                                ? formatFCFA(
                                                                                      e.amount,
                                                                                  )
                                                                                : '—'
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                            </dl>
                                                            <p
                                                                class="mt-3 text-[11.5px] leading-snug text-slate-500"
                                                            >
                                                                {{ $tr(labelOf(e.kind)) }}
                                                            </p>
                                                        </div>
                                                        <div class="rounded-xl border border-slate-100 bg-white p-4">
    <div class="mb-3 flex items-center justify-between">
        <p class="text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase">{{ $t('Activity of :a', { a: e.who }) }}</p>
        <span class="text-[11px] text-slate-400 tabular-nums">{{ actorStats(e).total }}</span>
    </div>
    <div class="grid grid-cols-2 gap-2 text-center">
        <div class="rounded-lg bg-slate-50 py-2"><p class="text-[15px] font-semibold text-slate-900 tabular-nums">{{ actorStats(e).today }}</p><p class="text-[10.5px] text-slate-400">{{ $t('Today') }}</p></div>
        <div class="rounded-lg bg-slate-50 py-2"><p class="text-[15px] font-semibold text-slate-900 tabular-nums">{{ actorStats(e).week }}</p><p class="text-[10.5px] text-slate-400">{{ $t('Last 7 days') }}</p></div>
    </div>
    <ul class="mt-3 space-y-2">
        <li v-for="m in actorStats(e).mix" :key="m.k" class="text-[12px]">
            <div class="flex items-center justify-between"><span class="flex items-center gap-1.5 text-slate-600"><i class="h-2 w-2 rounded-full" :style="{ background: colorOf(m.k) }" />{{ $t(labelOf(m.k)) }}</span><span class="text-slate-400 tabular-nums">{{ m.n }}</span></div>
            <div class="mt-1 h-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full" :style="{ width: m.pct + '%', background: colorOf(m.k) }" /></div>
        </li>
    </ul>
    <p class="mt-3 text-[11.5px] text-slate-400">{{ $t('Last action') }}: {{ formatDate(actorStats(e).last) }}</p>
</div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </Transition>
                        </template>
                        <tr v-if="!rows.length">
                            <td
                                colspan="6"
                                class="p-10 text-center text-slate-500"
                            >
                                {{ $t('No activity matches your filters.') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationComponent
                :current-page="page"
                :total-pages="pages"
                :total-items="filtered.length"
                :items-per-page="PER"
                @change-page="
                    page = $event;
                    expanded = new Set();
                "
            />
        </section>

        <Teleport to="body">
            <Transition name="bf-fade">
                <div
                    v-if="some"
                    class="pointer-events-none fixed inset-x-0 bottom-8 z-40 flex justify-center px-5"
                >
                    <div
                        class="pointer-events-auto flex items-center gap-3 rounded-full bg-slate-900 py-1.5 pr-1.5 pl-5 text-white shadow-2xl"
                    >
                        <p class="text-[13px] tabular-nums">
                            <b>{{ selected.size }}</b> {{ $t('selected')
                            }}<span v-if="selectedTotal" class="text-white/60">
                                · {{ formatFCFA(selectedTotal) }}</span
                            >
                        </p>
                        <div class="h-5 w-px bg-white/15" />
                        <button
                            class="h-8 rounded-full bg-white px-4 text-[12.5px] font-medium text-slate-900 transition hover:bg-slate-100"
                            @click="exportCsv(true)"
                        >
                            {{ $t('Export selected') }}
                        </button>
                        <button
                            class="grid h-8 w-8 place-items-center rounded-full text-white/60 transition hover:bg-white/10 hover:text-white"
                            :aria-label="$t('Clear selection')"
                            @click="selected = new Set()"
                        >
                            ✕
                        </button>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>

<style scoped>
.bf-unfold-grid {
    display: grid;
    grid-template-rows: 1fr;
}
.bf-unfold-inner {
    overflow: hidden;
    min-height: 0;
}
.bf-unfold-enter-active,
.bf-unfold-leave-active {
    transition: opacity 0.3s ease;
}
.bf-unfold-enter-active .bf-unfold-grid,
.bf-unfold-leave-active .bf-unfold-grid {
    transition: grid-template-rows 0.38s cubic-bezier(0.22, 1, 0.36, 1);
}
.bf-unfold-enter-from,
.bf-unfold-leave-to {
    opacity: 0;
}
.bf-unfold-enter-from .bf-unfold-grid,
.bf-unfold-leave-to .bf-unfold-grid {
    grid-template-rows: 0fr;
}
</style>
