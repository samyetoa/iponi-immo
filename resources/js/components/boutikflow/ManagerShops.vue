<script setup lang="ts">
import { tr } from '@/lib/locale';
import BulkDeleteButton from './BulkDeleteButton.vue';
import RowDeleteButton from './RowDeleteButton.vue';
import {
    Building2,
    ChevronDown,
    ArrowRight,
    Download,
    FileText,
    LayoutGrid,
    List,
    Pencil,
    Plus,
    Search,
    Store,
    Wallet,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import PaginationComponent from './PaginationComponent.vue';
import {
    btnGhost,
    btnPrimary,
    TODAY,
    card,
    daysBetween,
    formatDate, formatStart,
    inputCls,
    leaseProgress,
    shopStatusStyle,
} from './shared';
import StatStrip from './StatStrip.vue';
import { exportOccupancyPdf } from '@/lib/pdf/exports';
import { can, isZoneManager } from './access';
import { zones } from './zonesData';
import ShopDetail from './ShopDetail.vue';
import {
    visibleComplexes,
    formatFCFA,
    useBoutikFlowStore,
} from './useBoutikFlowStore';

const {
    shopDetailId: detailId,
    navFilter,
    state,
    getTenantById,
    isAddShopModalOpen,
    openEditShop,
    openRentShopModal,
    openShopDrawer,
    pushToast,
    assignShopsToZone,
} = useBoutikFlowStore();
onBeforeUnmount(() => {
    detailId.value = null;
});

type Shop = (typeof state.shops)[number];

const TABS = [
    ['All', 'All'],
    ['Available', 'Available'],
    ['Occupied', 'Occupied'],
    ['Overdue', 'Overdue'],
] as const;
type Tab = (typeof TABS)[number][0];
const tab = ref<Tab>('All');
watch(
    navFilter,
    (n) => {
        if (n?.tab === 'shops') tab.value = n.value as Tab;
    },
    { immediate: true },
);

const view = ref<'table' | 'grid'>('table');
const q = ref('');
const page = ref(1);
const PER = 8;

const showFilters = ref(false);
const complexF = ref('');
const zoneOf = (s: { complexId: string }) =>
    zones.find((z) => z.id === s.complexId);
const floorF = ref('');
const minRent = ref<number | ''>('');
const maxRent = ref<number | ''>('');
const floorOpts = computed(() =>
    [...new Set(state.shops.map((s) => s.floor))].sort(),
);
const activeFilterCount = computed(
    () =>
        [complexF.value, floorF.value, minRent.value, maxRent.value].filter(
            (v) => v !== '',
        ).length,
);

const inTab = (s: Shop, t: Tab) =>
    t === 'All' ||
    (t === 'Available' && s.status === 'available') ||
    (t === 'Occupied' && s.status !== 'available') ||
    (t === 'Overdue' && s.status === 'overdue');
const tabCount = (t: Tab) => state.shops.filter((s) => inTab(s, t)).length;

const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return state.shops.filter((x) => {
        const name = getTenantById(x.tenantId)?.contactName ?? '';
        return (
            inTab(x, tab.value) &&
            (!complexF.value || x.complexId === complexF.value) &&
            (!floorF.value || x.floor === floorF.value) &&
            (minRent.value === '' || x.monthlyRent >= minRent.value) &&
            (maxRent.value === '' || x.monthlyRent <= maxRent.value) &&
            (!s ||
                `${x.code} ${name} ${x.complexName}`.toLowerCase().includes(s))
        );
    });
});
const pages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / PER)),
);
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
watch([tab, q, complexF, floorF, minRent, maxRent], () => {
    page.value = 1;
    expanded.value = new Set();
});
const resetFilters = () => {
    complexF.value = floorF.value = '';
    minRent.value = maxRent.value = '';
    q.value = '';
    tab.value = 'All';
};

// ── Stats ──
const occupied = computed(
    () => state.shops.filter((s) => s.status !== 'available').length,
);
const potential = computed(() =>
    state.shops.reduce((a, s) => a + s.monthlyRent, 0),
);
const rented = computed(() =>
    state.shops
        .filter((s) => s.status !== 'available')
        .reduce((a, s) => a + s.monthlyRent, 0),
);
const pctOcc = computed(() =>
    state.shops.length
        ? Math.round((occupied.value / state.shops.length) * 100)
        : 0,
);

// ── Expand + select ──
const expanded = ref<Set<string>>(new Set());
const toggle = (id: string) => {
    const n = new Set(expanded.value);
    n.has(id) ? n.delete(id) : n.add(id);
    expanded.value = n;
};
const selected = ref<Set<string>>(new Set());
const allIds = computed(() => filtered.value.map((s) => s.id));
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
const bulkZone = (zoneId: string) => {
    if (!zoneId) return;
    assignShopsToZone([...selected.value], zoneId);
    selected.value = new Set();
};
const selectedShops = computed(() =>
    state.shops.filter((s) => selected.value.has(s.id)),
);

const leaseOf = (s: Shop) => state.leases.find((l) => l.shopCode === s.code);
const leaseLeft = (s: Shop) => {
    const l = leaseOf(s);
    return l ? daysBetween(TODAY, l.endDate) : 0;
};

/** Shop occupation by zone as a PDF (for the zone picked in the filter, or all zones). */
const openOccupancyPdf = () => {
    void exportOccupancyPdf(complexF.value || undefined);
};

const exportCsv = (only = false) => {
    const src = only === true ? selectedShops.value : filtered.value;
    const csv = [
        ['Shop', 'Zone', 'Floor', 'Area m2', 'Rent', 'Tenant', 'Status'],
        ...src.map((s) => [
            s.code,
            zoneOf(s)?.name ?? s.complexName,
            s.floor,
            s.areaSqm,
            s.monthlyRent,
            getTenantById(s.tenantId)?.contactName ?? '',
            shopStatusStyle[s.status].label,
        ]),
    ]
        .map((r) => r.map((c) => `"${tr(c)}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = 'boutikflow-shops.csv';
    a.click();
    pushToast('Shops exported', 'boutikflow-shops.csv', 'indigo');
};
</script>

<template>
    <ShopDetail
        v-if="detailId"
        :key="detailId"
        :shop-id="detailId"
        @back="detailId = null"
    />
    <div v-else class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
                >
                    {{ $t('Portfolio') }}
                </p>
                <h1
                    class="text-[28px] font-semibold tracking-tight text-slate-900"
                >
                    {{ $t('Manage Spaces') }}
                </h1>
                <p class="text-sm text-slate-500">
                    {{
                        $t(':a units across :b complexes', {
                            a: String(state.shops.length),
                            b: String(visibleComplexes.length),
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
                    v-if="can('View reports')"
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="openOccupancyPdf"
                >
                    <FileText class="h-4 w-4" />{{ $t('Occupancy report') }}
                </button>
                <button
                    v-if="!isZoneManager"
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="isAddShopModalOpen = true"
                >
                    <Plus class="h-4 w-4" />{{ $t('Add New Shop') }}
                </button>
                <button
                    :class="btnPrimary"
                    class="!rounded-xl"
                    @click="openRentShopModal()"
                >
                    {{ $t('Rent Shop') }}
                </button>
            </div>
        </div>

        <StatStrip
            :lead="{
                label: 'Monthly rent roll',
                value: formatFCFA(rented),
                note: $t('of :a', { a: formatFCFA(potential) }),
            }"
            :items="[
                { label: 'Total shops', value: state.shops.length },
                {
                    label: 'Occupancy',
                    value: pctOcc + '%',
                    note: $t(':a let', { a: String(occupied) }),
                },
                {
                    label: 'Available',
                    value: tabCount('Available'),
                    tone: 'text-bf-accent',
                    onClick: () => (tab = 'Available'),
                },
                {
                    label: 'Overdue',
                    value: tabCount('Overdue'),
                    tone: 'text-rose-600',
                    onClick: () => (tab = 'Overdue'),
                },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{ $t('Shops & spaces') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{
                        $t(
                            'Click a row to expand it, or open the full shop drawer.',
                        )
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
                    :placeholder="$t('Space code, tenant, complex…')"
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
                <div class="ml-auto flex items-center gap-3">
                    <div class="flex rounded-lg bg-slate-100 p-0.5">
                        <button
                            class="rounded-md p-1.5"
                            :class="
                                view === 'table' && 'bg-bf-surface shadow-sm'
                            "
                            :aria-label="$t('Table view')"
                            @click="view = 'table'"
                        >
                            <List class="h-4 w-4" />
                        </button>
                        <button
                            class="rounded-md p-1.5"
                            :class="
                                view === 'grid' && 'bg-bf-surface shadow-sm'
                            "
                            :aria-label="$t('Card view')"
                            @click="view = 'grid'"
                        >
                            <LayoutGrid class="h-4 w-4" />
                        </button>
                    </div>
                    <button
                        type="button"
                        class="flex h-8 items-center gap-1.5 px-1 text-[12.5px] font-medium whitespace-nowrap transition"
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
                                >{{ $t('Zone') }}</label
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
                        <div class="w-44">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('Floor') }}</label
                            >
                            <div class="relative">
                                <Store
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><select
                                    v-model="floorF"
                                    :class="inputCls"
                                    class="!pl-9"
                                >
                                    <option value="">
                                        {{ $t('All floors') }}
                                    </option>
                                    <option
                                        v-for="f in floorOpts"
                                        :key="f"
                                        :value="f"
                                    >
                                        {{ $tr(f) }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div class="w-44">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('Min rent') }}</label
                            >
                            <div class="relative">
                                <Wallet
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><input
                                    v-model.number="minRent"
                                    type="number"
                                    min="0"
                                    placeholder="0"
                                    :class="inputCls"
                                    class="!pl-9"
                                />
                            </div>
                        </div>
                        <div class="w-44">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('Max rent') }}</label
                            >
                            <div class="relative">
                                <Wallet
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><input
                                    v-model.number="maxRent"
                                    type="number"
                                    min="0"
                                    :placeholder="$t('Any')"
                                    :class="inputCls"
                                    class="!pl-9"
                                />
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

            <!-- Table -->
            <div v-if="view === 'table'" class="overflow-x-auto">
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
                            <th class="p-3.5 text-left">{{ $t('Shop') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Tenant') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Zone') }}</th>
                            <th class="p-3.5 text-right">{{ $t('Area') }}</th>
                            <th class="p-3.5 text-right">
                                {{ $t('Rent / mo') }}
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Status') }}</th>
                            <th class="w-28 p-3.5 pr-6" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template v-for="s in rows" :key="s.id">
                            <tr
                                class="cursor-pointer transition"
                                :class="
                                    expanded.has(s.id)
                                        ? 'bg-slate-50'
                                        : selected.has(s.id)
                                          ? 'bg-bf-accent/[0.04]'
                                          : 'hover:bg-slate-50/70'
                                "
                                @click="toggle(s.id)"
                            >
                                <td class="w-12 p-3.5 pl-6" @click.stop>
                                    <input
                                        type="checkbox"
                                        class="bf-check"
                                        :checked="selected.has(s.id)"
                                        :aria-label="$t('Select :a', { a: String(s.code) })"
                                        @change="toggleSel(s.id)"
                                    />
                                </td>
                                <td class="p-3.5">
                                    <div class="flex items-center gap-3">
                                        <span
                                            class="text-[15px] font-bold tabular-nums"
                                            >{{ s.code }}</span
                                        >
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <div
                                        v-if="getTenantById(s.tenantId)"
                                        class="flex items-center gap-2.5"
                                    >
                                        <AvatarInitialsComponent
                                            :name="
                                                getTenantById(s.tenantId)!
                                                    .contactName
                                            "
                                            size="sm"
                                            variant="soft"
                                        /><div class="min-w-0">
                                            <span class="block text-slate-700">{{
                                                getTenantById(s.tenantId)!
                                                    .contactName
                                            }}</span>
                                            <span
                                                v-if="leaseOf(s)?.activity"
                                                class="block truncate text-[11.5px] text-slate-400"
                                                >{{ leaseOf(s)!.activity }}</span
                                            >
                                        </div>
                                    </div>
                                    <span v-else class="text-slate-400">{{
                                        $t('— Vacant —')
                                    }}</span>
                                </td>
                                <td class="p-3.5">
                                    <p class="font-medium text-slate-800">
                                        {{ zoneOf(s)?.name ?? s.complexName }}
                                    </p>
                                    <p class="text-xs text-slate-400">
                                        {{ zoneOf(s)?.town ?? '—' }} ·
                                        {{ $tr(s.floor) }}
                                    </p>
                                </td>
                                <td
                                    class="p-3.5 text-right text-slate-600 tabular-nums"
                                >
                                    {{ s.areaSqm }} m²
                                </td>
                                <td
                                    class="p-3.5 text-right font-medium tabular-nums"
                                >
                                    {{ formatFCFA(s.monthlyRent) }}
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                        :class="shopStatusStyle[s.status].badge"
                                        >{{
                                            $t(shopStatusStyle[s.status].label)
                                        }}</span
                                    >
                                </td>
                                <td class="p-3.5 pr-6" @click.stop>
                                    <div
                                        class="flex items-center justify-end gap-2"
                                    >
                                        <button
                                            type="button"
                                            class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                            :aria-label="$t('Edit :a', { a: String(s.code) })"
                                            :title="$t('Edit shop')"
                                            @click="openEditShop(s.id)"
                                        >
                                            <Pencil class="h-4 w-4" /></button
                                        ><button
                                            type="button"
                                            class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                            :aria-label="$t('Open :a', { a: String(s.code) })"
                                            :title="$t('Open shop')"
                                            @click="detailId = s.id"
                                        >
                                            <ArrowRight class="h-4 w-4" />
                                        </button>
                                        <RowDeleteButton type="shop" :id="s.id" :name="s.code" />
                                    </div>
                                </td>
                            </tr>
                            <Transition
                                name="bf-unfold"
                                :duration="{ enter: 380, leave: 200 }"
                            >
                                <tr v-if="expanded.has(s.id)">
                                    <td
                                        colspan="8"
                                        class="border-t border-slate-100 bg-slate-50 p-0"
                                    >
                                        <div class="bf-unfold-grid">
                                            <div class="bf-unfold-inner">
                                                <div class="px-6 pt-5 pb-6">
                                                    <div
                                                        class="mb-4 flex flex-wrap items-center justify-between gap-3"
                                                    >
                                                        <p
                                                            class="text-[13px] text-slate-500"
                                                        >
                                                            <span
                                                                class="font-medium text-slate-900"
                                                                >{{
                                                                    $t(
                                                                        'Shop :a',
                                                                        {
                                                                            a: String(
                                                                                s.code,
                                                                            ),
                                                                        },
                                                                    )
                                                                }}</span
                                                            >
                                                            ·
                                                            {{
                                                                s.complexName
                                                            }}
                                                            · {{ $tr(s.floor) }}
                                                        </p>
                                                        <div class="flex gap-2">
                                                            <button
                                                                class="flex h-8 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 text-[12.5px] font-medium text-slate-700 transition hover:bg-slate-50"
                                                                @click.stop="
                                                                    openEditShop(
                                                                        s.id,
                                                                    )
                                                                "
                                                            >
                                                                <Pencil
                                                                    class="h-3.5 w-3.5"
                                                                />{{
                                                                    $t('Edit')
                                                                }}
                                                            </button>
                                                            <button
                                                                class="h-8 rounded-xl border border-slate-200 bg-white px-3.5 text-[12.5px] font-medium text-slate-700 transition hover:bg-slate-50"
                                                                @click.stop="
                                                                    detailId =
                                                                        s.id
                                                                "
                                                            >
                                                                {{
                                                                    $t(
                                                                        'Open details',
                                                                    )
                                                                }}
                                                            </button>
                                                            <button
                                                                v-if="
                                                                    s.status ===
                                                                    'available'
                                                                "
                                                                class="h-8 rounded-xl bg-bf-accent px-4 text-[12.5px] font-medium text-white transition hover:bg-bf-accent-hover"
                                                                @click.stop="
                                                                    openRentShopModal(
                                                                        s.id,
                                                                    )
                                                                "
                                                            >
                                                                {{
                                                                    $t(
                                                                        'Rent this shop',
                                                                    )
                                                                }}
                                                            </button>
                                                        </div>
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
                                                                    $t('Space')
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
                                                                                'Zone',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium"
                                                                    >
                                                                        {{
                                                                            zoneOf(
                                                                                s,
                                                                            )
                                                                                ?.name ??
                                                                            s.complexName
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
                                                                                'Floor',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium"
                                                                    >
                                                                        {{
                                                                            $tr(s.floor)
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
                                                                                'Area',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            s.areaSqm
                                                                        }}
                                                                        m²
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
                                                                                'Per m²',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            s.areaSqm
                                                                                ? formatFCFA(
                                                                                      Math.round(
                                                                                          s.monthlyRent /
                                                                                              s.areaSqm,
                                                                                      ),
                                                                                  )
                                                                                : '—'
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                            </dl>
                                                        </div>
                                                        <div
                                                            class="rounded-xl border border-slate-100 bg-white p-4"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                            >
                                                                {{
                                                                    $t('Tenant')
                                                                }}
                                                            </p>
                                                            <template
                                                                v-if="
                                                                    getTenantById(
                                                                        s.tenantId,
                                                                    )
                                                                "
                                                            >
                                                                <div
                                                                    class="mb-3 flex items-center gap-2.5"
                                                                >
                                                                    <AvatarInitialsComponent
                                                                        :name="
                                                                            getTenantById(
                                                                                s.tenantId,
                                                                            )!
                                                                                .contactName
                                                                        "
                                                                        size="sm"
                                                                        variant="soft"
                                                                    />
                                                                    <p
                                                                        class="text-[13px] font-medium"
                                                                    >
                                                                        {{
                                                                            getTenantById(
                                                                                s.tenantId,
                                                                            )!
                                                                                .contactName
                                                                        }}
                                                                    </p>
                                                                </div>
                                                                <template
                                                                    v-if="
                                                                        leaseOf(
                                                                            s,
                                                                        )
                                                                    "
                                                                >
                                                                    <div
                                                                        class="h-1.5 rounded-full bg-slate-200"
                                                                    >
                                                                        <div
                                                                            class="h-full rounded-full bg-bf-accent"
                                                                            :style="{
                                                                                width:
                                                                                    leaseProgress(
                                                                                        leaseOf(
                                                                                            s,
                                                                                        )!,
                                                                                    ) +
                                                                                    '%',
                                                                            }"
                                                                        />
                                                                    </div>
                                                                    <p
                                                                        class="mt-1.5 text-[11px] text-slate-400"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Lease :a% elapsed · ends :b',
                                                                                {
                                                                                    a: String(
                                                                                        leaseProgress(
                                                                                            leaseOf(
                                                                                                s,
                                                                                            )!,
                                                                                        ),
                                                                                    ),
                                                                                    b: String(
                                                                                        formatDate(
                                                                                            leaseOf(
                                                                                                s,
                                                                                            )!
                                                                                                .endDate,
                                                                                        ),
                                                                                    ),
                                                                                },
                                                                            )
                                                                        }}
                                                                    </p>
                                                                </template>
                                                            </template>
                                                            <p
                                                                v-else
                                                                class="text-[12.5px] text-slate-400"
                                                            >
                                                                {{
                                                                    $t(
                                                                        'Vacant and ready to let.',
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
                                                                {{ $t('Rent') }}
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
                                                                                'Status',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd>
                                                                        <span
                                                                            class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                                                            :class="
                                                                                shopStatusStyle[
                                                                                    s
                                                                                        .status
                                                                                ]
                                                                                    .badge
                                                                            "
                                                                            >{{
                                                                                $t(
                                                                                    shopStatusStyle[
                                                                                        s
                                                                                            .status
                                                                                    ]
                                                                                        .label,
                                                                                )
                                                                            }}</span
                                                                        >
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
                                                                                'Monthly',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="text-[14px] font-semibold tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                s.monthlyRent,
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
                                                                                'Yearly',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                s.monthlyRent *
                                                                                    12,
                                                                            )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                            </dl>
                                                        </div>
                                                        <div class="rounded-xl border border-slate-100 bg-white p-4">
    <div class="mb-3 flex items-center justify-between">
        <p class="text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase">{{ $t('Lease') }}</p>
        <span v-if="leaseOf(s)" class="text-[11px] text-slate-400 tabular-nums">{{ leaseLeft(s) >= 0 ? $t(':a days left', { a: String(leaseLeft(s)) }) : $t('Ended') }}</span>
    </div>
    <template v-if="leaseOf(s)">
        <div class="h-1.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-bf-accent" :style="{ width: leaseProgress(leaseOf(s)!) + '%' }" /></div>
        <div class="mt-1.5 flex justify-between text-[11px] text-slate-400 tabular-nums"><span>{{ formatStart(leaseOf(s)!.startDate, leaseOf(s)!.startUnknown) }}</span><span>{{ formatDate(leaseOf(s)!.endDate) }}</span></div>
        <dl class="mt-3 space-y-2 text-[12.5px]">
            <div v-if="leaseOf(s)!.activity" class="flex justify-between gap-3"><dt class="text-slate-500">{{ $t('Activity') }}</dt><dd class="text-right font-medium">{{ leaseOf(s)!.activity }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">{{ $t('Billing cycle') }}</dt><dd class="font-medium">{{ $t(leaseOf(s)!.billingCycle) }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">{{ $t('Security deposit') }}</dt><dd class="font-medium tabular-nums">{{ formatFCFA(leaseOf(s)!.securityDeposit) }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">{{ $t('Rent per cycle') }}</dt><dd class="font-medium tabular-nums">{{ formatFCFA(leaseOf(s)!.monthlyRent) }}</dd></div>
        </dl>
    </template>
    <p v-else class="text-[12px] text-slate-400">{{ $t('No active lease.') }}</p>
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
                                colspan="8"
                                class="p-10 text-center text-slate-500"
                            >
                                {{ $t('No shops match your filters.') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Card view -->
            <div
                v-else
                class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
            >
                <button
                    v-for="s in rows"
                    :key="s.id"
                    class="rounded-2xl border border-slate-200 bg-white p-5 text-left transition hover:-translate-y-0.5 hover:shadow-lg"
                    @click="openShopDrawer(s.id)"
                >
                    <div class="flex items-start justify-between">
                        <span class="text-xl font-bold tabular-nums">{{
                            s.code
                        }}</span
                        ><span
                            class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                            :class="shopStatusStyle[s.status].badge"
                            >{{ $t(shopStatusStyle[s.status].label) }}</span
                        >
                    </div>
                    <p class="text-xs text-slate-500">
                        {{ s.complexName }} · {{ $tr(s.floor) }}
                    </p>
                    <div class="mt-4 flex justify-between text-sm">
                        <span class="text-slate-500 tabular-nums"
                            >{{ s.areaSqm }} m²</span
                        ><b class="tabular-nums">{{
                            formatFCFA(s.monthlyRent)
                        }}</b>
                    </div>
                    <p
                        class="mt-3 truncate border-t border-slate-100 pt-3 text-sm font-medium"
                    >
                        {{
                            getTenantById(s.tenantId)?.contactName ??
                            $t('— Vacant —')
                        }}
                    </p>
                </button>
                <p
                    v-if="!rows.length"
                    class="col-span-full py-10 text-center text-sm text-slate-500"
                >
                    {{ $t('No shops match your filters.') }}
                </p>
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
                                                selectedShops.reduce(
                                                    (a, s) => a + s.monthlyRent,
                                                    0,
                                                ),
                                            ),
                                        ),
                                    })
                                }}</span
                            >
                        </p>
                        <div class="h-5 w-px bg-white/15" />
                        <select
                            class="h-8 max-w-44 cursor-pointer rounded-full bg-white/10 px-3 text-[12.5px] font-medium text-white transition outline-none hover:bg-white/15"
                            :aria-label="$t('Assign to zone')"
                            @change="
                                bulkZone(
                                    ($event.target as HTMLSelectElement).value,
                                );
                                ($event.target as HTMLSelectElement).value = '';
                            "
                        >
                            <option value="" class="text-slate-900">
                                {{ $t('Assign to zone…') }}
                            </option>
                            <option
                                v-for="c in visibleComplexes"
                                :key="c.id"
                                :value="c.id"
                                class="text-slate-900"
                            >
                                {{ c.name }}
                            </option>
                        </select>
                        <button
                            class="h-8 rounded-full bg-white px-4 text-[12.5px] font-medium text-slate-900 transition hover:bg-slate-100"
                            @click="exportCsv(true)"
                        >
                            {{ $t('Export selected') }}
                        </button>
                        <BulkDeleteButton type="shop" :ids="selected" @done="selected = new Set()" />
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
