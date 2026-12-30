<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import {
    Building2,
    Check,
    ChevronDown,
    ChevronRight,
    Eye,
    EyeOff,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import MArea from '../MArea.vue';
import MPage from '../MPage.vue';
import { openSheet, push, selectTab } from '../nav';
import { invF } from '../paymentFilters';
import { compactFCFA, monthlySeries, shopColor } from '../ui';
import { actingUser, visibleZones } from '../../access';
import { users } from '../../usersData';
import {
    formatFCFA,
    COMPLEXES,
    useBoutikFlowStore,
} from '../../useBoutikFlowStore';

const {
    kpis,
    filteredShops,
    selectedComplex,
    state,
    priorityDebtors,
    getTenantById,
} = useBoutikFlowStore();

const complexLabel = computed(() =>
    selectedComplex.value === 'all'
        ? 'All complexes'
        : (COMPLEXES.find((c) => c.id === selectedComplex.value)?.name ?? ''),
);
const pickComplex = () =>
    openSheet('ActionSheet', {
        title: 'Complex',
        options: [
            { label: 'All complexes', value: 'all' },
            ...COMPLEXES.map((c) => ({ label: c.name, value: c.id })),
        ].map((o) => ({ ...o, selected: o.value === selectedComplex.value })),
        onSelect: (v: string) =>
            (selectedComplex.value = v as typeof selectedComplex.value),
    });

const hour = new Date().getHours();
const greeting = computed(() =>
    trans(hour < 12 ? 'Good morning, :a' : hour < 18 ? 'Good afternoon, :a' : 'Good evening, :a', { a: actingUser.value.name.split(' ')[0] || '' }),
);

// ── Hero ──
const hidden = ref(false);

// ── KPIs (same as desktop strip) ──
const tiles = computed(() => [
    {
        label: 'Occupancy',
        value: `${kpis.value.occupiedCount} / ${kpis.value.totalShops}`,
        note: `${kpis.value.occupancyPercent}%`,
        go: () => push('MShops'),
    },
    {
        label: 'Overdue arrears',
        value: compactFCFA(kpis.value.totalArrears),
        note: trans(':a late', { a: String(kpis.value.overdueCount) }),
        tone: 'text-[#ef4444]',
        go: () => {
            invF.tab = 'Overdue';
            push('MInvoices');
        },
    },
    {
        label: 'Active tenants',
        value: String(kpis.value.activeTenantCount),
        note: trans('+:a this month', { a: String(kpis.value.newLeasesThisMonth) }),
        go: () => selectTab('tenants'),
    },
    {
        label: 'Available units',
        value: String(kpis.value.availableCount),
        note: 'ready to lease',
        go: () => push('MShops'),
    },
]);

// ── Collection chart ──
const series = computed(() => monthlySeries(state));
const range = ref(12);
const shown = computed(() => ({
    labels: series.value.labels.slice(-range.value),
    collected: series.value.collected.slice(-range.value),
    billed: series.value.billed.slice(-range.value),
}));
const shownTotal = computed(() =>
    shown.value.collected.reduce((a, b) => a + b, 0),
);

// ── Shop floor ──
const block = ref<'all' | 'Block A' | 'Block B'>('all');
const floorShops = computed(() =>
    block.value === 'all'
        ? filteredShops.value
        : filteredShops.value.filter((s) => s.block === block.value),
);
const floor = computed(() => {
    const n = floorShops.value.length || 1;
    const c = (s: string) =>
        floorShops.value.filter((x) => x.status === s).length;
    return (['paid', 'due_soon', 'overdue', 'available'] as const).map((k) => ({
        k,
        count: c(k),
        pct: (c(k) / n) * 100,
    }));
});
const FLOOR_LABEL = {
    paid: 'Paid',
    due_soon: 'Partial / due',
    overdue: 'Overdue',
    available: 'Available',
};
const floorStats = computed(() => {
    const all = floorShops.value;
    const occ = all.filter((s) => s.status !== 'available');
    const area = all.reduce((a, s) => a + s.areaSqm, 0);
    const roll = occ.reduce((a, s) => a + s.monthlyRent, 0);
    const vacant = all
        .filter((s) => s.status === 'available')
        .reduce((a, s) => a + s.monthlyRent, 0);
    return [
        {
            label: 'Occupancy',
            value: `${all.length ? Math.round((occ.length / all.length) * 100) : 0}%`,
            note: `${occ.length}/${all.length}`,
        },
        { label: 'Rent roll', value: compactFCFA(roll), note: '/ month' },
        {
            label: 'Vacancy loss',
            value: compactFCFA(vacant),
            note: '/ month',
            tone: vacant ? 'text-[#f97316]' : '',
        },
        {
            label: 'Rent per m²',
            value: compactFCFA(
                Math.round(
                    roll /
                        Math.max(
                            1,
                            occ.reduce((a, s) => a + s.areaSqm, 0),
                        ),
                ),
            ),
            note: `${area} m²`,
        },
    ];
});

// ── Debtors watchlist ──
const topDebtors = computed(() => priorityDebtors.value.slice(0, 5));

// ── Collected by zone managers ──
const collectorRows = computed(() => {
    const by = new Map<
        string,
        { id: string; collected: number; billed: number }
    >();
    visibleZones.value.forEach((z) => {
        const row = by.get(z.managerId) ?? {
            id: z.managerId,
            collected: 0,
            billed: 0,
        };
        row.collected += state.receipts
            .filter((x) => x.complexName === z.name)
            .reduce((a, x) => a + x.amountPaid, 0);
        row.billed += state.invoices
            .filter((i) => i.complexName === z.name)
            .reduce((a, i) => a + i.amountDue, 0);
        by.set(z.managerId, row);
    });
    return [...by.values()]
        .map((r) => ({
            ...r,
            name: users.find((u) => u.id === r.id)?.name ?? trans('Unassigned'),
            pct: r.billed
                ? Math.min(100, Math.round((r.collected / r.billed) * 100))
                : 0,
        }))
        .sort((a, b) => b.collected - a.collected)
        .slice(0, 7);
});
const collectorTotal = computed(() =>
    collectorRows.value.reduce((a, r) => a + r.collected, 0),
);

const card =
    'rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
const title = 'text-[16px] leading-6 font-bold';
</script>

<template>
    <MPage :title="$t('Home')" bleed>
        <div class="flex flex-col gap-3 px-4 pb-4">
            <!-- Hero card: brand-blue gradient fading to white -->
            <section
                class="m-hero -mx-4 bg-[linear-gradient(180deg,#0071e3_0%,#1f86ee_32%,#8cc2f6_62%,#f5f5f7_92%)] px-5 pb-5"
                style="padding-top: calc(var(--safe-top) + 64px)"
            >
                <div class="flex items-center justify-between gap-3 text-white">
                    <p class="min-w-0 truncate text-[15px] font-semibold">
                        {{ greeting.split(',')[0] }} 👋
                    </p>
                    <button
                        class="m-ripple inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full bg-white/20 pr-2 pl-3 text-[13px] font-medium"
                        @click="pickComplex"
                    >
                        <Building2 :size="15" />{{ $tr(complexLabel)
                        }}<ChevronDown :size="15" />
                    </button>
                </div>

                <p class="mt-5 text-[13px] text-white/80">
                    {{ $t('Monthly rent collected') }}
                </p>
                <div class="flex items-center gap-2 text-white">
                    <button
                        class="text-left text-[34px] leading-10 font-bold tracking-tight tabular-nums"
                        @click="selectTab('payments')"
                    >
                        {{
                            hidden ? '••••••' : formatFCFA(kpis.totalCollected)
                        }}
                    </button>
                    <button
                        class="grid size-8 place-items-center rounded-full active:bg-white/20"
                        :aria-label="
                            hidden ? $t('Show amounts') : $t('Hide amounts')
                        "
                        @click="hidden = !hidden"
                    >
                        <component
                            :is="hidden ? EyeOff : Eye"
                            :size="18"
                            class="text-white/80"
                        />
                    </button>
                </div>
                <p class="mt-0.5 text-[12.5px] text-white/85 tabular-nums">
                    {{ kpis.collectionRate }}% {{ $t('of') }}
                    {{ hidden ? '••••' : formatFCFA(kpis.totalExpected) }}
                </p>

                <div
                    class="mt-5 h-2 overflow-hidden rounded-full bg-[#0071e3]/15"
                >
                    <div
                        class="h-full rounded-full bg-[#0071e3]"
                        :style="{
                            width: Math.min(100, kpis.collectionRate) + '%',
                        }"
                    />
                </div>
                <p class="mt-2 text-[13px] leading-5 text-[#525252]">
                    {{
                        kpis.overdueCount
                            ? $t(':a invoices are overdue.', { a: String(kpis.overdueCount) })
                            : $t('Everything is collected. A good day to rent a shop.')
                    }}
                </p>
            </section>

            <!-- KPI grid -->
            <div
                class="-mx-4 flex snap-x snap-mandatory scroll-px-4 [scrollbar-width:none] gap-2.5 overflow-x-auto px-4 pb-1 [&::-webkit-scrollbar]:hidden"
            >
                <button
                    v-for="t in tiles"
                    :key="t.label"
                    class="m-ripple w-[calc((100%-0.625rem)/2)] shrink-0 snap-start rounded-2xl border border-black/10 p-3.5 text-left active:bg-black/[.04]"
                    @click="t.go()"
                >
                    <p class="text-[12.5px] text-[#737373]">
                        {{ $t(t.label) }}
                    </p>
                    <p
                        class="mt-0.5 text-[20px] leading-7 font-bold tabular-nums"
                        :class="t.tone"
                    >
                        {{ $tr(t.value) }}
                    </p>
                    <p class="text-[12px] text-[#737373]">{{ $t(t.note) }}</p>
                </button>
            </div>

            <!-- Collection -->
            <div :class="card" class="p-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p :class="title">{{ $t('Rent collection') }}</p>
                        <p class="mt-0.5 text-[12.5px] text-[#737373]">
                            <b
                                class="font-semibold text-[#171717] tabular-nums"
                                >{{ formatFCFA(shownTotal) }}</b
                            >
                            {{
                                $t('in the last :a months', {
                                    a: String(range),
                                })
                            }}
                        </p>
                    </div>
                    <div
                        class="inline-flex shrink-0 rounded-xl bg-[#f0f0f2] p-0.5"
                        role="group"
                    >
                        <button
                            v-for="m in [3, 6, 12]"
                            :key="m"
                            :aria-pressed="range === m"
                            class="min-h-8 rounded-lg px-2.5 text-[12.5px] font-medium transition"
                            :class="
                                range === m
                                    ? 'bg-white text-[#171717] shadow-sm'
                                    : 'text-[#737373]'
                            "
                            @click="range = m"
                        >
                            {{ $tr(m) }}M
                        </button>
                    </div>
                </div>
                <div class="mt-3">
                    <MArea
                        :key="range"
                        :collected="shown.collected"
                        :billed="shown.billed"
                        :height="150"
                    />
                </div>
                <div
                    class="mt-2 flex justify-between text-[11px] font-medium text-[#737373]"
                >
                    <span
                        v-for="(l, i) in shown.labels"
                        :key="i"
                        :class="range > 6 && i % 2 ? 'opacity-0' : ''"
                        >{{ $tr(l) }}</span
                    >
                </div>
                <div class="mt-2 flex gap-4 text-[12px] text-[#525252]">
                    <span class="flex items-center gap-1.5"
                        ><i class="size-2 rounded-full bg-[#0071e3]" />{{
                            $t('Collected')
                        }}</span
                    >
                    <span class="flex items-center gap-1.5"
                        ><i
                            class="h-0 w-4 border-t-2 border-dashed border-[#f97316]"
                        />{{ $t('Billed') }}</span
                    >
                </div>
            </div>

            <!-- Shop floor -->
            <div :class="card" class="p-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p :class="title">{{ $t('Shop floor') }}</p>
                        <p class="mt-0.5 text-[12.5px] text-[#737373]">
                            {{
                                $t(':a units · tap a unit to open it', {
                                    a: String(floorShops.length),
                                })
                            }}
                        </p>
                    </div>
                    <div
                        class="inline-flex shrink-0 rounded-xl bg-[#f0f0f2] p-0.5"
                    >
                        <button
                            v-for="b in ['all', 'Block A', 'Block B'] as const"
                            :key="b"
                            class="min-h-8 rounded-lg px-2.5 text-[12.5px] font-medium transition"
                            :class="
                                block === b
                                    ? 'bg-white text-[#171717] shadow-sm'
                                    : 'text-[#737373]'
                            "
                            @click="block = b"
                        >
                            {{
                                b === 'all'
                                    ? $t('All')
                                    : b.replace('Block ', '')
                            }}
                        </button>
                    </div>
                </div>
                <div
                    class="mt-3 flex h-2 gap-0.5 overflow-hidden rounded-full bg-[#e5e5e5]"
                >
                    <i
                        v-for="f in floor"
                        :key="f.k"
                        :style="{
                            width: f.pct + '%',
                            background:
                                f.k === 'available'
                                    ? '#a3a3a3'
                                    : shopColor[f.k],
                        }"
                        class="transition-all duration-500"
                    />
                </div>
                <ul
                    class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1 text-[12.5px] text-[#525252]"
                >
                    <li
                        v-for="f in floor"
                        :key="f.k"
                        class="flex items-center justify-between"
                    >
                        <span class="flex items-center gap-1.5"
                            ><i
                                class="size-2 rounded-full"
                                :style="{
                                    background:
                                        f.k === 'available'
                                            ? '#a3a3a3'
                                            : shopColor[f.k],
                                }"
                            />{{ $t(FLOOR_LABEL[f.k]) }}</span
                        ><b class="text-[#171717] tabular-nums">{{
                            f.count
                        }}</b>
                    </li>
                </ul>
                <div class="mt-3 flex flex-wrap gap-1.5">
                    <button
                        v-for="s in floorShops"
                        :key="s.id"
                        class="rounded-md border border-black/10 px-1.5 py-0.5 text-[11px] font-semibold tabular-nums active:bg-black/5"
                        :style="{
                            borderLeftColor:
                                s.status === 'available'
                                    ? '#a3a3a3'
                                    : shopColor[s.status],
                            borderLeftWidth: '3px',
                        }"
                        @click="push('MShopDetail', { id: s.id })"
                    >
                        {{ s.code }}
                    </button>
                </div>
                <dl
                    class="mt-4 grid grid-cols-2 gap-x-4 gap-y-3 border-t border-[#f0f0f2] pt-3"
                >
                    <div v-for="f in floorStats" :key="f.label">
                        <dt class="text-[12px] text-[#737373]">
                            {{ $t(f.label) }}
                        </dt>
                        <dd
                            class="text-[15px] font-bold tabular-nums"
                            :class="f.tone"
                        >
                            {{ $tr(f.value)
                            }}<span
                                class="ml-1 text-[11px] font-normal text-[#a3a3a3]"
                                >{{ $tr(f.note) }}</span
                            >
                        </dd>
                    </div>
                </dl>
            </div>

            <!-- Debtors watchlist -->
            <div :class="card" class="overflow-hidden">
                <div class="flex items-center justify-between px-4 pt-3.5 pb-2">
                    <div>
                        <p :class="title" class="flex items-center gap-2">
                            {{ $t('Debtors watchlist')
                            }}<span
                                class="rounded-full bg-[#fee2e2] px-2 text-[11px] leading-5 font-semibold text-[#ef4444] tabular-nums"
                                >{{ priorityDebtors.length }}</span
                            >
                        </p>
                        <p class="text-[12.5px] text-[#737373]">
                            {{ $t('Ranked by days overdue and balance') }}
                        </p>
                    </div>
                    <button
                        class="flex shrink-0 items-center text-[13px] font-semibold text-[#0071e3]"
                        @click="push('MInvoices')"
                    >
                        {{ $t('All') }}<ChevronRight :size="16" />
                    </button>
                </div>
                <template v-if="topDebtors.length">
                    <button
                        v-for="item in topDebtors"
                        :key="item.invoice.id"
                        class="m-ripple flex w-full items-center gap-3 border-t border-[#f0f0f2] px-4 py-2.5 text-left active:bg-black/[.03]"
                        @click="
                            openSheet('PaySheet', {
                                invoiceId: item.invoice.id,
                            })
                        "
                    >
                        <AvatarInitialsComponent
                            :name="item.tenant?.contactName ?? 'Tenant'"
                            size="md"
                            variant="soft"
                            class="shrink-0"
                        />
                        <span class="min-w-0 flex-1">
                            <span
                                class="block truncate text-[14.5px] font-medium"
                                >{{ item.tenant?.contactName }}</span
                            >
                            <span
                                class="flex items-center gap-1.5 text-[12px] text-[#737373]"
                            >
                                <b
                                    class="rounded bg-[#f0f0f2] px-1.5 font-semibold text-[#525252] tabular-nums"
                                    >{{ item.invoice.shopCode }}</b
                                >
                                <span
                                    :class="
                                        item.invoice.daysLate > 0
                                            ? 'font-medium text-[#ef4444]'
                                            : 'font-medium text-[#f97316]'
                                    "
                                    >{{
                                        item.invoice.daysLate > 0
                                            ? $t(':ad overdue', { a: String(item.invoice.daysLate) })
                                            : $t('Partial')
                                    }}</span
                                >
                                <span class="truncate"
                                    >· {{ $tr(item.invoice.periodLabel) }}</span
                                >
                            </span>
                        </span>
                        <b
                            class="shrink-0 text-[13.5px] tabular-nums"
                            :class="
                                item.invoice.daysLate > 0
                                    ? 'text-[#ef4444]'
                                    : 'text-[#b45309]'
                            "
                            >{{ formatFCFA(item.balance) }}</b
                        >
                    </button>
                </template>
                <div
                    v-else
                    class="flex flex-col items-center border-t border-[#f0f0f2] py-8 text-center"
                >
                    <span
                        class="grid size-10 place-items-center rounded-full bg-[#dcfce7] text-[#16a34a]"
                        ><Check :size="20"
                    /></span>
                    <p class="mt-2 text-[14.5px] font-bold">
                        {{ $t('No overdue arrears') }}
                    </p>
                    <p class="text-[12.5px] text-[#737373]">
                        {{ $t('Every tenant is up to date on rent.') }}
                    </p>
                </div>
            </div>

            <!-- Collected by zone managers -->
            <div :class="card" class="p-4">
                <p :class="title">{{ $t('Collected by zone managers') }}</p>
                <p class="mb-2 text-[12.5px] text-[#737373]">
                    {{
                        $t(':a collected to date', {
                            a: String(formatFCFA(collectorTotal)),
                        })
                    }}
                </p>
                <div
                    v-for="r in collectorRows"
                    :key="r.id"
                    class="flex items-center gap-3 border-t border-[#f0f0f2] py-2.5 first:border-t-0"
                >
                    <AvatarInitialsComponent
                        :name="r.name"
                        size="md"
                        variant="soft"
                        class="shrink-0"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="flex items-baseline justify-between gap-2"
                            ><span class="truncate text-[14px] font-medium">{{
                                r.name
                            }}</span
                            ><b class="shrink-0 text-[13.5px] tabular-nums">{{
                                formatFCFA(r.collected)
                            }}</b></span
                        >
                        <span class="mt-1 block h-1.5 rounded-full bg-[#e5e5e5]"
                            ><i
                                class="block h-full rounded-full"
                                :class="
                                    r.pct >= 90
                                        ? 'bg-[#22c55e]'
                                        : r.pct >= 60
                                          ? 'bg-[#0071e3]'
                                          : 'bg-[#f59e0b]'
                                "
                                :style="{ width: r.pct + '%' }"
                        /></span>
                    </span>
                </div>
                <p
                    v-if="!collectorRows.length"
                    class="py-4 text-center text-[12.5px] text-[#a3a3a3]"
                >
                    {{ $t('No zone managers yet.') }}
                </p>
            </div>

        </div>
    </MPage>
</template>
