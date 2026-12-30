<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import MSelectBar from '../MSelectBar.vue';
import MSelectToggle from '../MSelectToggle.vue';
import { useSelectMode } from '../useSelectMode';
import {
    Banknote,
    ChevronDown,
    Search,
    SlidersHorizontal,
    X,
} from '@lucide/vue';
import { computed, ref, toRef, watch } from 'vue';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import { openSheet, push, vibrate } from '../nav';
import { invF } from '../paymentFilters';
import type { InvTab as PayTab } from '../paymentFilters';
import { COLORS, compactFCFA } from '../ui';
import { daysBetween, formatDate, TODAY } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';
import type { InvoiceStatus } from '../../types';

const { filteredInvoices, getTenantById, state } = useBoutikFlowStore();
type Invoice = (typeof filteredInvoices.value)[number];
const tab = toRef(invF, 'tab');
const tenantF = toRef(invF, 'tenant');
const shopF = toRef(invF, 'shop');
const fromF = toRef(invF, 'from');
const toF = toRef(invF, 'to');

const TABS: { k: PayTab; l: string }[] = [
    { k: 'All', l: 'All' },
    { k: 'Overdue', l: 'Overdue' },
    { k: 'Partial', l: 'Partial' },
    { k: 'Due Soon', l: 'Due soon' },
    { k: 'Paid', l: 'Paid' },
];
const q = ref('');
const open = ref<Set<string>>(new Set());
const toggle = (id: string) => {
    const n = new Set(open.value);
    n.has(id) ? n.delete(id) : n.add(id);
    open.value = n;
};
const paymentsOf = (i: Invoice) =>
    state.receipts
        .filter((r) => r.invoiceId === i.id)
        .sort((a, b) => a.paidAt.localeCompare(b.paidAt));
const paidPct = (i: Invoice) =>
    i.amountDue
        ? Math.min(100, Math.round((i.amountPaid / i.amountDue) * 100))
        : 0;
const PER = 8;
const page = ref(1);

// What the status shows: fully paid, partly paid (even if late), overdue or not yet due (same rules as desktop)
const shown = (i: Invoice): InvoiceStatus =>
    i.amountPaid >= i.amountDue
        ? 'Paid'
        : i.amountPaid > 0
          ? 'Partial'
          : i.status === 'Overdue'
            ? 'Overdue'
            : 'Due Soon';
const statusLabel = (i: Invoice) => {
    const st = shown(i);
    if (st === 'Paid') return 'Fully paid';
    if (st === 'Partial')
        return i.status === 'Overdue'
            ? trans('Partly paid · overdue :ad', { a: String(i.daysLate) })
            : 'Partly paid';
    if (st === 'Overdue') return trans('Overdue :ad', { a: String(i.daysLate) });
    return 'Not yet due';
};
const statusColor = (i: Invoice) => {
    const st = shown(i);
    if (st === 'Paid') return COLORS.green;
    if (st === 'Overdue' || (st === 'Partial' && i.status === 'Overdue'))
        return COLORS.red;
    return st === 'Partial' ? COLORS.orange : '#0ea5e9';
};
const tenantName = (i: Invoice) =>
    getTenantById(i.tenantId)?.contactName ?? '—';
const balance = (i: Invoice) => Math.max(0, i.amountDue - i.amountPaid);
const pct = (i: Invoice) =>
    i.amountPaid > 0
        ? Math.max(
              4,
              Math.min(100, Math.round((i.amountPaid / i.amountDue) * 100)),
          )
        : 0;
const dueText = (i: Invoice) => {
    if (balance(i) <= 0) return 'Settled';
    const d = daysBetween(TODAY, i.dueDate);
    return d < 0 ? trans(':ad late', { a: String(-d) }) : d === 0 ? 'Due today' : trans('due in :ad', { a: String(d) });
};

const inTab = (i: Invoice, t: PayTab) =>
    t === 'All' ||
    (t === 'Partial'
        ? shown(i) === 'Partial'
        : t === 'Paid'
          ? shown(i) === 'Paid'
          : i.status === (t as InvoiceStatus) && shown(i) !== 'Paid');
const tabCount = (t: PayTab) =>
    filteredInvoices.value.filter((i) => inTab(i, t)).length;

const activeFilters = computed(
    () =>
        [tenantF.value, shopF.value, fromF.value, toF.value].filter(Boolean)
            .length,
);
const needle = computed(() => q.value.trim().toLowerCase());

const invoices = computed(() =>
    filteredInvoices.value
        .filter(
            (i) =>
                inTab(i, tab.value) &&
                (!tenantF.value || tenantName(i) === tenantF.value) &&
                (!shopF.value || i.shopCode === shopF.value) &&
                (!fromF.value || i.dueDate.slice(0, 10) >= fromF.value) &&
                (!toF.value || i.dueDate.slice(0, 10) <= toF.value) &&
                (!needle.value ||
                    `${i.invoiceNumber} ${tenantName(i)} ${i.shopCode} ${i.periodLabel}`
                        .toLowerCase()
                        .includes(needle.value)),
        )
        .sort((a, b) => b.dueDate.localeCompare(a.dueDate)),
);
const total = computed(() => invoices.value.length);
const pages = computed(() => Math.max(1, Math.ceil(total.value / PER)));
const slice = <T>(a: T[]) => a.slice((page.value - 1) * PER, page.value * PER);
const invRows = computed(() => slice(invoices.value));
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
const reset = () => {
    q.value = tenantF.value = shopF.value = fromF.value = toF.value = '';
    tab.value = 'All';
};

function openFilters() {
    (document.activeElement as HTMLElement | null)?.blur();
    openSheet('PaymentFilterSheet', { kind: 'invoices' });
}

// Administrators: "Select" mode to delete one or several rows.
const sel = useSelectMode();
</script>

<template>
    <MPage :title="$t('Invoices')">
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
                    :placeholder="$t('Invoice, tenant, shop…')"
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

        <!-- M3 scrollable primary tabs -->
        <div
            role="tablist"
            class="no-scrollbar mt-3 flex overflow-x-auto border-b border-[#e5e5e5]"
        >
            <button
                v-for="t in TABS"
                :key="t.k"
                role="tab"
                :aria-selected="tab === t.k"
                class="m-ripple relative h-12 shrink-0 px-4 text-[14px] font-medium whitespace-nowrap transition-colors"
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
            <!-- Invoices -->
            <div v-if="invRows.length" class="flex flex-col gap-2">
                <article
                    v-for="i in invRows"
                    :class="sel.cls(i.id)"
                    @click.capture="sel.tap($event, i.id)"
                    :key="i.id"
                    class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                >
                    <button
                        class="m-ripple block w-full px-3.5 py-3 text-left active:bg-black/[.03]"
                        :aria-expanded="open.has(i.id)"
                        @click="toggle(i.id)"
                    >
                        <span class="flex items-center gap-3">
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-[15px] leading-5 font-bold"
                                    >{{ tenantName(i) }}</span
                                >
                                <span
                                    class="block truncate text-[12.5px] text-[#737373]"
                                    >{{ i.shopCode }} · {{ i.invoiceNumber }} ·
                                    {{ $tr(i.periodLabel) }}</span
                                >
                            </span>
                            <span class="flex shrink-0 flex-col items-end">
                                <b
                                    class="text-[14.5px] leading-5 tabular-nums"
                                    >{{
                                        formatFCFA(
                                            balance(i) > 0
                                                ? balance(i)
                                                : i.amountDue,
                                        )
                                    }}</b
                                >
                                <span
                                    class="text-[11.5px] font-semibold"
                                    :style="{ color: statusColor(i) }"
                                    >{{
                                        $t(
                                            shown(i) === 'Partial'
                                                ? 'Partly paid'
                                                : shown(i) === 'Paid'
                                                  ? 'Fully paid'
                                                  : shown(i) === 'Overdue'
                                                    ? 'Overdue'
                                                    : 'Not yet due',
                                        )
                                    }}</span
                                >
                            </span>
                        </span>
                        <span
                            class="mt-2.5 block h-1 overflow-hidden rounded-full bg-[#f0f0f2]"
                            ><i
                                class="block h-full rounded-full"
                                :style="{
                                    width: pct(i) + '%',
                                    background:
                                        balance(i) <= 0
                                            ? COLORS.green
                                            : i.status === 'Overdue'
                                              ? COLORS.red
                                              : COLORS.orange,
                                }"
                        /></span>
                        <span
                            class="mt-1 flex items-center justify-between text-[11px] text-[#737373] tabular-nums"
                        >
                            <span>{{ $t(statusLabel(i)) }}</span>
                            <span
                                class="flex items-center gap-1 font-medium"
                                :style="{
                                    color:
                                        balance(i) <= 0
                                            ? COLORS.green
                                            : daysBetween(TODAY, i.dueDate) < 0
                                              ? COLORS.red
                                              : '#737373',
                                }"
                                >{{ formatDate(i.dueDate) }} ·
                                {{ $t(dueText(i))
                                }}<ChevronDown
                                    :size="15"
                                    class="text-[#a3a3a3] transition-transform duration-200"
                                    :class="open.has(i.id) ? 'rotate-180' : ''"
                            /></span>
                        </span>
                    </button>

                    <!-- Invoice detail (same as the desktop expanded row: line items · payment dates) -->
                    <div
                        v-if="open.has(i.id)"
                        class="space-y-3.5 border-t border-[#f0f0f2] bg-[#fafafb] px-3.5 py-3.5"
                    >
                        <p class="text-[12.5px] text-[#737373]">
                            <span class="font-semibold text-[#171717]">{{
                                i.invoiceNumber
                            }}</span>
                            · {{ i.shopCode }} · {{ $t(statusLabel(i))
                            }}<template v-if="i.createdBy">
                                ·
                                {{
                                    $t('Created by :a', { a: i.createdBy })
                                }}</template
                            >
                        </p>

                        <div
                            class="grid grid-cols-3 divide-x divide-[#e5e5e5] rounded-xl bg-white py-2.5 text-center ring-1 ring-black/5"
                        >
                            <div>
                                <p class="text-[11px] text-[#737373]">
                                    {{ $t('Amount') }}
                                </p>
                                <p class="text-[13px] font-bold tabular-nums">
                                    {{ compactFCFA(i.amountDue) }}
                                </p>
                            </div>
                            <div>
                                <p class="text-[11px] text-[#737373]">
                                    {{ $t('Paid') }} · {{ paidPct(i) }}%
                                </p>
                                <p
                                    class="text-[13px] font-bold text-[#65a30d] tabular-nums"
                                >
                                    {{ compactFCFA(i.amountPaid) }}
                                </p>
                            </div>
                            <div>
                                <p class="text-[11px] text-[#737373]">
                                    {{ $t('Owed') }}
                                </p>
                                <p
                                    class="text-[13px] font-bold tabular-nums"
                                    :class="
                                        balance(i)
                                            ? 'text-[#ef4444]'
                                            : 'text-[#a3a3a3]'
                                    "
                                >
                                    {{
                                        balance(i)
                                            ? compactFCFA(balance(i))
                                            : '—'
                                    }}
                                </p>
                            </div>
                        </div>

                        <div
                            class="rounded-xl bg-white p-3 ring-1 ring-black/5"
                        >
                            <p
                                class="mb-2 text-[11px] font-semibold tracking-wide text-[#737373] uppercase"
                            >
                                {{ $t('Line items') }}
                            </p>
                            <dl class="space-y-1.5 text-[13px]">
                                <div
                                    v-for="(it, n) in i.items"
                                    :key="n"
                                    class="flex justify-between gap-3"
                                >
                                    <dt class="text-[#737373]">
                                        {{ $tr(it.description) }}
                                    </dt>
                                    <dd
                                        class="shrink-0 font-medium tabular-nums"
                                    >
                                        {{ formatFCFA(it.amount) }}
                                    </dd>
                                </div>
                                <div
                                    class="flex justify-between gap-3 border-t border-[#f0f0f2] pt-2"
                                >
                                    <dt>{{ $t('Total') }}</dt>
                                    <dd class="font-bold tabular-nums">
                                        {{ formatFCFA(i.amountDue) }}
                                    </dd>
                                </div>
                            </dl>
                        </div>

                        <div
                            class="rounded-xl bg-white p-3 ring-1 ring-black/5"
                        >
                            <p
                                class="mb-2 text-[11px] font-semibold tracking-wide text-[#737373] uppercase"
                            >
                                {{ $t('Payment dates') }}
                            </p>
                            <ul
                                v-if="paymentsOf(i).length"
                                class="divide-y divide-[#f0f0f2]"
                            >
                                <li v-for="r in paymentsOf(i)" :key="r.id">
                                    <button
                                        class="flex min-h-10 w-full items-center justify-between gap-3 text-left text-[13px]"
                                        @click="
                                            push('MReceiptDetail', { id: r.id })
                                        "
                                    >
                                        <span class="tabular-nums"
                                            >{{ formatDate(r.paidAt) }}
                                            <span class="text-[#a3a3a3]"
                                                >·
                                                {{ $t(r.paymentMethod) }}</span
                                            ></span
                                        >
                                        <span
                                            class="font-medium text-[#65a30d] tabular-nums"
                                            >+
                                            {{ formatFCFA(r.amountPaid) }}</span
                                        >
                                    </button>
                                </li>
                            </ul>
                            <p v-else class="text-[13px] text-[#a3a3a3]">
                                {{ $t('No payment yet.') }}
                            </p>
                        </div>

                        <div class="flex gap-2">
                            <button
                                class="m-ripple h-11 flex-1 rounded-xl bg-white text-[14px] font-semibold text-[#0071e3] shadow-[0_0_0_1px_rgba(0,0,0,.1)]"
                                @click="push('MInvoiceDetail', { id: i.id })"
                            >
                                {{ $t('Open invoice') }}
                            </button>
                            <button
                                v-if="balance(i) > 0"
                                class="m-ripple flex h-11 flex-1 items-center justify-center gap-1.5 rounded-xl bg-[#0071e3] text-[14px] font-semibold text-white"
                                @click="
                                    openSheet('PaySheet', { invoiceId: i.id })
                                "
                            >
                                <Banknote :size="17" />{{
                                    $t('Record payment')
                                }}
                            </button>
                        </div>
                    </div>
                </article>
            </div>

            <!-- Empty -->
            <div
                v-else
                class="grid place-items-center gap-1 px-8 py-14 text-center"
            >
                <span
                    class="mb-2 grid size-12 place-items-center rounded-full bg-white shadow-[0_1px_2px_rgba(0,0,0,.06)]"
                    ><Search :size="22" class="text-[#737373]"
                /></span>
                <p class="text-[16px] font-bold">
                    {{ $t('No invoices match your filters.') }}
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
        <template v-if="sel.on" #bottom>
            <MSelectBar :sel="sel" type="invoice" :all-ids="invRows.map((x) => x.id)" />
        </template>
    </MPage>
</template>
