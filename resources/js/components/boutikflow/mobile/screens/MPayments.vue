<script setup lang="ts">
import {
    Banknote,
    ChevronDown,
    FileText,
    Search,
    SlidersHorizontal,
    X,
} from '@lucide/vue';
import { computed, ref, toRef, watch } from 'vue';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import ReceiptDetails from '../ReceiptDetails.vue';
import { openSheet, push, vibrate } from '../nav';
import { recF } from '../paymentFilters';
import type { RecTab } from '../paymentFilters';
import { formatDate } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

// Payments = the desktop "Payments" page: every receipt issued, with its settlement details.
const { state, getTenantById } = useBoutikFlowStore();
type Receipt = (typeof state.receipts)[number];

const METHODS = ['Cash', 'Mobile Money', 'Bank Transfer'] as const;
const METHOD_COLOR: Record<string, string> = {
    Cash: '#34C759',
    'Mobile Money': '#FF9500',
    'Bank Transfer': '#0071E3',
};
const TABS: RecTab[] = ['All', ...METHODS];
const tab = toRef(recF, 'tab');
const tenantF = toRef(recF, 'tenant');
const shopF = toRef(recF, 'shop');
const fromF = toRef(recF, 'from');
const toF = toRef(recF, 'to');
const q = ref('');
const PER = 8;
const page = ref(1);
const open = ref<Set<string>>(new Set());

const inTab = (r: Receipt, t: RecTab) => t === 'All' || r.paymentMethod === t;
const tabCount = (t: RecTab) =>
    state.receipts.filter((r) => inTab(r, t)).length;
const activeFilters = computed(
    () =>
        [tenantF.value, shopF.value, fromF.value, toF.value].filter(Boolean)
            .length,
);

const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return [...state.receipts]
        .sort((a, b) => (a.paidAt < b.paidAt ? 1 : -1))
        .filter(
            (r) =>
                inTab(r, tab.value) &&
                (!tenantF.value || r.tenantContactName === tenantF.value) &&
                (!shopF.value || r.shopCode === shopF.value) &&
                (!fromF.value || r.paidAt.slice(0, 10) >= fromF.value) &&
                (!toF.value || r.paidAt.slice(0, 10) <= toF.value) &&
                (!s ||
                    `${r.receiptNumber} ${r.tenantContactName} ${r.shopCode} ${r.invoiceNumber} ${r.referenceId}`
                        .toLowerCase()
                        .includes(s)),
        );
});
const total = computed(() => filtered.value.length);
const pages = computed(() => Math.max(1, Math.ceil(total.value / PER)));
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
const from = computed(() => (total.value ? (page.value - 1) * PER + 1 : 0));
const to = computed(() => Math.min(page.value * PER, total.value));
watch([tab, q, tenantF, shopF, fromF, toF], () => {
    page.value = 1;
    open.value = new Set();
});
watch(pages, (n) => {
    if (page.value > n) page.value = n;
});
const goTo = (n: number) => {
    page.value = Math.min(Math.max(1, n), pages.value);
    open.value = new Set();
    vibrate(4);
    document
        .querySelector<HTMLElement>('.m-app .m-scroll')
        ?.scrollTo({ top: 0, behavior: 'smooth' });
};
// Long press on a payment → all the expanded row data in a bottom sheet (a short tap still expands the row).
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
        openSheet('PaymentSheet', { receiptId: id });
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
const reset = () => {
    q.value = tenantF.value = shopF.value = fromF.value = toF.value = '';
    tab.value = 'All';
};

function openFilters() {
    (document.activeElement as HTMLElement | null)?.blur();
    openSheet('PaymentFilterSheet', { kind: 'receipts' });
}
</script>

<template>
    <MPage :title="$t('Payments')">
        <template #trailing>
            <button :aria-label="$t('Invoices')" @click="push('MInvoices')">
                <FileText :size="22" :stroke-width="2" />
            </button>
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
                    :placeholder="$t('Receipt, tenant, shop, reference…')"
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

        <!-- M3 scrollable primary tabs: payment method -->
        <div
            role="tablist"
            class="no-scrollbar mt-3 flex overflow-x-auto border-b border-[#e5e5e5]"
        >
            <button
                v-for="t in TABS"
                :key="t"
                role="tab"
                :aria-selected="tab === t"
                class="m-ripple relative flex h-12 shrink-0 items-center px-4 text-[14px] font-medium whitespace-nowrap transition-colors"
                :class="tab === t ? 'text-[#0071e3]' : 'text-[#737373]'"
                @click="tab = t"
            >
                <i
                    v-if="t !== 'All'"
                    class="mr-1.5 size-2 rounded-full"
                    :style="{ background: METHOD_COLOR[t] }"
                />{{ $t(t)
                }}<span
                    class="ml-1.5 text-[12px] tabular-nums"
                    :class="tab === t ? 'text-[#0071e3]' : 'text-[#a3a3a3]'"
                    >{{ tabCount(t) }}</span
                >
                <i
                    v-if="tab === t"
                    class="absolute inset-x-3 bottom-0 h-[3px] rounded-t-full bg-[#0071e3]"
                />
            </button>
        </div>

        <section class="px-4 pt-3">
            <div v-if="rows.length" class="flex flex-col gap-2.5">
                <div
                    v-for="r in rows"
                    :key="r.id"
                    class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                >
                    <button
                        class="m-ripple block w-full px-4 py-3.5 text-left active:bg-black/[.03]"
                        :aria-expanded="open.has(r.id)"
                        @click="tap(r.id)"
                        @pointerdown="pressStart($event, r.id)"
                        @pointermove="pressMove"
                        @pointerup="pressEnd"
                        @pointercancel="pressEnd"
                        @pointerleave="pressEnd"
                        @contextmenu.prevent
                    >
                        <span class="flex items-center gap-3">
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-[15.5px] leading-5 font-bold"
                                    >{{ r.tenantContactName }}</span
                                >
                                <span
                                    class="mt-0.5 flex items-center gap-1.5 truncate text-[12.5px] text-[#737373]"
                                >
                                    <b
                                        class="rounded-md bg-[#f0f0f2] px-1.5 text-[11.5px] font-semibold text-[#171717] tabular-nums"
                                        >{{ r.shopCode }}</b
                                    >
                                    <span class="truncate tabular-nums"
                                        >{{ r.receiptNumber }} ·
                                        {{ r.invoiceNumber }}</span
                                    >
                                </span>
                            </span>
                            <span class="flex shrink-0 flex-col items-end">
                                <b
                                    class="text-[16px] leading-5 text-[#65a30d] tabular-nums"
                                    >+ {{ formatFCFA(r.amountPaid) }}</b
                                >
                                <span
                                    class="mt-0.5 flex items-center gap-1 text-[12px] text-[#737373]"
                                    ><i
                                        class="size-2 rounded-full"
                                        :style="{
                                            background:
                                                METHOD_COLOR[r.paymentMethod],
                                        }"
                                    />{{ $t(r.paymentMethod) }}</span
                                >
                            </span>
                        </span>
                        <span
                            class="mt-3 flex items-center justify-between gap-2 border-t border-[#f0f0f2] pt-2.5 text-[12px] text-[#737373] tabular-nums"
                        >
                            <span class="min-w-0 truncate"
                                >{{ $tr(r.periodLabel) }} ·
                                {{ formatDate(r.paidAt) }}</span
                            >
                            <span class="flex shrink-0 items-center gap-1.5">
                                <span
                                    class="rounded-full px-2 py-px text-[11px] font-bold"
                                    :class="
                                        r.remainingBalance > 0
                                            ? 'm-tag-warn'
                                            : 'm-tag-ok'
                                    "
                                    >{{
                                        r.remainingBalance > 0
                                            ? $t('Part-paid')
                                            : $t('Settled')
                                    }}</span
                                >
                                <ChevronDown
                                    :size="16"
                                    class="text-[#a3a3a3] transition-transform duration-200"
                                    :class="open.has(r.id) ? 'rotate-180' : ''"
                                />
                            </span>
                        </span>
                        <span
                            class="mt-1.5 block truncate text-[11.5px] text-[#a3a3a3]"
                            >{{ $t('Ref') }} {{ r.referenceId }} ·
                            {{ $t('Received by') }} {{ $tr(r.issuedBy) }}</span
                        >
                    </button>

                    <!-- Receipt details (payer · transaction · settlement · invoice) -->
                    <div
                        v-if="open.has(r.id)"
                        class="space-y-3.5 border-t border-[#f0f0f2] bg-[#fafafb] px-3.5 py-3.5"
                    >
                        <ReceiptDetails :r="r" />
                        <button
                            class="m-ripple flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#0071e3] text-[14px] font-semibold text-white"
                            @click="push('MReceiptDetail', { id: r.id })"
                        >
                            <Banknote :size="17" />{{
                                $t('View & print receipt')
                            }}
                        </button>
                    </div>
                </div>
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
                    {{ $t('No receipts match your filters.') }}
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

        <!-- FAB: Record payment -->
        <template #bottom>
            <div class="pointer-events-none flex justify-end px-4 pb-4">
                <button
                    class="pointer-events-auto grid size-14 place-items-center rounded-full bg-[#0071e3] text-white shadow-[0_1px_3px_rgba(0,0,0,.3),0_4px_8px_3px_rgba(0,0,0,.15)] transition-colors active:bg-[#0062c4]"
                    :aria-label="$t('Record payment')"
                    @click="openSheet('RecordPaymentSheet')"
                >
                    <Banknote :size="24" :stroke-width="2" />
                </button>
            </div>
        </template>
    </MPage>
</template>
