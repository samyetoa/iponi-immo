<script setup lang="ts">
import { ChevronRight, Eye } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    btnGhost,
    card,
    daysBetween,
    formatDate, formatStart,
    invoiceBadge,
    leaseProgress,
    TODAY,
} from './shared';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const props = defineProps<{ leaseId: string }>();
const emit = defineEmits<{
    (e: 'back'): void;
    (e: 'open-shop', id: string): void;
}>();
const { tenantLeases, tenantInvoices, tenantReceipts, openReceiptModal } =
    useBoutikFlowStore();

const lease = computed(
    () => tenantLeases.value.find((l) => l.id === props.leaseId) ?? null,
);
const invoices = computed(() =>
    tenantInvoices.value
        .filter((i) => i.shopId === lease.value?.shopId)
        .sort((a, b) => b.dueDate.localeCompare(a.dueDate)),
);
const receipts = computed(() =>
    tenantReceipts.value
        .filter((r) => r.shopCode === lease.value?.shopCode)
        .sort((a, b) => b.paidAt.localeCompare(a.paidAt)),
);
const owed = computed(() =>
    invoices.value.reduce(
        (a, i) => a + Math.max(0, i.amountDue - i.amountPaid),
        0,
    ),
);
const paid = computed(() =>
    receipts.value.reduce((a, r) => a + r.amountPaid, 0),
);
const daysLeft = computed(() =>
    lease.value ? daysBetween(TODAY, lease.value.endDate) : 0,
);
const tab = ref<'terms' | 'invoices' | 'receipts'>('terms');
const TABS = [
    ['terms', 'Terms'],
    ['invoices', 'Invoices'],
    ['receipts', 'Receipts'],
] as const;
const count = (k: string) =>
    k === 'invoices'
        ? invoices.value.length
        : k === 'receipts'
          ? receipts.value.length
          : null;
const EYEBROW =
    'text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase';
</script>

<template>
    <div v-if="lease" class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav class="flex min-w-0 items-center gap-2 text-[15px]">
                <button
                    class="text-slate-500 transition hover:text-slate-900"
                    @click="emit('back')"
                >
                    {{ $t('My subscriptions') }}
                </button>
                <ChevronRight class="h-4 w-4 shrink-0 text-slate-300" />
                <span class="font-semibold text-slate-900">{{
                    $t('Shop :a', { a: String(lease.shopCode) })
                }}</span>
            </nav>
        </div>

        <section class="pt-1">
            <div class="flex flex-wrap items-center gap-2">
                <h1
                    class="text-[24px] leading-tight font-semibold tracking-[-0.02em] text-slate-900"
                >
                    {{
                        $t('Subscription · Shop :a', {
                            a: String(lease.shopCode),
                        })
                    }}
                </h1>
                <span
                    class="inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-medium"
                    :class="
                        lease.status === 'Active'
                            ? 'bg-emerald-50 text-emerald-700'
                            : 'bg-amber-50 text-amber-800'
                    "
                    ><i
                        class="h-1.5 w-1.5 rounded-full"
                        :class="
                            lease.status === 'Active'
                                ? 'bg-emerald-500'
                                : 'bg-[#FF9500]'
                        "
                    />{{ $t(lease.status) }}</span
                >
            </div>
            <p class="mt-1.5 text-[13px] text-slate-500">
                {{ lease.complexName }} · {{ $t(lease.billingCycle) }} ·
                {{ formatStart(lease.startDate, lease.startUnknown) }} →
                {{ formatDate(lease.endDate) }}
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
                    {{ formatFCFA(lease.monthlyRent) }}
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
                <dt :class="EYEBROW">{{ $t('Total paid') }}</dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                >
                    {{ formatFCFA(paid) }}
                </dd>
            </div>
            <div
                class="border-t border-l border-slate-200/70 px-6 py-4 lg:border-t-0"
            >
                <dt :class="EYEBROW">{{ $t('Lease ends') }}</dt>
                <dd
                    class="mt-1.5 text-[15px] leading-[22px] font-semibold"
                    :class="daysLeft < 60 ? 'text-amber-600' : 'text-slate-900'"
                >
                    {{ formatDate(lease.endDate)
                    }}<span
                        class="block text-[11px] font-normal text-slate-400"
                        >{{
                            daysLeft < 0
                                ? $t(':a days ago', { a: String(-daysLeft) })
                                : $t(':a days left', { a: String(daysLeft) })
                        }}</span
                    >
                </dd>
            </div>
        </dl>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_310px]">
            <section :class="card" class="min-w-0 self-start overflow-hidden">
                <div
                    role="tablist"
                    class="flex items-center gap-1 border-b border-slate-100 px-3.5"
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
                <div v-if="tab === 'terms'" class="p-6">
                    <div class="mb-5">
                        <h2 class="text-[15px] font-semibold text-slate-900">
                            {{ $t('Lease terms') }}
                        </h2>
                        <p class="mt-0.5 text-[12.5px] text-slate-500">
                            {{
                                $t(
                                    'What you agreed with the administration for this shop.',
                                )
                            }}
                        </p>
                    </div>
                    <dl
                        class="grid grid-cols-1 gap-x-10 gap-y-3 text-sm sm:grid-cols-2"
                    >
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Billing cycle') }}
                            </dt>
                            <dd class="font-medium">
                                {{ $t(lease.billingCycle) }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Monthly rent') }}
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ formatFCFA(lease.monthlyRent) }}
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
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Zone') }}</dt>
                            <dd class="font-medium">{{ lease.complexName }}</dd>
                        </div>
                    </dl>
                    <div class="mt-6">
                        <div
                            class="h-2 overflow-hidden rounded-full bg-slate-200/70"
                        >
                            <div
                                class="h-full rounded-full bg-[#5856D6]"
                                :style="{ width: leaseProgress(lease) + '%' }"
                            />
                        </div>
                        <p class="mt-1.5 text-[11px] text-slate-400">
                            {{
                                $t(':a% of the term elapsed', {
                                    a: String(leaseProgress(lease)),
                                })
                            }}
                        </p>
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
                <div v-else class="divide-y divide-slate-100">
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
            </section>

            <aside
                class="min-w-0 divide-y divide-slate-200/70 lg:sticky lg:top-0 lg:self-start"
            >
                <section class="pb-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Shop') }}
                    </h2>
                    <p class="text-[14px] font-semibold text-slate-900">
                        {{ $t('Shop :a', { a: String(lease.shopCode) }) }}
                    </p>
                    <p class="mt-0.5 text-[12.5px] text-slate-500">
                        {{ lease.complexName }}
                    </p>
                    <button
                        :class="btnGhost"
                        class="mt-3 !rounded-xl"
                        @click="emit('open-shop', lease.shopId)"
                    >
                        {{ $t('Open shop') }}
                    </button>
                </section>
                <section class="pt-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Latest invoices') }}
                    </h2>
                    <p
                        v-if="!invoices.length"
                        class="text-[12.5px] text-slate-400"
                    >
                        {{ $t('None.') }}
                    </p>
                    <div v-else class="divide-y divide-slate-200/70">
                        <div
                            v-for="i in invoices.slice(0, 4)"
                            :key="i.id"
                            class="flex items-start justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
                        >
                            <div class="min-w-0">
                                <p
                                    class="truncate text-[12.5px] font-medium text-slate-800"
                                >
                                    {{ i.invoiceNumber }}
                                </p>
                                <p class="mt-0.5 text-[11px] text-slate-400">
                                    {{ $t(i.status) }}
                                </p>
                            </div>
                            <span
                                class="shrink-0 text-[11px] font-medium text-slate-500 tabular-nums"
                                >{{ formatFCFA(i.amountDue) }}</span
                            >
                        </div>
                    </div>
                </section>
            </aside>
        </div>
    </div>
</template>
