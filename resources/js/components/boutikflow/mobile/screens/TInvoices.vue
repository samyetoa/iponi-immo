<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { ChevronDown, Search, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import { push, vibrate } from '../nav';
import { COLORS, compactFCFA } from '../ui';
import { daysBetween, formatDate, TODAY } from '../../shared';
import type { InvoiceStatus } from '../../types';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

const { tenantInvoices, tenantReceipts } = useBoutikFlowStore();
type Invoice = (typeof tenantInvoices.value)[number];

const TABS = [
    ['All', 'All'],
    ['Overdue', 'Overdue'],
    ['Partial', 'Partial'],
    ['Due Soon', 'Due soon'],
    ['Paid', 'Paid'],
] as const;
type Tab = (typeof TABS)[number][0];
const tab = ref<Tab>('All');
const q = ref('');
const open = ref<Set<string>>(new Set());
const toggle = (id: string) => {
    vibrate(4);
    const n = new Set(open.value);
    n.has(id) ? n.delete(id) : n.add(id);
    open.value = n;
};
const PER = 8;
const page = ref(1);

// Same status rules as the desktop tenant page.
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
const balance = (i: Invoice) => Math.max(0, i.amountDue - i.amountPaid);
const pct = (i: Invoice) =>
    i.amountDue
        ? Math.min(100, Math.round((i.amountPaid / i.amountDue) * 100))
        : 0;
const fill = (i: Invoice) => (i.amountPaid > 0 ? Math.max(4, pct(i)) : 0);
const dueText = (i: Invoice) => {
    if (balance(i) <= 0) return 'Settled';
    const d = daysBetween(TODAY, i.dueDate);
    return d < 0 ? trans(':ad late', { a: String(-d) }) : d === 0 ? 'Due today' : trans('due in :ad', { a: String(d) });
};
const receiptsOf = (i: Invoice) =>
    tenantReceipts.value
        .filter((r) => r.invoiceId === i.id)
        .sort((a, b) => a.paidAt.localeCompare(b.paidAt));

const inTab = (i: Invoice, t: Tab) =>
    t === 'All' ||
    (t === 'Partial'
        ? shown(i) === 'Partial'
        : t === 'Paid'
          ? shown(i) === 'Paid'
          : i.status === (t as InvoiceStatus) && shown(i) !== 'Paid');
const tabCount = (t: Tab) =>
    tenantInvoices.value.filter((i) => inTab(i, t)).length;
const list = computed(() => {
    const s = q.value.trim().toLowerCase();
    return tenantInvoices.value
        .filter(
            (i) =>
                inTab(i, tab.value) &&
                (!s ||
                    `${i.invoiceNumber} ${i.shopCode} ${i.periodLabel}`
                        .toLowerCase()
                        .includes(s)),
        )
        .sort((a, b) => b.dueDate.localeCompare(a.dueDate));
});
const total = computed(() => list.value.length);
const pages = computed(() => Math.max(1, Math.ceil(total.value / PER)));
const rows = computed(() =>
    list.value.slice((page.value - 1) * PER, page.value * PER),
);
const from = computed(() => (total.value ? (page.value - 1) * PER + 1 : 0));
const to = computed(() => Math.min(page.value * PER, total.value));
watch([tab, q], () => {
    page.value = 1;
    open.value = new Set();
});
const goTo = (n: number) => {
    page.value = Math.min(Math.max(1, n), pages.value);
    open.value = new Set();
    vibrate(4);
    document
        .querySelector<HTMLElement>('.m-app .m-scroll')
        ?.scrollTo({ top: 0, behavior: 'smooth' });
};

// Same figures as the desktop strip.
const billed = computed(() =>
    tenantInvoices.value.reduce((a, i) => a + i.amountDue, 0),
);
const collected = computed(() =>
    tenantInvoices.value.reduce((a, i) => a + i.amountPaid, 0),
);
const outstanding = computed(() =>
    tenantInvoices.value.reduce((a, i) => a + balance(i), 0),
);
const overdueTotal = computed(() =>
    tenantInvoices.value
        .filter((i) => i.status === 'Overdue')
        .reduce((a, i) => a + balance(i), 0),
);
const rate = computed(() =>
    billed.value ? Math.round((collected.value / billed.value) * 100) : 0,
);
</script>

<template>
    <MPage :title="$t('Invoices')">
        <div class="space-y-3 px-4">
            <div
                class="flex h-12 items-center gap-3 rounded-xl bg-[#e9eaee] pr-3 pl-4 transition-colors focus-within:bg-[#e1e3e8]"
            >
                <Search
                    :size="18"
                    :stroke-width="2.2"
                    class="shrink-0 text-[#44474e]"
                />
                <input
                    v-model="q"
                    :placeholder="$t('Invoice, shop, period…')"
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
            </div>
        </div>

        <div
            role="tablist"
            class="no-scrollbar mt-3 flex overflow-x-auto border-b border-[#e5e5e5]"
        >
            <button
                v-for="t in TABS"
                :key="t[0]"
                role="tab"
                :aria-selected="tab === t[0]"
                class="m-ripple relative h-12 shrink-0 px-4 text-[14px] font-medium whitespace-nowrap transition-colors"
                :class="tab === t[0] ? 'text-[#0071e3]' : 'text-[#737373]'"
                @click="tab = t[0]"
            >
                {{ $t(t[1])
                }}<span
                    class="ml-1.5 text-[12px] tabular-nums"
                    :class="tab === t[0] ? 'text-[#0071e3]' : 'text-[#a3a3a3]'"
                    >{{ tabCount(t[0]) }}</span
                >
                <i
                    v-if="tab === t[0]"
                    class="absolute inset-x-3 bottom-0 h-[3px] rounded-t-full bg-[#0071e3]"
                />
            </button>
        </div>

        <section class="px-4 pt-3">
            <div v-if="rows.length" class="flex flex-col gap-2">
                <article
                    v-for="i in rows"
                    :key="i.id"
                    class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                >
                    <button
                        class="m-ripple block w-full px-4 py-3.5 text-left active:bg-black/[.03]"
                        :aria-expanded="open.has(i.id)"
                        @click="toggle(i.id)"
                    >
                        <span class="flex items-center gap-3">
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-[15.5px] leading-5 font-bold tabular-nums"
                                    >{{ i.invoiceNumber }}</span
                                >
                                <span
                                    class="mt-0.5 block truncate text-[12.5px] text-[#737373]"
                                    ><b
                                        class="rounded bg-[#f0f0f2] px-1.5 font-semibold text-[#525252]"
                                        >{{ i.shopCode }}</b
                                    >
                                    {{ $tr(i.periodLabel) }}</span
                                >
                            </span>
                            <span class="flex shrink-0 flex-col items-end">
                                <b
                                    class="text-[15px] leading-5 font-bold tabular-nums"
                                    >{{
                                        formatFCFA(
                                            balance(i) > 0
                                                ? balance(i)
                                                : i.amountDue,
                                        )
                                    }}</b
                                >
                                <span
                                    class="text-[11.5px] text-[#737373] tabular-nums"
                                    >{{
                                        $t('of :a', {
                                            a: String(formatFCFA(i.amountDue)),
                                        })
                                    }}</span
                                >
                            </span>
                        </span>
                        <span
                            class="mt-2.5 block h-1 overflow-hidden rounded-full bg-[#f0f0f2]"
                            ><i
                                class="block h-full rounded-full"
                                :style="{
                                    width: fill(i) + '%',
                                    background:
                                        balance(i) <= 0
                                            ? COLORS.green
                                            : i.status === 'Overdue'
                                              ? COLORS.red
                                              : COLORS.orange,
                                }"
                        /></span>
                        <span
                            class="mt-1.5 flex items-center justify-between text-[11.5px] text-[#737373] tabular-nums"
                        >
                            <span
                                class="font-semibold"
                                :style="{ color: statusColor(i) }"
                                >{{ $t(statusLabel(i)) }} · {{ pct(i) }}%</span
                            >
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

                    <div
                        v-if="open.has(i.id)"
                        class="space-y-3.5 border-t border-[#f0f0f2] bg-[#fafafb] px-3.5 py-3.5"
                    >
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
                                    {{ $t('Paid') }} · {{ pct(i) }}%
                                </p>
                                <p
                                    class="text-[13px] font-bold text-[#65a30d] tabular-nums"
                                >
                                    {{ compactFCFA(i.amountPaid) }}
                                </p>
                            </div>
                            <div>
                                <p class="text-[11px] text-[#737373]">
                                    {{ $t('Balance') }}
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
                                {{ $t('Invoice') }}
                            </p>
                            <dl class="space-y-1.5 text-[13px]">
                                <div class="flex justify-between">
                                    <dt class="text-[#737373]">
                                        {{ $t('Complex') }}
                                    </dt>
                                    <dd class="font-medium">
                                        {{ i.complexName }}
                                    </dd>
                                </div>
                                <div class="flex justify-between">
                                    <dt class="text-[#737373]">
                                        {{ $t('Created by') }}
                                    </dt>
                                    <dd class="font-medium">
                                        {{ i.createdBy ?? '—' }}
                                    </dd>
                                </div>
                                <div class="flex justify-between">
                                    <dt class="text-[#737373]">
                                        {{ $t('Days late') }}
                                    </dt>
                                    <dd
                                        class="font-medium tabular-nums"
                                        :class="
                                            i.daysLate ? 'text-[#e11d48]' : ''
                                        "
                                    >
                                        {{ i.daysLate || '—' }}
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
                                {{ $t('Receipts') }}
                            </p>
                            <ul
                                v-if="receiptsOf(i).length"
                                class="divide-y divide-[#f0f0f2]"
                            >
                                <li v-for="r in receiptsOf(i)" :key="r.id">
                                    <button
                                        class="flex min-h-10 w-full items-center justify-between gap-3 text-left text-[13px]"
                                        @click="
                                            push('MReceiptDetail', { id: r.id })
                                        "
                                    >
                                        <span
                                            ><span
                                                class="block font-medium text-[#0071e3] tabular-nums"
                                                >{{ r.receiptNumber }}</span
                                            ><span
                                                class="text-[11.5px] text-[#737373]"
                                                >{{ formatDate(r.paidAt) }} ·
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
                                {{ $t('No payments yet.') }}
                            </p>
                        </div>

                        <button
                            class="m-ripple h-11 w-full rounded-xl bg-white text-[14px] font-semibold text-[#0071e3] shadow-[0_0_0_1px_rgba(0,0,0,.1)]"
                            @click="
                                push('MInvoiceDetail', {
                                    id: i.id,
                                    tenantView: true,
                                })
                            "
                        >
                            {{ $t('Open invoice') }}
                        </button>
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
                    {{ $t('No invoices match your filters.') }}
                </p>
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
    </MPage>
</template>
