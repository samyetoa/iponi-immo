<script setup lang="ts">
import { tr } from '@/lib/locale';
import MSelectBar from '../MSelectBar.vue';
import MSelectToggle from '../MSelectToggle.vue';
import { useSelectMode } from '../useSelectMode';
import {
    ChevronDown,
    Download,
    Plus,
    Search,
    SlidersHorizontal,
    X,
} from '@lucide/vue';
import { computed, ref, toRef, watch } from 'vue';
import MAvatar from '../MAvatar.vue';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import { openSheet, push, vibrate } from '../nav';
import { shopF } from '../shopFilters';
import type { ShopTab } from '../shopFilters';
import { shopColor, shopLabel } from '../ui';
import { formatDate, leaseProgress } from '../../shared';
import { isZoneManager } from '../../access';
import { zones } from '../../zonesData';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

const { state, getTenantById, pushToast } = useBoutikFlowStore();
type Shop = (typeof state.shops)[number];

const TABS: { k: ShopTab; l: string }[] = [
    { k: 'All', l: 'All' },
    { k: 'Available', l: 'Available' },
    { k: 'Occupied', l: 'Occupied' },
    { k: 'Overdue', l: 'Overdue' },
];
const tab = toRef(shopF, 'tab');
const q = ref('');
const PER = 8;
const page = ref(1);
const expanded = ref<string | null>(null);

const zoneOf = (s: Shop) => zones.find((z) => z.id === s.complexId);
const inTab = (s: Shop, t: ShopTab) =>
    t === 'All' ||
    (t === 'Available' && s.status === 'available') ||
    (t === 'Occupied' && s.status !== 'available') ||
    (t === 'Overdue' && s.status === 'overdue');
const tabCount = (t: ShopTab) => state.shops.filter((s) => inTab(s, t)).length;
const activeFilters = computed(
    () =>
        [shopF.complex, shopF.floor, shopF.min, shopF.max].filter(
            (v) => v !== '',
        ).length,
);

const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return state.shops.filter((x) => {
        const name = getTenantById(x.tenantId)?.contactName ?? '';
        return (
            inTab(x, tab.value) &&
            (!shopF.complex || x.complexId === shopF.complex) &&
            (!shopF.floor || x.floor === shopF.floor) &&
            (shopF.min === '' || x.monthlyRent >= Number(shopF.min)) &&
            (shopF.max === '' || x.monthlyRent <= Number(shopF.max)) &&
            (!s ||
                `${x.code} ${name} ${x.complexName}`.toLowerCase().includes(s))
        );
    });
});
const total = computed(() => filtered.value.length);
const pages = computed(() => Math.max(1, Math.ceil(total.value / PER)));
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
const from = computed(() => (total.value ? (page.value - 1) * PER + 1 : 0));
const to = computed(() => Math.min(page.value * PER, total.value));
watch(
    [
        tab,
        q,
        () => shopF.complex,
        () => shopF.floor,
        () => shopF.min,
        () => shopF.max,
    ],
    () => {
        page.value = 1;
        expanded.value = null;
    },
);
watch(pages, (n) => {
    if (page.value > n) page.value = n;
});
const goTo = (n: number) => {
    page.value = Math.min(Math.max(1, n), pages.value);
    expanded.value = null;
    vibrate(4);
    document
        .querySelector<HTMLElement>('.m-app .m-scroll')
        ?.scrollTo({ top: 0, behavior: 'smooth' });
};
const reset = () => {
    q.value = shopF.complex = shopF.floor = shopF.min = shopF.max = '';
    tab.value = 'All';
};

// Stats (same as desktop strip)
const occupied = computed(
    () => state.shops.filter((s) => s.status !== 'available').length,
);
const rented = computed(() =>
    state.shops
        .filter((s) => s.status !== 'available')
        .reduce((a, s) => a + s.monthlyRent, 0),
);
const potential = computed(() =>
    state.shops.reduce((a, s) => a + s.monthlyRent, 0),
);
const pctOcc = computed(() =>
    state.shops.length
        ? Math.round((occupied.value / state.shops.length) * 100)
        : 0,
);

const leaseOf = (s: Shop) => state.leases.find((l) => l.shopCode === s.code);
const invoicesOf = (s: Shop) =>
    state.invoices.filter((i) => i.shopCode === s.code).slice(0, 4);
const toggle = (id: string) => {
    vibrate(4);
    expanded.value = expanded.value === id ? null : id;
};

const exportCsv = () => {
    const csv = [
        ['Shop', 'Zone', 'Floor', 'Area m2', 'Rent', 'Tenant', 'Status'],
        ...filtered.value.map((s) => [
            s.code,
            zoneOf(s)?.name ?? s.complexName,
            s.floor,
            s.areaSqm,
            s.monthlyRent,
            getTenantById(s.tenantId)?.contactName ?? '',
            shopLabel[s.status],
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
function openFilters() {
    (document.activeElement as HTMLElement | null)?.blur();
    openSheet('ShopFilterSheet');
}

// Administrators: "Select" mode to delete one or several rows.
const sel = useSelectMode();
</script>

<template>
    <MPage :title="$t('Shops')">
        <template #trailing>
            <MSelectToggle :sel="sel" />
            <button
                class="grid size-10 place-items-center rounded-full active:bg-black/10"
                :aria-label="$t('Export')"
                @click="exportCsv"
            >
                <Download :size="22" :stroke-width="2.1" />
            </button>
        </template>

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
                    :placeholder="$t('Space code, tenant, complex…')"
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

        <div
            role="tablist"
            class="no-scrollbar mt-3 flex overflow-x-auto border-b border-[#e5e5e5]"
        >
            <button
                v-for="t in TABS"
                :key="t.k"
                role="tab"
                :aria-selected="tab === t.k"
                class="m-ripple relative h-12 flex-1 px-3 text-[14px] font-medium whitespace-nowrap transition-colors"
                :class="tab === t.k ? 'text-[#0071e3]' : 'text-[#737373]'"
                @click="tab = t.k"
            >
                {{ $t(t.l)
                }}<span
                    class="ml-1.5 text-[12px] tabular-nums"
                    :class="tab === t.k ? 'text-[#0071e3]' : 'text-[#a3a3a3]'"
                    >{{ tabCount(t.k) }}</span
                >
                <i
                    v-if="tab === t.k"
                    class="absolute inset-x-3 bottom-0 h-[3px] rounded-t-full bg-[#0071e3]"
                />
            </button>
        </div>

        <section class="px-4 pt-3">
            <div
                class="flex items-baseline justify-between pb-2 text-[12.5px] text-[#737373]"
            >
                <span
                    >{{ $t(':a units', { a: String(state.shops.length) }) }} ·
                    {{ $t('Occupancy') }}
                    <b class="font-semibold text-[#171717]"
                        >{{ pctOcc }}%</b
                    ></span
                >
                <span
                    >{{ $t('Rent roll') }}
                    <b class="font-semibold text-[#171717] tabular-nums">{{
                        formatFCFA(rented)
                    }}</b
                    ><span class="tabular-nums">
                        / {{ formatFCFA(potential) }}</span
                    ></span
                >
            </div>

            <div v-if="rows.length" class="flex flex-col gap-2">
                <article
                    v-for="s in rows"
                    :class="sel.cls(s.id)"
                    @click.capture="sel.tap($event, s.id)"
                    :key="s.id"
                    class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                >
                    <button
                        class="m-ripple block w-full px-3.5 py-3 text-left active:bg-black/[.03]"
                        :aria-expanded="expanded === s.id"
                        @click="toggle(s.id)"
                    >
                        <span class="flex items-center gap-3">
                            <MAvatar
                                v-if="getTenantById(s.tenantId)"
                                :initials="
                                    getTenantById(s.tenantId)!.avatarInitials
                                "
                                :color="getTenantById(s.tenantId)!.accentColor"
                                :size="40"
                            />
                            <span
                                v-else
                                class="grid size-10 shrink-0 place-items-center rounded-full bg-[#f0f0f2] text-[12px] font-bold text-[#737373]"
                                >—</span
                            >
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center gap-2"
                                    ><b
                                        class="text-[16px] leading-5 tabular-nums"
                                        >{{ s.code }}</b
                                    >
                                    <span
                                        class="flex items-center gap-1 rounded-full bg-[#f0f0f2] px-2 py-0.5 text-[11px] font-semibold"
                                        ><i
                                            class="size-[6px] rounded-full"
                                            :style="{
                                                background: shopColor[s.status],
                                            }"
                                        />{{ $t(shopLabel[s.status]) }}</span
                                    ></span
                                >
                                <span
                                    class="block truncate text-[12.5px] text-[#737373]"
                                    >{{
                                        getTenantById(s.tenantId)
                                            ?.contactName ?? $t('— Vacant —')
                                    }}</span
                                >
                            </span>
                            <span class="flex shrink-0 flex-col items-end">
                                <b
                                    class="text-[14.5px] leading-5 tabular-nums"
                                    >{{ formatFCFA(s.monthlyRent) }}</b
                                >
                                <span class="text-[11.5px] text-[#737373]">{{
                                    $t('/ mo')
                                }}</span>
                            </span>
                        </span>
                        <span
                            class="mt-2.5 flex items-center gap-1.5 border-t border-[#f0f0f2] pt-2 text-[12px] text-[#737373]"
                        >
                            <span class="min-w-0 flex-1 truncate"
                                >{{ zoneOf(s)?.name ?? s.complexName }} ·
                                {{ $tr(s.floor) }} ·
                                <span class="tabular-nums"
                                    >{{ s.areaSqm }} m²</span
                                ></span
                            >
                            <ChevronDown
                                :size="16"
                                class="shrink-0 transition-transform"
                                :class="expanded === s.id ? 'rotate-180' : ''"
                            />
                        </span>
                    </button>

                    <div
                        v-if="expanded === s.id"
                        class="space-y-3 border-t border-[#f0f0f2] bg-[#fafafb] px-3.5 py-3 text-[12.5px]"
                    >
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                            <div>
                                <dt class="text-[#737373]">{{ $t('Zone') }}</dt>
                                <dd class="font-medium">
                                    {{ zoneOf(s)?.name ?? s.complexName
                                    }}<span class="text-[#737373]">
                                        · {{ zoneOf(s)?.town ?? '—' }}</span
                                    >
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">
                                    {{ $t('Floor') }}
                                </dt>
                                <dd class="font-medium">{{ $tr(s.floor) }}</dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">{{ $t('Area') }}</dt>
                                <dd class="font-medium tabular-nums">
                                    {{ s.areaSqm }} m²
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">
                                    {{ $t('Per m²') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{
                                        s.areaSqm
                                            ? formatFCFA(
                                                  Math.round(
                                                      s.monthlyRent / s.areaSqm,
                                                  ),
                                              )
                                            : '—'
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">
                                    {{ $t('Monthly') }}
                                </dt>
                                <dd class="font-semibold tabular-nums">
                                    {{ formatFCFA(s.monthlyRent) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">
                                    {{ $t('Yearly') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ formatFCFA(s.monthlyRent * 12) }}
                                </dd>
                            </div>
                        </dl>
                        <div v-if="getTenantById(s.tenantId)">
                            <p
                                class="mb-1 text-[11px] font-semibold tracking-wide text-[#737373] uppercase"
                            >
                                {{ $t('Tenant') }}
                            </p>
                            <p class="font-medium">
                                {{ getTenantById(s.tenantId)!.contactName }}
                            </p>
                            <template v-if="leaseOf(s)">
                                <div
                                    class="mt-1.5 h-1.5 rounded-full bg-[#e5e5e5]"
                                >
                                    <div
                                        class="h-full rounded-full bg-[#0071e3]"
                                        :style="{
                                            width:
                                                leaseProgress(leaseOf(s)!) +
                                                '%',
                                        }"
                                    />
                                </div>
                                <p class="mt-1 text-[11.5px] text-[#737373]">
                                    {{
                                        $t('Lease :a% elapsed · ends :b', {
                                            a: String(
                                                leaseProgress(leaseOf(s)!),
                                            ),
                                            b: String(
                                                formatDate(leaseOf(s)!.endDate),
                                            ),
                                        })
                                    }}
                                </p>
                            </template>
                        </div>
                        <p v-else class="text-[#737373]">
                            {{ $t('Vacant and ready to let.') }}
                        </p>
                        <div>
                            <p
                                class="mb-1 text-[11px] font-semibold tracking-wide text-[#737373] uppercase"
                            >
                                {{ $t('Recent invoices') }}
                            </p>
                            <p
                                v-if="!invoicesOf(s).length"
                                class="text-[#737373]"
                            >
                                {{ $t('No invoices yet.') }}
                            </p>
                            <div
                                v-for="i in invoicesOf(s)"
                                :key="i.id"
                                class="flex justify-between py-0.5"
                            >
                                <span class="tabular-nums"
                                    >{{ i.invoiceNumber }}
                                    <span class="text-[#737373]"
                                        >· {{ formatDate(i.dueDate) }}</span
                                    ></span
                                ><b class="tabular-nums">{{
                                    formatFCFA(i.amountDue)
                                }}</b>
                            </div>
                        </div>
                        <div class="flex gap-2 pt-1">
                            <button
                                class="m-ripple h-10 flex-1 rounded-xl bg-white text-[13.5px] font-semibold shadow-[0_0_0_1px_rgba(0,0,0,.1)]"
                                @click="push('MShopDetail', { id: s.id })"
                            >
                                {{ $t('Open details') }}
                            </button>
                            <button
                                v-if="s.status === 'available'"
                                class="m-ripple h-10 flex-1 rounded-xl bg-[#0071e3] text-[13.5px] font-semibold text-white"
                                @click="openSheet('RentSheet')"
                            >
                                {{ $t('Rent shop') }}
                            </button>
                        </div>
                    </div>
                </article>
            </div>

            <div
                v-else
                class="grid place-items-center gap-1 px-8 py-14 text-center"
            >
                <span
                    class="mb-2 grid size-12 place-items-center rounded-full bg-white shadow-[0_1px_2px_rgba(0,0,0,.06)]"
                    ><Search :size="22" class="text-[#737373]"
                /></span>
                <p class="text-[16px] font-bold">
                    {{ $t('No shops match your filters.') }}
                </p>
                <button
                    class="mt-1 text-[14px] font-semibold text-[#0071e3]"
                    @click="reset"
                >
                    {{ $t('Reset filters') }}
                </button>
            </div>

            <MPager
                v-if="total > PER"
                :page="page"
                :pages="pages"
                :from="from"
                :to="to"
                :total="total"
                @go="goTo"
            />
        </section>

        <template v-if="sel.on" #bottom>
            <MSelectBar :sel="sel" type="shop" :all-ids="rows.map((x) => x.id)" />
        </template>
        <template v-else-if="!isZoneManager" #bottom>
            <div class="pointer-events-none flex justify-end px-4 pb-4">
                <button
                    class="pointer-events-auto grid size-14 place-items-center rounded-full bg-[#0071e3] text-white shadow-[0_1px_3px_rgba(0,0,0,.3),0_4px_8px_3px_rgba(0,0,0,.15)] transition-colors active:bg-[#0062c4]"
                    :aria-label="$t('Add New Shop')"
                    @click="openSheet('AddShopSheet')"
                >
                    <Plus :size="26" :stroke-width="2.2" />
                </button>
            </div>
        </template>
    </MPage>
</template>
