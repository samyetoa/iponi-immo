<script setup lang="ts">
import { tr } from '@/lib/locale';
import {
    Banknote,
    CalendarDays,
    ChevronDown,
    CreditCard,
    Download,
    Search,
    Store,
    User,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import PaginationComponent from './PaginationComponent.vue';
import { btnGhost, btnPrimary, card, formatDate, inputCls } from './shared';
import RecordPaymentModal from './RecordPaymentModal.vue';
import StatStrip from './StatStrip.vue';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

import { users } from './usersData';

const titleOf = (name: string) =>
    users.find((u) => u.name === name)?.title ?? '';
const { state, openReceiptModal, openPaymentDrawer, pushToast } =
    useBoutikFlowStore();
const payOpen = ref(false);

type Receipt = (typeof state.receipts)[number];

const METHODS = ['Cash', 'Mobile Money', 'Bank Transfer'] as const;
const METHOD_COLOR: Record<string, string> = {
    Cash: '#34C759',
    'Mobile Money': '#FF9500',
    'Bank Transfer': '#0071E3',
};
const TABS = [['All', 'All'], ...METHODS.map((m) => [m, m] as const)] as const;
type Tab = 'All' | (typeof METHODS)[number];
const tab = ref<Tab>('All');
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
const tenantOpts = computed(() =>
    [...new Set(state.receipts.map((r) => r.tenantContactName))].sort(),
);
const shopOpts = computed(() =>
    [...new Set(state.receipts.map((r) => r.shopCode))].sort(),
);

const inTab = (r: Receipt, t: Tab) => t === 'All' || r.paymentMethod === t;
const tabCount = (t: Tab) => state.receipts.filter((r) => inTab(r, t)).length;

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
const total = computed(() =>
    state.receipts.reduce((a, r) => a + r.amountPaid, 0),
);
const monthPrefix = computed(
    () =>
        state.receipts
            .map((r) => r.paidAt.slice(0, 7))
            .sort()
            .pop() ?? '',
);
const thisMonth = computed(() =>
    state.receipts
        .filter((r) => r.paidAt.slice(0, 7) === monthPrefix.value)
        .reduce((a, r) => a + r.amountPaid, 0),
);
const average = computed(() =>
    state.receipts.length ? Math.round(total.value / state.receipts.length) : 0,
);
const byMethod = (m: string) =>
    state.receipts
        .filter((r) => r.paymentMethod === m)
        .reduce((a, r) => a + r.amountPaid, 0);
const topMethod = computed(
    () => [...METHODS].sort((a, b) => byMethod(b) - byMethod(a))[0],
);

// ── Expand + select ──
const expanded = ref<Set<string>>(new Set());
const toggle = (id: string) => {
    const n = new Set(expanded.value);
    n.has(id) ? n.delete(id) : n.add(id);
    expanded.value = n;
};
const selected = ref<Set<string>>(new Set());
const allIds = computed(() => filtered.value.map((r) => r.id));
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
const selectedReceipts = computed(() =>
    state.receipts.filter((r) => selected.value.has(r.id)),
);

const exportCsv = (only = false) => {
    const src = only === true ? selectedReceipts.value : filtered.value;
    const csv = [
        [
            'Receipt',
            'Tenant',
            'Shop',
            'Invoice',
            'Period',
            'Method',
            'Reference',
            'Date',
            'Amount',
        ],
        ...src.map((r) => [
            r.receiptNumber,
            r.tenantContactName,
            r.shopCode,
            r.invoiceNumber,
            r.periodLabel,
            r.paymentMethod,
            r.referenceId,
            r.paidAt,
            r.amountPaid,
        ]),
    ]
        .map((r) => r.map((c) => `"${tr(c)}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = 'boutikflow-receipts.csv';
    a.click();
    pushToast('Receipts exported', 'boutikflow-receipts.csv', 'indigo');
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
                    {{ $t('Payments') }}
                </h1>
                <p class="text-sm text-slate-500">
                    {{
                        $t(':a payments recorded', {
                            a: String(state.receipts.length),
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
                    @click="payOpen = true"
                >
                    <Banknote class="h-4 w-4" />{{ $t('Record payment') }}
                </button>
            </div>
        </div>

        <StatStrip
            :lead="{
                label: 'Total collected',
                value: formatFCFA(total),
                tone: 'text-emerald-600',
            }"
            :items="[
                { label: 'Receipts issued', value: state.receipts.length },
                { label: 'Latest month', value: formatFCFA(thisMonth) },
                { label: 'Average receipt', value: formatFCFA(average) },
                {
                    label: 'Top method',
                    value: topMethod,
                    note: formatFCFA(byMethod(topMethod)),
                },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{ $t('Payment receipts') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{
                        $t(
                            'Click a row for details, or open the printable receipt.',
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
                    :placeholder="$t('Receipt, tenant, shop, reference…')"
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
                    @click="tab = t[0] as Tab"
                >
                    <i
                        v-if="t[0] !== 'All'"
                        class="h-2 w-2 rounded-full"
                        :style="{ background: METHOD_COLOR[t[0]] }"
                    />{{ $t(t[1])
                    }}<span
                        class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                        >{{ tabCount(t[0] as Tab) }}</span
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
                                >{{ $t('Paid from') }}</label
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
                                >{{ $t('Paid to') }}</label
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
                            <th class="p-3.5 text-left">{{ $t('Receipt') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Tenant') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Shop') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Method') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Date') }}</th>
                            <th class="p-3.5 text-right">{{ $t('Amount') }}</th>
                            <th class="w-14 p-3.5 pr-6" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template v-for="r in rows" :key="r.id">
                            <tr
                                class="cursor-pointer transition"
                                :class="
                                    expanded.has(r.id)
                                        ? 'bg-slate-50'
                                        : selected.has(r.id)
                                          ? 'bg-bf-accent/[0.04]'
                                          : 'hover:bg-slate-50/70'
                                "
                                @click="toggle(r.id)"
                            >
                                <td class="w-12 p-3.5 pl-6" @click.stop>
                                    <input
                                        type="checkbox"
                                        class="bf-check"
                                        :checked="selected.has(r.id)"
                                        :aria-label="$t('Select :a', { a: String(r.receiptNumber) })"
                                        @change="toggleSel(r.id)"
                                    />
                                </td>
                                <td class="p-3.5">
                                    <div class="flex items-center gap-3">
                                        <div>
                                            <p class="font-medium tabular-nums">
                                                {{ r.receiptNumber }}
                                            </p>
                                            <p
                                                class="text-xs text-slate-400 tabular-nums"
                                            >
                                                {{ r.invoiceNumber }}
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <div class="flex items-center gap-2.5">
                                        <AvatarInitialsComponent
                                            :name="r.tenantContactName"
                                            size="sm"
                                            variant="soft"
                                        /><span class="text-slate-700">{{
                                            r.tenantContactName
                                        }}</span>
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="rounded-lg bg-slate-100 px-2 py-0.5 text-xs font-semibold tabular-nums"
                                        >{{ r.shopCode }}</span
                                    >
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="inline-flex items-center gap-1.5 text-slate-600"
                                        ><i
                                            class="h-2 w-2 rounded-full"
                                            :style="{
                                                background:
                                                    METHOD_COLOR[
                                                        r.paymentMethod
                                                    ],
                                            }"
                                        />{{ $t(r.paymentMethod) }}</span
                                    >
                                </td>
                                <td class="p-3.5 text-slate-500 tabular-nums">
                                    {{ formatDate(r.paidAt) }}
                                </td>
                                <td
                                    class="p-3.5 text-right font-medium text-emerald-600 tabular-nums"
                                >
                                    + {{ formatFCFA(r.amountPaid) }}
                                </td>
                                <td class="p-3.5 pr-6" @click.stop></td>
                            </tr>
                            <Transition
                                name="bf-unfold"
                                :duration="{ enter: 380, leave: 200 }"
                            >
                                <tr v-if="expanded.has(r.id)">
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
                                                                    r.receiptNumber
                                                                }}</span
                                                            >
                                                            {{
                                                                $t(
                                                                    '· :a · Shop :b',
                                                                    {
                                                                        a: String(
                                                                            r.tenantContactName,
                                                                        ),
                                                                        b: String(
                                                                            r.shopCode,
                                                                        ),
                                                                    },
                                                                )
                                                            }}
                                                        </p>
                                                        <button
                                                            class="h-8 rounded-xl bg-bf-accent px-4 text-[12.5px] font-medium text-white transition hover:bg-bf-accent-hover"
                                                            @click.stop="
                                                                openReceiptModal(
                                                                    r.id,
                                                                )
                                                            "
                                                        >
                                                            {{ $t('View & print receipt') }}
                                                        </button>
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
                                                                    $t('Payer')
                                                                }}
                                                            </p>
                                                            <div
                                                                class="mb-3 flex items-center gap-2.5"
                                                            >
                                                                <AvatarInitialsComponent
                                                                    :name="
                                                                        r.tenantContactName
                                                                    "
                                                                    size="sm"
                                                                    variant="soft"
                                                                />
                                                                <div>
                                                                    <p
                                                                        class="text-[13px] font-medium"
                                                                    >
                                                                        {{
                                                                            r.tenantContactName
                                                                        }}
                                                                    </p>
                                                                    <p
                                                                        class="text-[11px] text-slate-400"
                                                                    >
                                                                        {{
                                                                            r.tenantContactName
                                                                        }}
                                                                    </p>
                                                                </div>
                                                            </div>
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
                                                                                'Shop',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            r.shopCode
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
                                                                            r.complexName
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
                                                                        'Transaction',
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
                                                                                'Method',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="flex items-center gap-1.5 font-medium"
                                                                    >
                                                                        <CreditCard
                                                                            class="h-3.5 w-3.5 text-slate-400"
                                                                        />{{
                                                                            $t(
                                                                                r.paymentMethod,
                                                                            )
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
                                                                                'Reference',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="truncate font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            r.referenceId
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
                                                                                'Paid on',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatDate(
                                                                                r.paidAt,
                                                                            )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                            </dl>
                                                            <div
                                                                class="mt-3 flex items-center gap-2.5 border-t border-slate-100 pt-3"
                                                            >
                                                                <AvatarInitialsComponent
                                                                    :name="
                                                                        r.issuedBy
                                                                    "
                                                                    size="sm"
                                                                    variant="solid"
                                                                />
                                                                <div
                                                                    class="min-w-0"
                                                                >
                                                                    <p
                                                                        class="text-[10px] font-medium tracking-[0.14em] text-slate-400 uppercase"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Received by',
                                                                            )
                                                                        }}
                                                                    </p>
                                                                    <p
                                                                        class="truncate text-[13px] font-medium text-slate-900"
                                                                    >
                                                                        {{
                                                                            $tr(r.issuedBy)
                                                                        }}
                                                                    </p>
                                                                    <p
                                                                        v-if="
                                                                            titleOf(
                                                                                r.issuedBy,
                                                                            )
                                                                        "
                                                                        class="truncate text-[11px] text-slate-400"
                                                                    >
                                                                        {{
                                                                            $tr(titleOf(
                                                                                r.issuedBy,
                                                                            ))
                                                                        }}
                                                                    </p>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div
                                                            class="rounded-xl bg-white p-4 ring-1 ring-bf-accent/25 ring-inset"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-bf-accent uppercase"
                                                            >
                                                                {{
                                                                    $t(
                                                                        'Settlement',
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
                                                                                'Before',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                r.previousBalance,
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
                                                                                'Paid',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium text-emerald-600 tabular-nums"
                                                                    >
                                                                        −
                                                                        {{
                                                                            formatFCFA(
                                                                                r.amountPaid,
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
                                                                                'Remaining',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="text-[14px] font-semibold tabular-nums"
                                                                        :class="
                                                                            r.remainingBalance >
                                                                            0
                                                                                ? 'text-rose-600'
                                                                                : 'text-emerald-600'
                                                                        "
                                                                    >
                                                                        {{
                                                                            formatFCFA(
                                                                                r.remainingBalance,
                                                                            )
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
                                                                                'Number',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            r.invoiceNumber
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
                                                                                'Period',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium"
                                                                    >
                                                                        {{
                                                                            $tr(r.periodLabel)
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
                                                                                'State',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium"
                                                                        :class="
                                                                            r.remainingBalance >
                                                                            0
                                                                                ? 'text-amber-600'
                                                                                : 'text-emerald-600'
                                                                        "
                                                                    >
                                                                        {{
                                                                            r.remainingBalance >
                                                                            0
                                                                                ? $t(
                                                                                      'Part-paid',
                                                                                  )
                                                                                : $t(
                                                                                      'Settled',
                                                                                  )
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                            </dl>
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
                                {{ $t('No receipts match your filters.') }}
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
                                ·
                                {{
                                    formatFCFA(
                                        selectedReceipts.reduce(
                                            (a, r) => a + r.amountPaid,
                                            0,
                                        ),
                                    )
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
        <RecordPaymentModal v-model="payOpen" />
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
