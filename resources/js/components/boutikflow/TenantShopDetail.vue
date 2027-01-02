<script setup lang="ts">
import { ChevronRight, Eye } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    btnGhost,
    card,
    formatDate, formatStart,
    invoiceBadge,
    leaseProgress,
    shopStatusStyle,
} from './shared';
import { reports, type ReportStatus } from './shopLogs';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const props = defineProps<{ shopId: string }>();
const emit = defineEmits<{
    (e: 'back'): void;
    (e: 'open-subscription', id: string): void;
}>();
const {
    tenantShops,
    tenantLeases,
    tenantInvoices,
    tenantReceipts,
    openReceiptModal,
    tenantTab,
} = useBoutikFlowStore();

const shop = computed(
    () => tenantShops.value.find((x) => x.id === props.shopId) ?? null,
);
const lease = computed(
    () => tenantLeases.value.find((l) => l.shopId === props.shopId) ?? null,
);
const invoices = computed(() =>
    tenantInvoices.value
        .filter((i) => i.shopId === props.shopId)
        .sort((a, b) => b.dueDate.localeCompare(a.dueDate)),
);
const receipts = computed(() =>
    tenantReceipts.value
        .filter((r) => r.shopCode === shop.value?.code)
        .sort((a, b) => b.paidAt.localeCompare(a.paidAt)),
);
const issues = computed(() =>
    reports
        .filter((r) => r.shopId === props.shopId)
        .sort((a, b) => b.at.localeCompare(a.at)),
);
const owed = computed(() =>
    invoices.value.reduce(
        (a, i) => a + Math.max(0, i.amountDue - i.amountPaid),
        0,
    ),
);
const openIssues = computed(
    () => issues.value.filter((r) => r.status !== 'Resolved').length,
);
const DOT: Record<ReportStatus, string> = {
    Open: 'bg-rose-500',
    'In progress': 'bg-[#FF9500]',
    Resolved: 'bg-emerald-500',
};
const tab = ref<'overview' | 'invoices' | 'receipts' | 'issues'>('overview');
const TABS = [
    ['overview', 'Overview'],
    ['invoices', 'Invoices'],
    ['receipts', 'Receipts'],
    ['issues', 'Issues'],
] as const;
const count = (k: string) =>
    k === 'invoices'
        ? invoices.value.length
        : k === 'receipts'
          ? receipts.value.length
          : k === 'issues'
            ? issues.value.length
            : null;
const EYEBROW =
    'text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase';
const goIssue = () => {
    tenantTab.value = 'issues';
};
</script>

<template>
    <div v-if="shop" class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav class="flex min-w-0 items-center gap-2 text-[15px]">
                <button
                    class="text-slate-500 transition hover:text-slate-900"
                    @click="emit('back')"
                >
                    {{ $t('My shops') }}
                </button>
                <ChevronRight class="h-4 w-4 shrink-0 text-slate-300" />
                <span class="font-semibold text-slate-900">{{
                    $t('Shop :a', { a: String(shop.code) })
                }}</span>
            </nav>
            <button
                v-if="lease"
                :class="btnGhost"
                class="!rounded-xl"
                @click="emit('open-subscription', lease.id)"
            >
                {{ $t('Open subscription') }}
            </button>
        </div>

        <section class="pt-1">
            <div class="flex flex-wrap items-center gap-2">
                <h1
                    class="text-[24px] leading-tight font-semibold tracking-[-0.02em] text-slate-900"
                >
                    {{ $t('Shop :a', { a: String(shop.code) }) }}
                </h1>
                <span
                    class="inline-flex h-6 items-center gap-1.5 rounded-full bg-slate-100 px-2.5 text-[12px] font-medium text-slate-700"
                    ><i
                        class="h-1.5 w-1.5 rounded-full"
                        :class="shopStatusStyle[shop.status].dot"
                    />{{ $t(shopStatusStyle[shop.status].label) }}</span
                >
            </div>
            <p class="mt-1.5 text-[13px] text-slate-500">
                {{ shop.complexName }} · {{ $tr(shop.block) }} · {{ $tr(shop.floor) }} ·
                {{ shop.areaSqm }} m²
            </p>
        </section>

        <dl
            class="grid grid-cols-2 border-y border-slate-200/70 lg:grid-cols-4"
        >
            <div class="py-4 pr-6">
                <dt :class="EYEBROW">{{ $t('Monthly rent') }}</dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-bf-accent tabular-nums"
                >
                    {{ formatFCFA(shop.monthlyRent) }}
                </dd>
            </div>
            <div class="border-l border-slate-200/70 px-6 py-4">
                <dt :class="EYEBROW">{{ $t('Balance owed') }}</dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold tabular-nums"
                    :class="owed > 0 ? 'text-rose-600' : 'text-emerald-600'"
                >
                    {{ formatFCFA(owed) }}
                </dd>
            </div>
            <div
                class="border-t border-slate-200/70 py-4 pr-6 lg:border-t-0 lg:border-l lg:px-6"
            >
                <dt :class="EYEBROW">{{ $t('Lease ends') }}</dt>
                <dd
                    class="mt-1.5 text-[15px] leading-[22px] font-semibold text-slate-900"
                >
                    {{ lease ? formatDate(lease.endDate) : '—' }}
                </dd>
            </div>
            <div
                class="border-t border-l border-slate-200/70 px-6 py-4 lg:border-t-0"
            >
                <dt :class="EYEBROW">{{ $t('Open issues') }}</dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold tabular-nums"
                    :class="openIssues ? 'text-amber-600' : 'text-slate-900'"
                >
                    {{ openIssues }}
                </dd>
            </div>
        </dl>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_310px]">
            <section :class="card" class="min-w-0 self-start overflow-hidden">
                <div
                    role="tablist"
                    class="flex flex-wrap items-center gap-1 border-b border-slate-100 px-3.5"
                >
                    <button
                        v-for="t in TABS"
                        :key="t[0]"
                        role="tab"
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
                            v-if="count(t[0]) !== null"
                            class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                            >{{ count(t[0]) }}</span
                        >
                        <span
                            v-if="tab === t[0]"
                            class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                        />
                    </button>
                </div>
                <div v-if="tab === 'overview'" class="p-6">
                    <div class="mb-5">
                        <h2 class="text-[15px] font-semibold text-slate-900">
                            {{ $t('Shop details') }}
                        </h2>
                        <p class="mt-0.5 text-[12.5px] text-slate-500">
                            {{ $t('Where it is and what it includes.') }}
                        </p>
                    </div>
                    <dl
                        class="grid grid-cols-1 gap-x-10 gap-y-3 text-sm sm:grid-cols-2"
                    >
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Zone') }}</dt>
                            <dd class="font-medium">{{ shop.complexName }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Block') }}</dt>
                            <dd class="font-medium">{{ $tr(shop.block) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Floor') }}</dt>
                            <dd class="font-medium">{{ $tr(shop.floor) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Surface') }}</dt>
                            <dd class="font-medium tabular-nums">
                                {{ shop.areaSqm }} m²
                            </dd>
                        </div>
                    </dl>
                    <div v-if="shop.amenities.length" class="mt-6">
                        <p :class="EYEBROW" class="mb-2">
                            {{ $t('Amenities') }}
                        </p>
                        <div class="flex flex-wrap gap-1.5">
                            <span
                                v-for="a in shop.amenities"
                                :key="a"
                                class="rounded-full bg-slate-100 px-2.5 py-1 text-[12px] text-slate-600"
                                >{{ $tr(a) }}</span
                            >
                        </div>
                    </div>
                </div>
                <div
                    v-else-if="tab === 'invoices'"
                    class="divide-y divide-slate-100"
                >
                    <p
                        v-if="!invoices.length"
                        class="p-10 text-center text-sm text-slate-400"
                    >
                        {{ $t('No invoices for this shop.') }}
                    </p>
                    <div
                        v-for="i in invoices"
                        :key="i.id"
                        class="flex items-center gap-4 px-6 py-3.5 text-sm"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="font-medium tabular-nums">
                                {{ i.invoiceNumber }}
                            </p>
                            <p class="text-xs text-slate-400">
                                {{ $tr(i.periodLabel) }} ·
                                {{ formatDate(i.dueDate) }}
                            </p>
                        </div>
                        <span class="font-medium tabular-nums">{{
                            formatFCFA(i.amountDue)
                        }}</span>
                        <span
                            class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                            :class="invoiceBadge[i.status]"
                            >{{ $t(i.status) }}</span
                        >
                    </div>
                </div>
                <div
                    v-else-if="tab === 'receipts'"
                    class="divide-y divide-slate-100"
                >
                    <p
                        v-if="!receipts.length"
                        class="p-10 text-center text-sm text-slate-400"
                    >
                        {{ $t('No receipts for this shop.') }}
                    </p>
                    <div
                        v-for="r in receipts"
                        :key="r.id"
                        class="flex items-center gap-4 px-6 py-3.5 text-sm"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="font-medium tabular-nums">
                                {{ r.receiptNumber }}
                            </p>
                            <p class="text-xs text-slate-400">
                                {{ formatDate(r.paidAt) }} ·
                                {{ $t(r.paymentMethod) }}
                            </p>
                        </div>
                        <span class="font-medium text-emerald-600 tabular-nums"
                            >+ {{ formatFCFA(r.amountPaid) }}</span
                        >
                        <button
                            class="text-slate-400 hover:text-bf-accent"
                            :title="$t('View receipt')"
                            @click="openReceiptModal(r.id)"
                        >
                            <Eye class="h-4 w-4" />
                        </button>
                    </div>
                </div>
                <div v-else class="divide-y divide-slate-100">
                    <p
                        v-if="!issues.length"
                        class="p-10 text-center text-sm text-slate-400"
                    >
                        {{ $t('No issues on this shop.') }}
                    </p>
                    <button
                        v-for="r in issues"
                        :key="r.id"
                        class="flex w-full items-center gap-4 px-6 py-3.5 text-left text-sm hover:bg-slate-50"
                        @click="goIssue"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">{{ r.title }}</p>
                            <p class="text-xs text-slate-400">
                                {{ $tr(r.category) }} · {{ formatDate(r.at) }}
                            </p>
                        </div>
                        <span
                            class="inline-flex items-center gap-2 text-[12.5px] font-medium text-slate-700"
                            ><i
                                class="h-2 w-2 rounded-full"
                                :class="DOT[r.status]"
                            />{{ $t(r.status) }}</span
                        >
                    </button>
                </div>
            </section>

            <aside
                class="min-w-0 divide-y divide-slate-200/70 lg:sticky lg:top-0 lg:self-start"
            >
                <section class="pb-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Lease') }}
                    </h2>
                    <dl v-if="lease" class="space-y-2 text-[12.5px]">
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Billing cycle') }}
                            </dt>
                            <dd class="font-medium">
                                {{ $t(lease.billingCycle) }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Start') }}</dt>
                            <dd class="font-medium tabular-nums">
                                {{ formatStart(lease.startDate, lease.startUnknown) }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('End') }}</dt>
                            <dd class="font-medium tabular-nums">
                                {{ formatDate(lease.endDate) }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Security deposit') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ formatFCFA(lease.securityDeposit) }}
                            </dd>
                        </div>
                        <div class="pt-1">
                            <div
                                class="h-1.5 overflow-hidden rounded-full bg-slate-200/70"
                            >
                                <div
                                    class="h-full rounded-full bg-[#5856D6]"
                                    :style="{
                                        width: leaseProgress(lease) + '%',
                                    }"
                                />
                            </div>
                        </div>
                    </dl>
                    <p v-else class="text-[12.5px] text-slate-400">—</p>
                </section>
                <section class="pt-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Latest receipts') }}
                    </h2>
                    <p
                        v-if="!receipts.length"
                        class="text-[12.5px] text-slate-400"
                    >
                        {{ $t('None.') }}
                    </p>
                    <div v-else class="divide-y divide-slate-200/70">
                        <div
                            v-for="r in receipts.slice(0, 4)"
                            :key="r.id"
                            class="flex items-start justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
                        >
                            <div class="min-w-0">
                                <p
                                    class="truncate text-[12.5px] font-medium text-slate-800"
                                >
                                    {{ r.receiptNumber }}
                                </p>
                                <p class="mt-0.5 text-[11px] text-slate-400">
                                    {{ formatDate(r.paidAt) }}
                                </p>
                            </div>
                            <span
                                class="shrink-0 text-[11px] font-medium text-emerald-600 tabular-nums"
                                >+ {{ formatFCFA(r.amountPaid) }}</span
                            >
                        </div>
                    </div>
                </section>
            </aside>
        </div>
    </div>
</template>
