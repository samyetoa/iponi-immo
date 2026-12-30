<script setup lang="ts">
import { tr } from '@/lib/locale';
import { trans } from 'laravel-vue-i18n';
import { isAdmin } from './access';
import BulkDeleteButton from './BulkDeleteButton.vue';
import RowDeleteButton from './RowDeleteButton.vue';
import {
    CalendarDays,
    Layers,
    X,
    ChevronDown,
    CircleCheck,
    CircleDashed,
    Clock,
    TriangleAlert,
    Download,
    Search,
    Store,
    User,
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
    labelCls,
} from './shared';
import StatStrip from './StatStrip.vue';
import { saveBillingSettings } from './automation';
import type { InvoiceStatus } from './types';
import {
    billingSettings,
    formatFCFA,
    useBoutikFlowStore,
} from './useBoutikFlowStore';

const {
    navFilter,
    state,
    getTenantById,
    openPaymentDrawer,
    openReceiptModal,
    pushToast,
    generateInvoices,
    leasesToBill,
    currentPeriodLabel,
    cycleAmount,
    defaultDueDate,
} = useBoutikFlowStore();

type Invoice = (typeof state.invoices)[number];

const statusTone: Record<InvoiceStatus, string> = {
    Paid: 'text-emerald-600',
    Partial: 'text-amber-500',
    'Due Soon': 'text-sky-600',
    Overdue: 'text-rose-600',
};
/** What the status column shows: fully paid, partly paid (even if late) or overdue. */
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
const tone = (i: Invoice) =>
    shown(i) === 'Partial' && i.status === 'Overdue'
        ? 'text-rose-600'
        : statusTone[shown(i)];
const statusIcon: Record<InvoiceStatus, unknown> = {
    Paid: CircleCheck,
    Partial: CircleDashed,
    'Due Soon': Clock,
    Overdue: TriangleAlert,
};

const TABS = [
    ['All', 'All'],
    ['Overdue', 'Overdue'],
    ['Partial', 'Partial'],
    ['Due Soon', 'Due soon'],
    ['Paid', 'Paid'],
] as const;
type Tab = (typeof TABS)[number][0];
const tab = ref<Tab>('All');
watch(
    navFilter,
    (n) => {
        if (n?.tab === 'billing') tab.value = n.value as Tab;
    },
    { immediate: true },
);

const q = ref('');
const page = ref(1);
const PER = 8;

const showFilters = ref(false);
const tenantF = ref('');
const shopF = ref('');
const fromF = ref('');
const toF = ref('');
const activeFilterCount = computed(
    () =>
        [tenantF.value, shopF.value, fromF.value, toF.value].filter(Boolean)
            .length,
);

const tenantName = (i: Invoice) =>
    getTenantById(i.tenantId)?.contactName ?? '—';
const balance = (i: Invoice) => Math.max(0, i.amountDue - i.amountPaid);
const tenantOpts = computed(() =>
    [...new Set(state.invoices.map(tenantName))].sort(),
);
const shopOpts = computed(() =>
    [...new Set(state.invoices.map((i) => i.shopCode))].sort(),
);

const inTab = (i: Invoice, t: Tab) =>
    t === 'All' ||
    (t === 'Partial'
        ? shown(i) === 'Partial'
        : t === 'Paid'
          ? shown(i) === 'Paid'
          : i.status === (t as InvoiceStatus) && shown(i) !== 'Paid');
const tabCount = (t: Tab) => state.invoices.filter((i) => inTab(i, t)).length;

const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return state.invoices.filter(
        (i) =>
            inTab(i, tab.value) &&
            (!tenantF.value || tenantName(i) === tenantF.value) &&
            (!shopF.value || i.shopCode === shopF.value) &&
            (!fromF.value || i.dueDate.slice(0, 10) >= fromF.value) &&
            (!toF.value || i.dueDate.slice(0, 10) <= toF.value) &&
            (!s ||
                `${i.invoiceNumber} ${tenantName(i)} ${i.shopCode} ${i.periodLabel}`
                    .toLowerCase()
                    .includes(s)),
    );
});
const pages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / PER)),
);
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
watch([tab, q, tenantF, shopF, fromF, toF], () => {
    page.value = 1;
    expanded.value = new Set();
});
const resetFilters = () => {
    tenantF.value = shopF.value = fromF.value = toF.value = '';
    q.value = '';
    tab.value = 'All';
};

// ── Stats ──
const billed = computed(() =>
    state.invoices.reduce((a, i) => a + i.amountDue, 0),
);
const collected = computed(() =>
    state.invoices.reduce((a, i) => a + i.amountPaid, 0),
);
const outstanding = computed(() =>
    state.invoices.reduce((a, i) => a + balance(i), 0),
);
const overdueTotal = computed(() =>
    state.invoices
        .filter((i) => i.status === 'Overdue')
        .reduce((a, i) => a + balance(i), 0),
);
const rate = computed(() =>
    billed.value ? Math.round((collected.value / billed.value) * 100) : 0,
);

// ── Expand + select ──
const expanded = ref<Set<string>>(new Set());
const toggle = (id: string) => {
    const n = new Set(expanded.value);
    n.has(id) ? n.delete(id) : n.add(id);
    expanded.value = n;
};
const selected = ref<Set<string>>(new Set());
const allIds = computed(() => filtered.value.map((i) => i.id));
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
const selectedInvoices = computed(() =>
    state.invoices.filter((i) => selected.value.has(i.id)),
);
const receiptsOf = (i: Invoice) =>
    state.receipts.filter((r) => r.invoiceId === i.id);
const dueText = (i: Invoice) => {
    if (balance(i) <= 0) return 'Settled';
    const d = daysBetween(TODAY, i.dueDate);
    return d < 0 ? trans(':ad late', { a: String(-d) }) : d === 0 ? 'Due today' : trans('in :ad', { a: String(d) });
};
const dueTone = (i: Invoice) =>
    balance(i) <= 0
        ? 'text-emerald-600'
        : daysBetween(TODAY, i.dueDate) < 0
          ? 'text-rose-600'
          : daysBetween(TODAY, i.dueDate) <= 5
            ? 'text-amber-600'
            : 'text-slate-400';
const barTone = (i: Invoice) =>
    balance(i) <= 0
        ? 'bg-emerald-500'
        : i.status === 'Overdue'
          ? 'bg-[#FF3B30]'
          : 'bg-[#FF9500]';
const pct = (i: Invoice) =>
    i.amountDue
        ? Math.min(100, Math.round((i.amountPaid / i.amountDue) * 100))
        : 0;
/** Bar width: a payment always shows at least a visible sliver. */
const fill = (i: Invoice) => (i.amountPaid > 0 ? Math.max(4, pct(i)) : 0);

// ── Create / generate invoices ──
const leaseLabel = (l: (typeof state.leases)[number]) =>
    `${l.shopCode} · ${getTenantById(l.tenantId)?.contactName ?? '—'}`;
const genOpen = ref(false);
const toBill = computed(() => leasesToBill());
const openGenerate = () => {
    genOpen.value = true;
};
const confirmGenerate = () => {
    generateInvoices(toBill.value.map((l) => l.id));
    genOpen.value = false;
    tab.value = 'All';
};

const exportCsv = (only = false) => {
    const src = only === true ? selectedInvoices.value : filtered.value;
    const csv = [
        [
            'Invoice',
            'Tenant',
            'Shop',
            'Period',
            'Due',
            'Amount',
            'Paid',
            'Balance',
            'Status',
        ],
        ...src.map((i) => [
            i.invoiceNumber,
            tenantName(i),
            i.shopCode,
            i.periodLabel,
            i.dueDate,
            i.amountDue,
            i.amountPaid,
            balance(i),
            i.status,
        ]),
    ]
        .map((r) => r.map((c) => `"${tr(c)}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = 'boutikflow-invoices.csv';
    a.click();
    pushToast('Invoices exported', 'boutikflow-invoices.csv', 'indigo');
};
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
                >
                    {{ $t('Billing') }}
                </p>
                <h1
                    class="text-[28px] font-semibold tracking-tight text-slate-900"
                >
                    {{ $t('Invoices') }}
                </h1>
                <p class="text-sm text-slate-500">
                    {{ $t('Create invoices and track what each tenant owes') }}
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
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="openGenerate"
                >
                    <Layers class="h-4 w-4" />{{
                        billingSettings.auto
                            ? $t('Auto-billing on')
                            : $t('Auto-billing off')
                    }}
                </button>
            </div>
        </div>

        <StatStrip
            :lead="{
                label: 'Outstanding to collect',
                value: formatFCFA(outstanding),
            }"
            :items="[
                { label: 'Total billed', value: formatFCFA(billed) },
                {
                    label: 'Collected',
                    value: formatFCFA(collected),
                    tone: 'text-emerald-600',
                    note: rate + '%',
                },
                {
                    label: 'Overdue',
                    value: formatFCFA(overdueTotal),
                    tone: 'text-rose-600',
                    note: $t(':a invoices', { a: String(tabCount('Overdue')) }),
                    onClick: () => (tab = 'Overdue'),
                },
                { label: 'Invoices', value: state.invoices.length },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{ $t('All invoices') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{ $t('Click a row to see its line items and payments.') }}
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
                    :placeholder="$t('Invoice, tenant, shop, period…')"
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
                                >{{ $t('Tenant') }}</label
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
                                        {{ $t('All tenants') }}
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
                                >{{ $t('Due from') }}</label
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
                                >{{ $t('Due to') }}</label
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
                            <th class="p-3.5 text-left">{{ $t('Invoice') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Tenant') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Due') }}</th>
                            <th class="w-56 p-3.5 px-6 text-left">
                                {{ $t('Payment') }}
                            </th>
                            <th class="p-3.5 text-right">
                                {{ $t('Balance') }}
                            </th>
                            <th class="w-20 p-3.5 text-center">
                                {{ $t('Status') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template v-for="i in rows" :key="i.id">
                            <tr
                                class="cursor-pointer transition"
                                :class="
                                    expanded.has(i.id)
                                        ? 'bg-slate-50'
                                        : selected.has(i.id)
                                          ? 'bg-bf-accent/[0.04]'
                                          : 'hover:bg-slate-50/70'
                                "
                                @click="toggle(i.id)"
                            >
                                <td class="w-12 p-3.5 pl-6" @click.stop>
                                    <input
                                        type="checkbox"
                                        class="bf-check"
                                        :checked="selected.has(i.id)"
                                        :aria-label="$t('Select :a', { a: String(i.invoiceNumber) })"
                                        @change="toggleSel(i.id)"
                                    />
                                </td>
                                <td class="p-3.5">
                                    <div class="flex items-center gap-3">
                                        <div>
                                            <p
                                                class="font-medium text-slate-900 tabular-nums"
                                            >
                                                {{ i.invoiceNumber }}
                                            </p>
                                            <p
                                                class="mt-0.5 flex items-center gap-1.5 text-xs text-slate-400"
                                            >
                                                <span
                                                    class="rounded bg-slate-100 px-1.5 font-semibold text-slate-600 tabular-nums"
                                                    >{{ i.shopCode }}</span
                                                >{{ $tr(i.periodLabel) }}
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <div class="flex items-center gap-2.5">
                                        <AvatarInitialsComponent
                                            :name="tenantName(i)"
                                            size="sm"
                                            variant="soft"
                                        /><span class="text-slate-700">{{
                                            tenantName(i)
                                        }}</span>
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <p class="text-slate-700 tabular-nums">
                                        {{ formatDate(i.dueDate) }}
                                    </p>
                                    <p
                                        class="mt-0.5 text-xs font-medium"
                                        :class="dueTone(i)"
                                    >
                                        {{ $tr(dueText(i)) }}
                                    </p>
                                </td>
                                <td class="p-3.5 px-6">
                                    <div
                                        class="h-2 overflow-hidden rounded-full bg-slate-200/70"
                                    >
                                        <div
                                            class="h-full rounded-full transition-all duration-700"
                                            :class="barTone(i)"
                                            :style="{ width: fill(i) + '%' }"
                                        />
                                    </div>
                                    <p
                                        class="mt-1.5 flex justify-between text-[11px] text-slate-400 tabular-nums"
                                    >
                                        <span>{{
                                            formatFCFA(i.amountPaid)
                                        }}</span
                                        ><span>{{ pct(i) }}%</span>
                                    </p>
                                </td>
                                <td class="p-3.5 text-right">
                                    <p
                                        class="font-semibold tabular-nums"
                                        :class="
                                            balance(i) <= 0
                                                ? 'text-slate-300'
                                                : i.status === 'Overdue'
                                                  ? 'text-rose-600'
                                                  : 'text-slate-900'
                                        "
                                    >
                                        {{ formatFCFA(balance(i)) }}
                                    </p>
                                    <p
                                        class="mt-0.5 text-xs text-slate-400 tabular-nums"
                                    >
                                        {{
                                            $t('of :a', {
                                                a: String(
                                                    formatFCFA(i.amountDue),
                                                ),
                                            })
                                        }}
                                    </p>
                                </td>
                                <td class="p-3.5" @click.stop>
                                    <div class="flex items-center justify-center gap-1">
                                    <span
                                        class="flex justify-center"
                                        :class="tone(i)"
                                        :title="$t(statusLabel(i))"
                                        role="img"
                                        :aria-label="$t(statusLabel(i))"
                                        ><component
                                            :is="statusIcon[shown(i)]"
                                            class="h-[19px] w-[19px]"
                                            stroke-width="2"
                                    /></span>
                                    <RowDeleteButton type="invoice" :id="i.id" :name="i.invoiceNumber" />
                                    </div>
                                </td>
                            </tr>
                            <Transition
                                name="bf-unfold"
                                :duration="{ enter: 380, leave: 200 }"
                            >
                                <tr v-if="expanded.has(i.id)">
                                    <td
                                        colspan="7"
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
                                                                    i.invoiceNumber
                                                                }}</span
                                                            >
                                                            {{
                                                                $t(
                                                                    '· :a · Shop :b',
                                                                    {
                                                                        a: String(
                                                                            tenantName(
                                                                                i,
                                                                            ),
                                                                        ),
                                                                        b: String(
                                                                            i.shopCode,
                                                                        ),
                                                                    },
                                                                )
                                                            }}
                                                        </p>
                                                        <div class="flex gap-2">
                                                            <button
                                                                v-if="
                                                                    balance(i) >
                                                                    0
                                                                "
                                                                class="h-8 rounded-xl bg-bf-accent px-4 text-[12.5px] font-medium text-white transition hover:bg-bf-accent-hover"
                                                                @click.stop="
                                                                    openPaymentDrawer(
                                                                        i.id,
                                                                    )
                                                                "
                                                            >
                                                                {{
                                                                    $t(
                                                                        'Record payment',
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
                                                                    $t(
                                                                        'Invoice',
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
                                                                                'Period',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium"
                                                                    >
                                                                        {{
                                                                            $tr(i.periodLabel)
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
                                                                                'Due date',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatDate(
                                                                                i.dueDate,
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
                                                                                'Complex',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium"
                                                                    >
                                                                        {{
                                                                            i.complexName
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between gap-3"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Created by',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="truncate font-medium"
                                                                        :title="
                                                                            i.createdAt
                                                                                ? formatDate(
                                                                                      i.createdAt,
                                                                                  )
                                                                                : ''
                                                                        "
                                                                    >
                                                                        {{
                                                                            i.createdBy ??
                                                                            '—'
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
                                                                                'Days late',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                        :class="
                                                                            i.daysLate
                                                                                ? 'text-rose-600'
                                                                                : ''
                                                                        "
                                                                    >
                                                                        {{
                                                                            i.daysLate ||
                                                                            '—'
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
                                                                    $t(
                                                                        'Line items',
                                                                    )
                                                                }}
                                                            </p>
                                                            <dl
                                                                class="space-y-2 text-[12.5px]"
                                                            >
                                                                <div
                                                                    v-for="(
                                                                        it, idx
                                                                    ) in i.items"
                                                                    :key="idx"
                                                                    class="flex justify-between gap-3"
                                                                >
                                                                    <dt
                                                                        class="truncate text-slate-500"
                                                                    >
                                                                        {{
                                                                            $tr(it.description)
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                it.amount,
                                                                            )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between border-t border-slate-100 pt-2"
                                                                >
                                                                    <dt
                                                                        class="text-slate-700"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Total',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-semibold tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                i.amountDue,
                                                                            )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                            </dl>
                                                        </div>
                                                        <div
                                                            class="rounded-xl bg-white p-4 ring-1 ring-bf-accent/25 ring-inset"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-bf-accent uppercase"
                                                            >
                                                                {{
                                                                    $t(
                                                                        'Payment',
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
                                                                                'Paid',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                i.amountPaid,
                                                                            )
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
                                                                                'Balance',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="text-[14px] font-semibold tabular-nums"
                                                                        :class="
                                                                            balance(
                                                                                i,
                                                                            ) >
                                                                            0
                                                                                ? 'text-rose-600'
                                                                                : 'text-emerald-600'
                                                                        "
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                balance(
                                                                                    i,
                                                                                ),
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
                                                                            pct(
                                                                                i,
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
                                                                        ':a% paid',
                                                                        {
                                                                            a: String(
                                                                                pct(
                                                                                    i,
                                                                                ),
                                                                            ),
                                                                        },
                                                                    )
                                                                }}
                                                            </p>
                                                        </div>
                                                        <div
                                                            class="rounded-xl border border-slate-100 bg-white p-4"
                                                        >
                                                            <div
                                                                class="mb-3 flex items-center justify-between"
                                                            >
                                                                <p
                                                                    class="text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                                >
                                                                    {{
                                                                        $t(
                                                                            'Receipts',
                                                                        )
                                                                    }}
                                                                </p>
                                                                <span
                                                                    class="text-[11px] text-slate-400 tabular-nums"
                                                                    >{{
                                                                        receiptsOf(
                                                                            i,
                                                                        ).length
                                                                    }}</span
                                                                >
                                                            </div>
                                                            <ol
                                                                class="space-y-3"
                                                            >
                                                                <li
                                                                    v-for="r in receiptsOf(
                                                                        i,
                                                                    )"
                                                                    :key="r.id"
                                                                >
                                                                    <button
                                                                        class="flex w-full items-baseline justify-between gap-2 text-left"
                                                                        @click.stop="
                                                                            openReceiptModal(
                                                                                r.id,
                                                                            )
                                                                        "
                                                                    >
                                                                        <div>
                                                                            <p
                                                                                class="text-[12.5px] font-medium text-bf-accent tabular-nums"
                                                                            >
                                                                                {{
                                                                                    r.receiptNumber
                                                                                }}
                                                                            </p>
                                                                            <p
                                                                                class="text-[11px] text-slate-400"
                                                                            >
                                                                                {{
                                                                                    formatDate(
                                                                                        r.paidAt,
                                                                                    )
                                                                                }}
                                                                                ·
                                                                                {{
                                                                                    $t(
                                                                                        r.paymentMethod,
                                                                                    )
                                                                                }}
                                                                            </p>
                                                                            <p
                                                                                class="mt-0.5 text-[11px] text-slate-500"
                                                                            >
                                                                                {{
                                                                                    $t(
                                                                                        'Received by',
                                                                                    )
                                                                                }}
                                                                                <span
                                                                                    class="font-medium text-slate-700"
                                                                                    >{{
                                                                                        $tr(r.issuedBy)
                                                                                    }}</span
                                                                                >
                                                                            </p>
                                                                        </div>
                                                                        <p
                                                                            class="text-[12px] font-medium text-emerald-600 tabular-nums"
                                                                        >
                                                                            +
                                                                            {{
                                                                                formatFCFA(
                                                                                    r.amountPaid,
                                                                                )
                                                                            }}
                                                                        </p>
                                                                    </button>
                                                                </li>
                                                                <li
                                                                    v-if="
                                                                        !receiptsOf(
                                                                            i,
                                                                        ).length
                                                                    "
                                                                    class="text-[12px] text-slate-400"
                                                                >
                                                                    {{
                                                                        $t(
                                                                            'No payments yet.',
                                                                        )
                                                                    }}
                                                                </li>
                                                            </ol>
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
                                colspan="7"
                                class="p-10 text-center text-slate-500"
                            >
                                {{ $t('No invoices match your filters.') }}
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
                                    $t('· :a due', {
                                        a: String(
                                            formatFCFA(
                                                selectedInvoices.reduce(
                                                    (a, i) => a + balance(i),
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
                            class="h-8 rounded-xl bg-white px-4 text-[12.5px] font-medium text-slate-900 transition hover:bg-slate-100"
                            @click="exportCsv(true)"
                        >
                            {{ $t('Export selected') }}
                        </button>
                        <BulkDeleteButton type="invoice" :ids="selected" @done="selected = new Set()" />
                        <button
                            class="grid h-8 w-8 place-items-center rounded-xl text-white/60 transition hover:bg-white/10 hover:text-white"
                            :aria-label="$t('Clear selection')"
                            @click="selected = new Set()"
                        >
                            ✕
                        </button>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <Teleport to="body">
            <Transition name="bf-fade">
                <div
                    v-if="genOpen"
                    class="fixed inset-0 z-[60] grid place-items-center bg-black/30 p-4 backdrop-blur-sm"
                    @click.self="genOpen = false"
                >
                    <div
                        class="w-full max-w-lg rounded-2xl border border-slate-200 bg-bf-surface p-6 shadow-2xl"
                    >
                        <div class="flex items-start justify-between">
                            <div>
                                <h2 class="text-lg font-semibold">
                                    {{ $t('Invoice generation') }}
                                </h2>
                                <p class="text-sm text-slate-500">
                                    {{
                                        $t(
                                            'Invoices are created automatically; run it by hand here if needed.',
                                        )
                                    }}
                                </p>
                            </div>
                            <button
                                type="button"
                                class="rounded-xl p-1.5 hover:bg-slate-100"
                                @click="genOpen = false"
                            >
                                <X class="h-5 w-5" />
                            </button>
                        </div>
                        <div
                            class="mt-5 flex items-start justify-between gap-4 rounded-xl bg-slate-50 p-4"
                        >
                            <div>
                                <p
                                    class="text-[13.5px] font-semibold text-slate-900"
                                >
                                    {{ $t('Generate automatically') }}
                                </p>
                                <p
                                    class="mt-0.5 text-[12px] leading-relaxed text-slate-500"
                                >
                                    {{
                                        $t(
                                            'Each new billing period, every active subscription is invoiced without you pressing anything.',
                                        )
                                    }}
                                </p>
                                <label
                                    class="mt-2.5 flex items-center gap-2 text-[12px] text-slate-600"
                                    >{{ $t('Due in')
                                    }}<input
                                        v-model.number="
                                            billingSettings.dueInDays
                                        "
                                        :disabled="!isAdmin"
                                        @change="saveBillingSettings"
                                        type="number"
                                        min="1"
                                        max="60"
                                        class="h-7 w-14 rounded-lg border border-slate-200 bg-white px-2 text-center text-[12.5px] tabular-nums outline-none focus:border-bf-accent"
                                    />{{ $t('days') }}</label
                                >
                            </div>
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="billingSettings.auto"
                                :disabled="!isAdmin"
                                class="relative mt-0.5 h-6 w-11 shrink-0 rounded-xl transition"
                                :class="
                                    billingSettings.auto
                                        ? 'bg-bf-accent'
                                        : 'bg-slate-300'
                                "
                                @click="
                                    billingSettings.auto = !billingSettings.auto;
                                    saveBillingSettings();
                                "
                            >
                                <span
                                    class="absolute top-0.5 left-0.5 h-5 w-5 rounded-xl bg-white shadow transition-transform"
                                    :class="
                                        billingSettings.auto
                                            ? 'translate-x-5'
                                            : ''
                                    "
                                />
                            </button>
                        </div>
                        <ul
                            v-if="toBill.length"
                            class="mt-4 max-h-72 divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-100"
                        >
                            <li
                                v-for="l in toBill"
                                :key="l.id"
                                class="flex items-center justify-between gap-3 px-4 py-2.5 text-[13px]"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="truncate font-medium text-slate-900"
                                    >
                                        {{ $tr(leaseLabel(l)) }}
                                    </p>
                                    <p class="text-xs text-slate-400">
                                        {{
                                            $tr(currentPeriodLabel(l.billingCycle))
                                        }}
                                        · {{ $t(l.billingCycle) }}
                                    </p>
                                </div>
                                <span class="font-semibold tabular-nums">{{
                                    formatFCFA(cycleAmount(l))
                                }}</span>
                            </li>
                        </ul>
                        <p
                            v-else
                            class="mt-5 rounded-xl bg-slate-50 p-5 text-center text-[13px] text-slate-500"
                        >
                            {{
                                $t(
                                    'Every subscription is already billed for this period.',
                                )
                            }}
                        </p>
                        <div
                            v-if="toBill.length"
                            class="mt-4 flex items-center justify-between text-[13px]"
                        >
                            <span class="text-slate-500"
                                >{{ toBill.length }} {{ $t('invoices') }} ·
                                {{ $t('due in 10 days') }}</span
                            ><span
                                class="text-[16px] font-semibold tabular-nums"
                                >{{
                                    formatFCFA(
                                        toBill.reduce(
                                            (a, l) => a + cycleAmount(l),
                                            0,
                                        ),
                                    )
                                }}</span
                            >
                        </div>
                        <div class="mt-6 flex justify-end gap-2">
                            <button
                                class="!rounded-xl"
                                type="button"
                                :class="btnGhost"
                                @click="genOpen = false"
                            >
                                {{ $t('Cancel') }}
                            </button>
                            <button
                                class="!rounded-xl"
                                type="button"
                                :class="btnPrimary"
                                :disabled="!toBill.length"
                                @click="confirmGenerate"
                            >
                                {{ $t('Generate') }}
                            </button>
                        </div>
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
