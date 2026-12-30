<script setup lang="ts">
import { tr } from '@/lib/locale';
import { trans } from 'laravel-vue-i18n';
import BulkDeleteButton from './BulkDeleteButton.vue';
import RowDeleteButton from './RowDeleteButton.vue';
import {
    ArrowRight,
    Building2,
    CalendarDays,
    ChevronDown,
    Download,
    Plus,
    Search,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import PaginationComponent from './PaginationComponent.vue';
import {
    TODAY,
    btnGhost,
    btnPrimary,
    card,
    daysBetween,
    formatDate,
    inputCls,
    leaseProgress,
} from './shared';
import LeaseDetail from './LeaseDetail.vue';
import StatStrip from './StatStrip.vue';
import {
    visibleComplexes,
    formatFCFA,
    useBoutikFlowStore,
} from './useBoutikFlowStore';

const {
    filteredLeases,
    getTenantById,
    openRentShopModal,
    shopDetailId,
    managerTab,
    pushToast,
} = useBoutikFlowStore();
const openShopPage = (id: string) => {
    shopDetailId.value = id;
    managerTab.value = 'shops';
};

type Lease = (typeof filteredLeases.value)[number];

const TABS = [
    ['All', 'All'],
    ['Active', 'Active'],
    ['Expiring Soon', 'Expiring soon'],
] as const;
type Tab = (typeof TABS)[number][0];
const tab = ref<Tab>('All');
const q = ref('');
const page = ref(1);
const PER = 8;

const showFilters = ref(false);
const complexF = ref('');
const cycleF = ref('');
const activeFilterCount = computed(
    () => [complexF.value, cycleF.value].filter(Boolean).length,
);
const cycles = computed(() => [
    ...new Set(filteredLeases.value.map((l) => l.billingCycle)),
]);

const tenantName = (l: Lease) => getTenantById(l.tenantId)?.contactName ?? '—';
const inTab = (l: Lease, t: Tab) => t === 'All' || l.status === t;
const tabCount = (t: Tab) =>
    new Set(
        filteredLeases.value.filter((l) => inTab(l, t)).map((l) => l.tenantId),
    ).size;

// One row per subscriber: all of a tenant's shops are grouped under a single entry.
type Grp = { id: string; leases: Lease[] };
const filtered = computed<Grp[]>(() => {
    const s = q.value.trim().toLowerCase();
    const m = new Map<string, Lease[]>();
    for (const l of filteredLeases.value) {
        if (
            !inTab(l, tab.value) ||
            (complexF.value && l.complexId !== complexF.value) ||
            (cycleF.value && l.billingCycle !== cycleF.value)
        )
            continue;
        if (
            s &&
            !`${tenantName(l)} ${l.shopCode} ${l.complexName}`
                .toLowerCase()
                .includes(s)
        )
            continue;
        (m.get(l.tenantId) ?? m.set(l.tenantId, []).get(l.tenantId)!).push(l);
    }
    return [...m].map(([id, leases]) => ({ id, leases }));
});
const pages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / PER)),
);
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
const sumRent = (g: Grp) => g.leases.reduce((a, l) => a + l.monthlyRent, 0);
const nearest = (g: Grp) =>
    [...g.leases].sort((a, b) => a.endDate.localeCompare(b.endDate))[0]!;
const cyclesOf = (g: Grp) => [...new Set(g.leases.map((l) => l.billingCycle))];
const expiring = (g: Grp) => g.leases.some((l) => l.status !== 'Active');
watch([tab, q, complexF, cycleF], () => {
    page.value = 1;
    expanded.value = new Set();
});
const resetFilters = () => {
    complexF.value = cycleF.value = '';
    q.value = '';
    tab.value = 'All';
};

// ── Stats ──
const mrr = computed(() =>
    filteredLeases.value.reduce((a, l) => a + l.monthlyRent, 0),
);
const deposits = computed(() =>
    filteredLeases.value.reduce((a, l) => a + l.securityDeposit, 0),
);
const newCount = computed(
    () => filteredLeases.value.filter((l) => l.isNewThisMonth).length,
);

const daysLeft = (l: Lease) => daysBetween(TODAY, l.endDate);
const termLabel = (l: Lease) => {
    const n = daysLeft(l);
    return n < 0
        ? trans('ended :ad ago', { a: String(-n) })
        : n === 0
          ? 'ends today'
          : trans(':a days left', { a: String(n) });
};

const { leaseDetailId: detailId } = useBoutikFlowStore();

// ── Expand + select ──
const expanded = ref<Set<string>>(new Set());
const toggle = (id: string) => {
    const n = new Set(expanded.value);
    n.has(id) ? n.delete(id) : n.add(id);
    expanded.value = n;
};
const selected = ref<Set<string>>(new Set());
const allIds = computed(() => filtered.value.map((g) => g.id));
const isAll = computed(
    () =>
        allIds.value.length > 0 &&
        allIds.value.every((i) => selected.value.has(i)),
);
const toggleSel = (id: string) => {
    const n = new Set(selected.value);
    n.has(id) ? n.delete(id) : n.add(id);
    selected.value = n;
};
const toggleAll = () => {
    selected.value = isAll.value ? new Set() : new Set(allIds.value);
};
const selectedLeases = computed(() =>
    filtered.value
        .filter((g) => selected.value.has(g.id))
        .flatMap((g) => g.leases),
);

const exportCsv = (only = false) => {
    const src =
        only === true
            ? selectedLeases.value
            : filtered.value.flatMap((g) => g.leases);
    const csv = [
        [
            'Tenant',
            'Shop',
            'Cycle',
            'Start',
            'End',
            'Rent',
            'Deposit',
            'Status',
        ],
        ...src.map((l) => [
            tenantName(l),
            l.shopCode,
            l.billingCycle,
            l.startDate,
            l.endDate,
            l.monthlyRent,
            l.securityDeposit,
            l.status,
        ]),
    ]
        .map((r) => r.map((c) => `"${tr(c)}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = 'boutikflow-subscriptions.csv';
    a.click();
    pushToast(
        'Subscriptions exported',
        'boutikflow-subscriptions.csv',
        'indigo',
    );
};
</script>

<template>
    <LeaseDetail
        v-if="detailId"
        :key="detailId"
        :lease-id="detailId"
        @back="detailId = null"
    />
    <div v-else class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
                >
                    {{ $t('Contracts') }}
                </p>
                <h1
                    class="text-[28px] font-semibold tracking-tight text-slate-900"
                >
                    {{ $t('Subscriptions') }}
                </h1>
                <p class="text-sm text-slate-500">
                    {{
                        $t(':a running leases', {
                            a: String(filteredLeases.length),
                        })
                    }}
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
                    @click="openRentShopModal()"
                >
                    <Plus class="h-4 w-4" />{{ $t('New Lease') }}
                </button>
            </div>
        </div>

        <StatStrip
            :lead="{ label: 'Monthly recurring rent', value: formatFCFA(mrr) }"
            :items="[
                { label: 'Active leases', value: filteredLeases.length },
                {
                    label: 'Expiring soon',
                    value: tabCount('Expiring Soon'),
                    tone: 'text-amber-600',
                    onClick: () => (tab = 'Expiring Soon'),
                },
                {
                    label: 'New this month',
                    value: newCount,
                    tone: 'text-bf-accent',
                },
                { label: 'Deposits held', value: formatFCFA(deposits) },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{ $t('Lease contracts') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{
                        $t('Click a row to see the contract terms and billing.')
                    }}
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
                    :placeholder="$t('Tenant, shop, complex…')"
                />
            </div>
        </div>

        <section :class="card" class="w-full overflow-hidden">
            <div
                class="flex flex-wrap items-center gap-1 border-b border-slate-100 px-3.5"
            >
                <button
                    v-for="t in TABS"
                    :key="t[0]"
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
                        >{{ tabCount(t[0]) }}</span
                    >
                    <span
                        v-if="tab === t[0]"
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
                                >{{ $t('Complex') }}</label
                            >
                            <div class="relative">
                                <Building2
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><select
                                    v-model="complexF"
                                    :class="inputCls"
                                    class="!pl-9"
                                >
                                    <option value="">
                                        {{ $t('All complexes') }}
                                    </option>
                                    <option
                                        v-for="c in visibleComplexes"
                                        :key="c.id"
                                        :value="c.id"
                                    >
                                        {{ c.name }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div class="w-48">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('Billing cycle') }}</label
                            >
                            <div class="relative">
                                <CalendarDays
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><select
                                    v-model="cycleF"
                                    :class="inputCls"
                                    class="!pl-9"
                                >
                                    <option value="">
                                        {{ $t('Any cycle') }}
                                    </option>
                                    <option
                                        v-for="c in cycles"
                                        :key="c"
                                        :value="c"
                                    >
                                        {{ $tr(c) }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <button
                            v-if="activeFilterCount || q || tab !== 'All'"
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
                                    :indeterminate="selected.size > 0 && !isAll"
                                    :disabled="!filtered.length"
                                    :aria-label="$t('Select all')"
                                    @change="toggleAll"
                                />
                            </th>
                            <th class="p-3.5 text-left">
                                {{ $t('Subscriber') }}
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Shops') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Cycle') }}</th>
                            <th class="w-48 p-3.5 text-left">
                                {{ $t('Term') }}
                            </th>
                            <th class="p-3.5 text-right">{{ $t('Rent') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Status') }}</th>
                            <th class="w-14 p-3.5 pr-6" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template v-for="g in rows" :key="g.id">
                            <tr
                                class="cursor-pointer transition"
                                :class="
                                    expanded.has(g.id)
                                        ? 'bg-slate-50'
                                        : selected.has(g.id)
                                          ? 'bg-bf-accent/[0.04]'
                                          : 'hover:bg-slate-50/70'
                                "
                                @click="toggle(g.id)"
                            >
                                <td class="w-12 p-3.5 pl-6" @click.stop>
                                    <input
                                        type="checkbox"
                                        class="bf-check"
                                        :checked="selected.has(g.id)"
                                        :aria-label="$t('Select :a', { a: String(tenantName(g.leases[0]!)) })"
                                        @change="toggleSel(g.id)"
                                    />
                                </td>
                                <td class="p-3.5">
                                    <div class="flex items-center gap-3">
                                        <AvatarInitialsComponent
                                            :name="tenantName(g.leases[0]!)"
                                            size="sm"
                                            variant="soft"
                                        />
                                        <span
                                            class="font-medium text-slate-900"
                                            >{{
                                                tenantName(g.leases[0]!)
                                            }}</span
                                        >
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <div
                                        class="flex flex-wrap items-center gap-1.5"
                                    >
                                        <span
                                            v-for="l in g.leases.slice(0, 3)"
                                            :key="l.id"
                                            class="rounded-lg bg-slate-100 px-2 py-0.5 text-xs font-semibold tabular-nums"
                                            >{{ l.shopCode }}</span
                                        >
                                        <span
                                            v-if="g.leases.length > 3"
                                            class="text-xs text-slate-400"
                                            >+{{ g.leases.length - 3 }}</span
                                        >
                                    </div>
                                </td>
                                <td class="p-3.5 text-slate-600">
                                    {{
                                        cyclesOf(g).length === 1
                                            ? $t(cyclesOf(g)[0]!)
                                            : $t('Mixed')
                                    }}
                                </td>
                                <td class="p-3.5">
                                    <div
                                        class="h-1.5 overflow-hidden rounded-full bg-slate-100"
                                    >
                                        <div
                                            class="h-full rounded-full bg-[#5856D6] transition-all duration-700"
                                            :style="{
                                                width:
                                                    leaseProgress(nearest(g)) +
                                                    '%',
                                            }"
                                        />
                                    </div>
                                    <p
                                        class="mt-1 text-[11px] text-slate-500 tabular-nums"
                                    >
                                        {{
                                            g.leases.length > 1
                                                ? $t('Next: ')
                                                : ''
                                        }}{{ leaseProgress(nearest(g)) }}% ·
                                        {{ $tr(termLabel(nearest(g))) }}
                                    </p>
                                </td>
                                <td
                                    class="p-3.5 text-right font-medium tabular-nums"
                                >
                                    {{ formatFCFA(sumRent(g)) }}
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                        :class="
                                            !expiring(g)
                                                ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-600/15'
                                                : 'bg-amber-50 text-amber-800 ring-1 ring-amber-600/20'
                                        "
                                        >{{
                                            !expiring(g)
                                                ? $t('Active')
                                                : $t('Expiring soon')
                                        }}</span
                                    >
                                </td>
                                <td class="p-3.5 pr-6" @click.stop>
                                    <div class="flex items-center justify-end gap-1">
                                    <RowDeleteButton
                                        type="lease"
                                        :id="g.leases[0]!.id"
                                        :name="`${tenantName(g.leases[0]!)} · ${g.leases.map((l) => l.shopCode).join(', ')}`"
                                        v-if="g.leases.length === 1"
                                    />
                                    <button
                                        class="grid h-8 w-8 place-items-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                        :aria-label="$t('Open subscription :a', { a: String(tenantName(g.leases[0]!)) })"
                                        :title="$t('Open subscription')"
                                        @click="detailId = g.leases[0]!.id"
                                    >
                                        <ArrowRight class="h-4 w-4" />
                                    </button>
                                    </div>
                                </td>
                            </tr>
                            <Transition
                                name="bf-unfold"
                                :duration="{ enter: 380, leave: 200 }"
                            >
                                <tr v-if="expanded.has(g.id)">
                                    <td
                                        colspan="8"
                                        class="border-t border-slate-100 bg-slate-50 p-0"
                                    >
                                        <div class="bf-unfold-grid">
                                            <div class="bf-unfold-inner">
                                                <div class="px-6 pt-5 pb-6">
                                                    <div
                                                        class="mb-3 flex flex-wrap items-center justify-between gap-3"
                                                    >
                                                        <p
                                                            class="text-[13px] text-slate-500"
                                                        >
                                                            <span
                                                                class="font-medium text-slate-900"
                                                                >{{
                                                                    tenantName(
                                                                        g
                                                                            .leases[0]!,
                                                                    )
                                                                }}</span
                                                            >
                                                            ·
                                                            {{
                                                                $t(
                                                                    g.leases
                                                                        .length ===
                                                                        1
                                                                        ? ':a shop'
                                                                        : ':a shops',
                                                                    {
                                                                        a: String(
                                                                            g
                                                                                .leases
                                                                                .length,
                                                                        ),
                                                                    },
                                                                )
                                                            }}
                                                        </p>
                                                    </div>
                                                    <ul class="space-y-2">
                                                        <li
                                                            v-for="l in g.leases"
                                                            :key="l.id"
                                                            class="grid grid-cols-2 items-center gap-x-4 gap-y-2 rounded-xl border border-slate-100 bg-white p-3.5 text-[12.5px] md:grid-cols-[110px_minmax(0,1fr)_120px_150px_110px_auto]"
                                                        >
                                                            <span
                                                                ><b
                                                                    class="rounded-lg bg-slate-100 px-2 py-0.5 text-xs tabular-nums"
                                                                    >{{
                                                                        l.shopCode
                                                                    }}</b
                                                                ></span
                                                            >
                                                            <span
                                                                class="min-w-0 truncate text-slate-500"
                                                                >{{
                                                                    l.complexName
                                                                }}
                                                                ·
                                                                {{
                                                                    $t(
                                                                        l.billingCycle,
                                                                    )
                                                                }}</span
                                                            >
                                                            <span
                                                                class="font-medium tabular-nums"
                                                                >{{
                                                                    formatFCFA(
                                                                        l.monthlyRent,
                                                                    )
                                                                }}</span
                                                            >
                                                            <span
                                                                ><span
                                                                    class="block h-1.5 overflow-hidden rounded-full bg-slate-100"
                                                                    ><span
                                                                        class="block h-full rounded-full bg-[#5856D6]"
                                                                        :style="{
                                                                            width:
                                                                                leaseProgress(
                                                                                    l,
                                                                                ) +
                                                                                '%',
                                                                        }" /></span
                                                                ><span
                                                                    class="mt-1 block text-[11px] text-slate-500 tabular-nums"
                                                                    >{{
                                                                        formatDate(
                                                                            l.startDate,
                                                                        )
                                                                    }}
                                                                    →
                                                                    {{
                                                                        formatDate(
                                                                            l.endDate,
                                                                        )
                                                                    }}</span
                                                                ></span
                                                            >
                                                            <span
                                                                class="text-[11.5px]"
                                                                :class="
                                                                    daysLeft(
                                                                        l,
                                                                    ) <= 60
                                                                        ? 'font-medium text-amber-600'
                                                                        : 'text-slate-500'
                                                                "
                                                                >{{
                                                                    $tr(termLabel(l))
                                                                }}</span
                                                            >
                                                            <button
                                                                class="h-8 justify-self-end rounded-xl border border-slate-200 bg-white px-3 text-[12px] font-medium text-slate-700 transition hover:bg-slate-50"
                                                                @click.stop="
                                                                    openShopPage(
                                                                        l.shopId,
                                                                    )
                                                                "
                                                            >
                                                                {{
                                                                    $t(
                                                                        'Open shop',
                                                                    )
                                                                }}
                                                            </button>
                                                        </li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </Transition>
                        </template>
                        <tr v-if="!rows.length">
                            <td
                                colspan="8"
                                class="p-10 text-center text-slate-500"
                            >
                                {{ $t('No subscriptions match your filters.') }}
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
                    v-if="selected.size"
                    class="pointer-events-none fixed inset-x-0 bottom-8 z-40 flex justify-center px-5"
                >
                    <div
                        class="pointer-events-auto flex items-center gap-3 rounded-full bg-slate-900 py-1.5 pr-1.5 pl-5 text-white shadow-2xl"
                    >
                        <p class="text-[13px] tabular-nums">
                            <b>{{ selected.size }}</b> {{ $t('selected')
                            }}<span class="text-white/60">
                                {{
                                    $t('· :a/mo', {
                                        a: String(
                                            formatFCFA(
                                                selectedLeases.reduce(
                                                    (a, l) => a + l.monthlyRent,
                                                    0,
                                                ),
                                            ),
                                        ),
                                    })
                                }}</span
                            >
                        </p>
                        <div class="h-5 w-px bg-white/15" />
                        <button
                            class="h-8 rounded-full bg-white px-4 text-[12.5px] font-medium text-slate-900 transition hover:bg-slate-100"
                            @click="exportCsv(true)"
                        >
                            {{ $t('Export selected') }}
                        </button>
                        <BulkDeleteButton type="lease" :ids="selectedLeases.map((l) => l.id)" @done="selected = new Set()" />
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
