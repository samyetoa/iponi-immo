<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import MSelectBar from '../MSelectBar.vue';
import MSelectToggle from '../MSelectToggle.vue';
import { useSelectMode } from '../useSelectMode';
import {
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Plus,
    Search,
    SlidersHorizontal,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import MAvatar from '../MAvatar.vue';
import MPage from '../MPage.vue';
import MSegmented from '../MSegmented.vue';
import { openSheet, push, vibrate } from '../nav';
import { complexF, cycleF } from '../subscriptionFilters';
import { COLORS } from '../ui';
import { daysBetween, formatDate, formatStart, leaseProgress, TODAY } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

const { filteredLeases, getTenantById } = useBoutikFlowStore();

type Lease = (typeof filteredLeases.value)[number];
type Tab = 'All' | 'Active' | 'Expiring Soon';
const TABS: { k: Tab; l: string }[] = [
    { k: 'All', l: 'All' },
    { k: 'Active', l: 'Active' },
    { k: 'Expiring Soon', l: 'Expiring soon' },
];
const tab = ref<Tab>('All');
const q = ref('');
const open = ref<Set<string>>(new Set());
const PER = 8;
const page = ref(1);

const tenantName = (l: Lease) => getTenantById(l.tenantId)?.contactName ?? '—';
const inTab = (l: Lease, t: Tab) => t === 'All' || l.status === t;
// Counts are per subscriber (one tenant with 3 shops counts once), like the desktop tabs.
const tabCount = (t: Tab) =>
    new Set(
        filteredLeases.value.filter((l) => inTab(l, t)).map((l) => l.tenantId),
    ).size;

// One card per subscriber: all of a tenant's shops grouped together.
type Grp = { id: string; leases: Lease[] };
const groups = computed<Grp[]>(() => {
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

const pages = computed(() => Math.max(1, Math.ceil(groups.value.length / PER)));
const rows = computed(() =>
    groups.value.slice((page.value - 1) * PER, page.value * PER),
);
const from = computed(() =>
    groups.value.length ? (page.value - 1) * PER + 1 : 0,
);
const to = computed(() => Math.min(page.value * PER, groups.value.length));
const goTo = (n: number) => {
    page.value = Math.min(Math.max(1, n), pages.value);
    open.value = new Set();
    vibrate(4);
    document
        .querySelector<HTMLElement>('.m-app .m-scroll')
        ?.scrollTo({ top: 0, behavior: 'smooth' });
};
watch(groups, () => {
    if (page.value > pages.value) page.value = pages.value;
});
watch([tab, q, complexF, cycleF], () => {
    page.value = 1;
    open.value = new Set();
});

const sumRent = (g: Grp) => g.leases.reduce((a, l) => a + l.monthlyRent, 0);
const nearest = (g: Grp) =>
    [...g.leases].sort((a, b) => a.endDate.localeCompare(b.endDate))[0]!;
const isExpiring = (g: Grp) => g.leases.some((l) => l.status !== 'Active');
const cycleLabel = (g: Grp) => {
    const c = [...new Set(g.leases.map((l) => l.billingCycle))];
    return c.length === 1 ? c[0]! : 'Mixed';
};
const daysLeft = (l: Lease) => daysBetween(TODAY, l.endDate);
const termLabel = (l: Lease) => {
    const n = daysLeft(l);
    return n < 0
        ? trans('ended :ad ago', { a: String(-n) })
        : n === 0
          ? 'ends today'
          : trans(':a days left', { a: String(n) });
};

const activeFilters = computed(
    () => [complexF.value, cycleF.value].filter(Boolean).length,
);
const reset = () => {
    q.value = complexF.value = cycleF.value = '';
    tab.value = 'All';
};
// Long press on a subscriber → the contract detail in a bottom sheet (a short tap still expands the card).
let pressTimer: ReturnType<typeof setTimeout> | undefined;
let pressed = false;
let px = 0,
    py = 0;
const pressStart = (e: PointerEvent, id: string) => {
    pressed = false;
    px = e.clientX;
    py = e.clientY;
    clearTimeout(pressTimer);
    pressTimer = setTimeout(() => {
        pressed = true;
        vibrate(14);
        openSheet('SubscriptionSheet', { tenantId: id });
    }, 450);
};
const pressMove = (e: PointerEvent) => {
    if (Math.abs(e.clientX - px) > 8 || Math.abs(e.clientY - py) > 8)
        clearTimeout(pressTimer);
};
const pressEnd = () => clearTimeout(pressTimer);
const tap = (id: string) => {
    if (pressed) {
        pressed = false;
        return;
    }
    toggle(id);
};
const toggle = (id: string) => {
    const n = new Set(open.value);
    n.has(id) ? n.delete(id) : n.add(id);
    open.value = n;
};

function openFilters() {
    (document.activeElement as HTMLElement | null)?.blur(); // don't keep the keyboard / focus ring while the sheet opens
    openSheet('SubscriptionFilterSheet');
}

// New lease → the full "Rent a Shop" form (shops, customer, cycle, dates), same as desktop
const newLease = () => openSheet('RentSheet');

// Administrators: "Select" mode to delete one or several rows.
const sel = useSelectMode();
const expandSelected = (id: string) =>
    rows.value.find((g) => g.id === id)?.leases.map((l) => l.id) ?? [];
</script>

<template>
    <MPage :title="$t('Subscriptions')">
        <template #trailing>
            <MSelectToggle :sel="sel" />
        </template>
        <!-- Search -->
        <div class="px-4">
            <div
                class="flex h-12 items-center gap-3 rounded-xl bg-[#e9eaee] pr-1.5 pl-4 transition-colors focus-within:bg-[#e1e3e8]"
            >
                <Search
                    :size="18"
                    :stroke-width="2.2"
                    class="shrink-0 text-[#44474e]"
                />
                <input
                    v-model="q"
                    :placeholder="$t('Tenant, shop, complex…')"
                    class="min-w-0 flex-1 bg-transparent text-[16px] outline-none placeholder:text-[#5c5f66]"
                />
                <button
                    v-if="q"
                    type="button"
                    class="grid size-5 place-items-center rounded-full bg-[#44474e]/20"
                    :aria-label="$t('Clear')"
                    @click="q = ''"
                >
                    <X :size="12" :stroke-width="2.8" />
                </button>
                <button
                    type="button"
                    class="relative grid size-9 shrink-0 place-items-center rounded-lg transition active:bg-black/10"
                    :class="
                        activeFilters
                            ? 'bg-[#0071e3]/15 text-[#0071e3]'
                            : 'text-[#44474e]'
                    "
                    :aria-label="$t('Filters')"
                    @pointerdown.prevent
                    @click="openFilters"
                >
                    <SlidersHorizontal :size="18" :stroke-width="2.2" />
                    <span
                        v-if="activeFilters"
                        class="absolute top-0 right-0 grid size-4 place-items-center rounded-full bg-[#0071e3] text-[10px] font-bold text-white"
                        >{{ activeFilters }}</span
                    >
                </button>
            </div>
        </div>

        <!-- Material primary tabs -->
        <MSegmented
            :model-value="tab"
            class="mt-3"
            @update:model-value="tab = $event as Tab"
            :options="
                TABS.map((t) => ({ k: t.k, l: $t(t.l), n: tabCount(t.k) }))
            "
        />

        <!-- Subscribers -->
        <section class="px-4 pt-4">
            <div class="flex items-baseline justify-between pb-2">
                <h3 class="text-[17px] leading-6 font-bold tracking-tight">
                    {{ $t('Lease contracts') }}
                </h3>
                <span class="text-[12.5px] text-[#737373]">{{
                    $t(':n subscribers', { n: String(groups.length) })
                }}</span>
            </div>

            <div v-if="groups.length" class="flex flex-col gap-2">
                <div
                    v-for="g in rows"
                    :class="sel.cls(g.id)"
                    @click.capture="sel.tap($event, g.id)"
                    :key="g.id"
                    class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                >
                    <button
                        class="block w-full px-3.5 py-3 text-left active:bg-black/[.03]"
                        :aria-expanded="open.has(g.id)"
                        @click="tap(g.id)"
                        @pointerdown="pressStart($event, g.id)"
                        @pointermove="pressMove"
                        @pointerup="pressEnd"
                        @pointercancel="pressEnd"
                        @pointerleave="pressEnd"
                        @contextmenu.prevent
                    >
                        <div class="flex items-center gap-3">
                            <MAvatar
                                :initials="
                                    getTenantById(g.id)?.avatarInitials ?? '?'
                                "
                                :color="getTenantById(g.id)?.accentColor"
                                :size="38"
                            />
                            <div class="min-w-0 flex-1">
                                <p
                                    class="truncate text-[15px] leading-5 font-bold"
                                >
                                    {{ tenantName(g.leases[0]!) }}
                                </p>
                                <p
                                    class="flex items-center gap-1 truncate text-[12.5px] text-[#737373]"
                                >
                                    <span
                                        v-for="l in g.leases.slice(0, 3)"
                                        :key="l.id"
                                        class="rounded-md bg-[#f0f0f2] px-1.5 text-[11.5px] font-semibold text-[#171717] tabular-nums"
                                        >{{ l.shopCode }}</span
                                    >
                                    <span v-if="g.leases.length > 3"
                                        >+{{ g.leases.length - 3 }}</span
                                    >
                                    <span class="truncate"
                                        >· {{ $t(cycleLabel(g)) }}</span
                                    >
                                </p>
                            </div>
                            <div class="shrink-0 text-right">
                                <p
                                    class="text-[14px] leading-5 font-bold tabular-nums"
                                >
                                    {{ formatFCFA(sumRent(g)) }}
                                </p>
                                <span
                                    class="inline-block rounded-full px-2 py-px text-[11px] font-bold"
                                    :class="
                                        !isExpiring(g)
                                            ? 'm-tag-ok'
                                            : 'm-tag-warn'
                                    "
                                    >{{
                                        !isExpiring(g)
                                            ? $t('Active')
                                            : $t('Expiring soon')
                                    }}</span
                                >
                            </div>
                        </div>
                        <div
                            class="mt-2.5 h-1 overflow-hidden rounded-full bg-[#f0f0f2]"
                        >
                            <i
                                class="block h-full rounded-full"
                                :style="{
                                    width: leaseProgress(nearest(g)) + '%',
                                    background: isExpiring(g)
                                        ? COLORS.orange
                                        : COLORS.indigo,
                                }"
                            />
                        </div>
                        <p
                            class="mt-1 flex items-center justify-between text-[11.5px] text-[#737373] tabular-nums"
                        >
                            <span
                                >{{ g.leases.length > 1 ? $t('Next: ') : ''
                                }}{{ leaseProgress(nearest(g)) }}% ·
                                {{ $tr(termLabel(nearest(g))) }}</span
                            >
                            <ChevronDown
                                :size="16"
                                class="text-[#a3a3a3] transition-transform"
                                :class="open.has(g.id) ? 'rotate-180' : ''"
                            />
                        </p>
                    </button>

                    <!-- Contract detail per shop -->
                    <ul
                        v-if="open.has(g.id)"
                        class="divide-y divide-[#f0f0f2] border-t border-[#f0f0f2] bg-[#fafafb]"
                    >
                        <li v-for="l in g.leases" :key="l.id">
                            <button
                                class="flex w-full items-center gap-3 px-3.5 py-2.5 text-left active:bg-black/[.04]"
                                @click="push('MShopDetail', { id: l.shopId })"
                            >
                                <span
                                    class="grid h-9 min-w-11 place-items-center rounded-lg bg-white px-1.5 text-[13px] font-bold tabular-nums shadow-[0_0_0_1px_rgba(0,0,0,.06)]"
                                    >{{ l.shopCode }}</span
                                >
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="block truncate text-[13.5px] font-semibold"
                                        >{{ formatFCFA(l.monthlyRent) }}
                                        <span class="font-normal text-[#737373]"
                                            >· {{ $t(l.billingCycle) }}</span
                                        ></span
                                    >
                                    <span
                                        class="block truncate text-[12px] text-[#737373] tabular-nums"
                                        >{{ l.complexName }} ·
                                        {{ formatStart(l.startDate, l.startUnknown) }} →
                                        {{ formatDate(l.endDate) }}</span
                                    >
                                </span>
                                <span
                                    class="shrink-0 text-[11.5px]"
                                    :class="
                                        daysLeft(l) <= 60
                                            ? 'font-semibold text-[#c2410c]'
                                            : 'text-[#737373]'
                                    "
                                    >{{ $tr(termLabel(l)) }}</span
                                >
                            </button>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Pagination (shown after 8 results) -->
            <nav
                v-if="groups.length > PER"
                class="mt-3 flex items-center justify-between rounded-2xl bg-white px-2 py-1.5 shadow-[0_1px_2px_rgba(0,0,0,.05)]"
                :aria-label="$t('Pagination')"
            >
                <button
                    class="m-ripple grid size-11 place-items-center rounded-full disabled:opacity-30"
                    :disabled="page === 1"
                    :aria-label="$t('Previous page')"
                    @click="goTo(page - 1)"
                >
                    <ChevronLeft :size="22" />
                </button>
                <p class="text-center text-[13px] text-[#44474e] tabular-nums">
                    <b class="text-[14px] text-[#171717]"
                        >{{ from }}–{{ to }}</b
                    >
                    {{ $t('of') }} {{ groups.length }}
                    <span class="block text-[11.5px] text-[#737373]"
                        >{{ $t('Page') }} {{ page }} / {{ pages }}</span
                    >
                </p>
                <button
                    class="m-ripple grid size-11 place-items-center rounded-full disabled:opacity-30"
                    :disabled="page === pages"
                    :aria-label="$t('Next page')"
                    @click="goTo(page + 1)"
                >
                    <ChevronRight :size="22" />
                </button>
            </nav>

            <div
                v-if="!groups.length"
                class="grid place-items-center gap-1 px-8 py-14 text-center"
            >
                <span
                    class="mb-2 grid size-12 place-items-center rounded-full bg-white shadow-[0_1px_2px_rgba(0,0,0,.06)]"
                    ><Search :size="22" class="text-[#737373]"
                /></span>
                <p class="text-[16px] font-bold">
                    {{ $t('No subscriptions match your filters.') }}
                </p>
                <button
                    class="mt-1 text-[14px] font-semibold text-[#0071e3]"
                    @click="reset"
                >
                    {{ $t('Reset filters') }}
                </button>
            </div>
        </section>

        <!-- FAB: New lease -->
        <template v-if="sel.on" #bottom>
            <MSelectBar :sel="sel" type="lease" :all-ids="rows.map((x) => x.id)" :expand="expandSelected" />
        </template>
        <template v-else #bottom>
            <div class="pointer-events-none flex justify-end px-4 pb-4">
                <button
                    class="pointer-events-auto grid size-14 place-items-center rounded-full bg-[#0071e3] text-white shadow-[0_1px_3px_rgba(0,0,0,.3),0_4px_8px_3px_rgba(0,0,0,.15)] transition-colors active:bg-[#0062c4]"
                    :aria-label="$t('New lease')"
                    @click="newLease"
                >
                    <Plus :size="26" :stroke-width="2.2" />
                </button>
            </div>
        </template>
    </MPage>
</template>
