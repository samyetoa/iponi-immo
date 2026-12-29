<script setup lang="ts">
import MSelectBar from '../MSelectBar.vue';
import MSelectToggle from '../MSelectToggle.vue';
import { useSelectMode } from '../useSelectMode';
import { Plus, Search, SlidersHorizontal, X } from '@lucide/vue';
import { computed, ref, toRef, watch } from 'vue';
import MAvatar from '../MAvatar.vue';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import { openSheet, push, vibrate } from '../nav';
import { tenantF } from '../tenantFilters';
import type { TenantTab } from '../tenantFilters';
import { COLORS } from '../ui';
import { formatDate } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

const { state } = useBoutikFlowStore();

const TABS: { k: TenantTab; l: string }[] = [
    { k: 'All', l: 'All' },
    { k: 'Arrears', l: 'In arrears' },
    { k: 'Settled', l: 'Settled' },
];
const tab = toRef(tenantF, 'tab');
const categoryF = toRef(tenantF, 'category');
const shopsF = toRef(tenantF, 'shops');
const q = ref('');
const PER = 8;
const page = ref(1);

// ── Per-tenant figures (same as desktop) ──
const figures = (id: string) => {
    const inv = state.invoices.filter((i) => i.tenantId === id);
    const billed = inv.reduce((a, i) => a + i.amountDue, 0);
    const paid = inv.reduce((a, i) => a + i.amountPaid, 0);
    return {
        billed,
        paid,
        balance: billed - paid,
        shops: state.shops.filter((s) => s.tenantId === id),
    };
};
const inTab = (id: string, t: TenantTab) =>
    t === 'All' ||
    (t === 'Arrears' ? figures(id).balance > 0 : figures(id).balance <= 0);
const tabCount = (t: TenantTab) =>
    state.tenants.filter((x) => inTab(x.id, t)).length;

const activeFilters = computed(
    () => [categoryF.value, shopsF.value].filter(Boolean).length,
);
const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return state.tenants
        .filter((t) => {
            const f = figures(t.id);
            return (
                inTab(t.id, tab.value) &&
                (!categoryF.value || t.category === categoryF.value) &&
                (!shopsF.value ||
                    (shopsF.value === 'with'
                        ? f.shops.length > 0
                        : f.shops.length === 0)) &&
                (!s ||
                    `${t.businessName} ${t.contactName} ${t.email} ${t.phone}`
                        .toLowerCase()
                        .includes(s))
            );
        })
        .sort((a, b) => a.businessName.localeCompare(b.businessName));
});
const total = computed(() => filtered.value.length);
const pages = computed(() => Math.max(1, Math.ceil(total.value / PER)));
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
const from = computed(() => (total.value ? (page.value - 1) * PER + 1 : 0));
const to = computed(() => Math.min(page.value * PER, total.value));
watch([tab, q, categoryF, shopsF], () => {
    page.value = 1;
});
watch(pages, (n) => {
    if (page.value > n) page.value = n;
});
const goTo = (n: number) => {
    page.value = Math.min(Math.max(1, n), pages.value);
    vibrate(4);
    document
        .querySelector<HTMLElement>('.m-app .m-scroll')
        ?.scrollTo({ top: 0, behavior: 'smooth' });
};
const reset = () => {
    q.value = categoryF.value = shopsF.value = '';
    tab.value = 'All';
};

const totalBalance = computed(() =>
    state.tenants.reduce((a, t) => a + Math.max(0, figures(t.id).balance), 0),
);

function openFilters() {
    (document.activeElement as HTMLElement | null)?.blur();
    openSheet('TenantFilterSheet');
}

// Administrators: "Select" mode to delete one or several rows.
const sel = useSelectMode();
</script>

<template>
    <MPage :title="$t('Tenants')">
        <template #trailing>
            <MSelectToggle :sel="sel" />
        </template>
        <!-- Search (filled) + filters -->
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
                    :placeholder="$t('Business, contact, phone, email…')"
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

        <!-- M3 primary tabs -->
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
                <span>{{ $t(':n tenants', { n: String(total) }) }}</span>
                <span
                    >{{ $t('Outstanding across tenants') }}
                    <b
                        class="font-semibold tabular-nums"
                        :class="
                            totalBalance > 0
                                ? 'text-[#ef4444]'
                                : 'text-[#65a30d]'
                        "
                        >{{ formatFCFA(totalBalance) }}</b
                    ></span
                >
            </div>

            <div v-if="rows.length" class="flex flex-col gap-2">
                <button
                    v-for="t in rows"
                    :class="sel.cls(t.id)"
                    @click.capture="sel.tap($event, t.id)"
                    :key="t.id"
                    class="m-ripple block w-full rounded-2xl bg-white px-3.5 py-3 text-left shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)] active:bg-black/[.03]"
                    @click="push('MTenantDetail', { id: t.id })"
                >
                    <span class="flex items-center gap-3">
                        <MAvatar
                            :initials="t.avatarInitials"
                            :color="t.accentColor"
                            :size="40"
                        />
                        <span class="min-w-0 flex-1">
                            <span
                                class="block truncate text-[15px] leading-5 font-bold"
                                >{{ t.businessName }}</span
                            >
                            <span
                                class="block truncate text-[12.5px] text-[#737373]"
                                >{{ t.contactName }} · {{ t.phone }}</span
                            >
                        </span>
                        <span class="flex shrink-0 flex-col items-end">
                            <b
                                class="text-[14.5px] leading-5 tabular-nums"
                                :style="{
                                    color:
                                        figures(t.id).balance > 0
                                            ? COLORS.red
                                            : COLORS.green,
                                }"
                                >{{
                                    figures(t.id).balance > 0
                                        ? formatFCFA(figures(t.id).balance)
                                        : $t('Settled')
                                }}</b
                            >
                            <span class="text-[11.5px] text-[#737373]">{{
                                figures(t.id).balance > 0
                                    ? $t('Balance')
                                    : $t(t.category)
                            }}</span>
                        </span>
                    </span>
                    <span
                        class="mt-2.5 flex items-center gap-1.5 border-t border-[#f0f0f2] pt-2 text-[12px] text-[#737373]"
                    >
                        <template v-if="figures(t.id).shops.length">
                            <b
                                v-for="s in figures(t.id).shops.slice(0, 4)"
                                :key="s.id"
                                class="rounded-md bg-[#f0f0f2] px-1.5 text-[11.5px] font-semibold text-[#171717] tabular-nums"
                                >{{ s.code }}</b
                            >
                            <span v-if="figures(t.id).shops.length > 4"
                                >+{{ figures(t.id).shops.length - 4 }}</span
                            >
                        </template>
                        <span v-else>{{ $t('No shop') }}</span>
                        <span class="ml-auto truncate tabular-nums"
                            >{{
                                figures(t.id).balance > 0
                                    ? `${$t(t.category)} · `
                                    : ''
                            }}{{ $t('Since') }}
                            {{ formatDate(t.joinedDate) }}</span
                        >
                    </span>
                </button>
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
                    {{ $t('No tenants match your filters.') }}
                </p>
                <button
                    class="mt-1 text-[14px] font-semibold text-[#0071e3]"
                    @click="reset"
                >
                    {{ $t('Reset filters') }}
                </button>
            </div>

            <!-- Pagination after 8 results -->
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

        <!-- FAB: Rent a shop (same action as the desktop header button) -->
        <template v-if="sel.on" #bottom>
            <MSelectBar :sel="sel" type="tenant" :all-ids="rows.map((x) => x.id)" />
        </template>
        <template v-else #bottom>
            <div class="pointer-events-none flex justify-end px-4 pb-4">
                <button
                    class="pointer-events-auto grid size-14 place-items-center rounded-full bg-[#0071e3] text-white shadow-[0_1px_3px_rgba(0,0,0,.3),0_4px_8px_3px_rgba(0,0,0,.15)] transition-colors active:bg-[#0062c4]"
                    :aria-label="$t('Rent a shop')"
                    @click="openSheet('RentSheet')"
                >
                    <Plus :size="26" :stroke-width="2.2" />
                </button>
            </div>
        </template>
    </MPage>
</template>
