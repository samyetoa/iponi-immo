<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import {
    Check,
    ChevronRight,
    Eye,
    EyeOff,
    FileText,
    TriangleAlert,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import MArea from '../MArea.vue';
import MPage from '../MPage.vue';
import { openSheet, push, selectTab } from '../nav';
import { compactFCFA, monthlySeries } from '../ui';
import { reports } from '../../shopLogs';
import { TODAY, daysBetween, formatDate } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

const {
    currentTenant,
    tenantShops,
    tenantLeases,
    tenantInvoices,
    tenantReceipts,
    tenantBalanceOwed,
    tenantNextUnpaidInvoice: next,
} = useBoutikFlowStore();
const openIssues = computed(() =>
    reports.filter(
        (r) =>
            tenantShops.value.some((x) => x.id === r.shopId) &&
            r.status !== 'Resolved',
    ),
);
const firstLease = computed(
    () =>
        [...tenantLeases.value].sort((a, b) =>
            a.endDate.localeCompare(b.endDate),
        )[0],
);

const hidden = ref(false);
const first = computed(() => currentTenant.value.contactName.split(' ')[0]);
const hour = new Date().getHours();
const greeting = computed(() =>
    trans(hour < 12 ? 'Good morning, :a' : hour < 18 ? 'Good afternoon, :a' : 'Good evening, :a', { a: first.value ?? '' }),
);

const open = computed(() =>
    tenantInvoices.value.filter((i) => i.amountDue > i.amountPaid),
);
const totalBilled = computed(() =>
    tenantInvoices.value.reduce((a, i) => a + i.amountDue, 0),
);
const totalPaid = computed(() =>
    tenantReceipts.value.reduce((a, r) => a + r.amountPaid, 0),
);
const paidPct = computed(() =>
    totalBilled.value
        ? Math.min(100, Math.round((totalPaid.value / totalBilled.value) * 100))
        : 100,
);
const monthlyRent = computed(() =>
    tenantShops.value.reduce((a, s) => a + s.monthlyRent, 0),
);
const countdown = computed(() =>
    next.value ? daysBetween(TODAY, next.value.dueDate) : null,
);
const countdownText = computed(() =>
    countdown.value === null
        ? '—'
        : countdown.value < 0
          ? trans(':ad late', { a: String(-countdown.value) })
          : trans(':a days', { a: String(countdown.value) }),
);

// Same four tiles as the desktop tenant dashboard.
const tiles = computed(() => [
    {
        label: 'Next rent due',
        value: countdownText.value,
        note: next.value ? formatDate(next.value.dueDate) : 'Nothing pending',
        tone:
            countdown.value !== null && countdown.value < 0
                ? 'text-[#ef4444]'
                : '',
        go: () => selectTab('invoices'),
    },
    {
        label: 'Active shops',
        value: String(tenantShops.value.length),
        note: 'tap to open',
        go: () => selectTab('shops'),
    },
    {
        label: 'Monthly rent',
        value: compactFCFA(monthlyRent.value),
        note: 'all shops',
        go: () => selectTab('shops'),
    },
    {
        label: 'Paid to date',
        value: compactFCFA(totalPaid.value),
        note: trans(':a receipts', { a: String(tenantReceipts.value.length) }),
        go: () => selectTab('receipts'),
    },
]);

const series = computed(() =>
    monthlySeries({
        receipts: tenantReceipts.value,
        invoices: tenantInvoices.value,
    }),
);
const range = ref(6);
const shown = computed(() => ({
    labels: series.value.labels.slice(-range.value),
    collected: series.value.collected.slice(-range.value),
    billed: series.value.billed.slice(-range.value),
}));
const shownTotal = computed(() =>
    shown.value.collected.reduce((a, b) => a + b, 0),
);

const METHOD_COLOR: Record<string, string> = {
    Cash: '#34C759',
    'Mobile Money': '#FF9500',
    'Bank Transfer': '#0071E3',
};
const tone = (i: (typeof tenantInvoices.value)[number]) =>
    i.amountPaid >= i.amountDue
        ? '#16a34a'
        : i.status === 'Overdue'
          ? '#ef4444'
          : i.amountPaid > 0
            ? '#f59e0b'
            : '#0ea5e9';
const card =
    'rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
const title = 'text-[16px] leading-6 font-bold';
</script>

<template>
    <MPage :title="$t('Home')" bleed>
        <div class="flex flex-col gap-3 px-4 pb-4">
            <!-- Hero: brand-blue gradient fading to white, same as the manager home -->
            <section
                class="-mx-4 bg-[linear-gradient(180deg,#0071e3_0%,#1f86ee_32%,#8cc2f6_62%,#f5f5f7_92%)] px-5 pb-5"
                style="padding-top: calc(var(--safe-top) + 64px)"
            >
                <div class="flex items-center justify-between gap-3 text-white">
                    <p class="min-w-0 truncate text-[15px] font-semibold">
                        {{ greeting }} 👋
                    </p>
                    <span
                        class="inline-flex h-9 max-w-[55%] shrink-0 items-center truncate rounded-full bg-white/20 px-3 text-[13px] font-medium"
                        >{{ currentTenant.contactName }}</span
                    >
                </div>

                <p class="mt-5 text-[13px] text-white/80">
                    {{
                        tenantBalanceOwed === 0
                            ? $t("You're all settled")
                            : $t('Balance owed')
                    }}
                </p>
                <div class="flex items-center gap-2 text-white">
                    <button
                        class="text-left text-[34px] leading-10 font-bold tracking-tight tabular-nums"
                        @click="selectTab('invoices')"
                    >
                        {{ hidden ? '••••••' : formatFCFA(tenantBalanceOwed) }}
                    </button>
                    <button
                        class="grid size-8 place-items-center rounded-full active:bg-white/20"
                        :aria-label="
                            hidden ? $t('Show amounts') : $t('Hide amounts')
                        "
                        @click="hidden = !hidden"
                    >
                        <component
                            :is="hidden ? EyeOff : Eye"
                            :size="18"
                            class="text-white/80"
                        />
                    </button>
                </div>
                <p class="mt-0.5 text-[12.5px] text-white/85 tabular-nums">
                    {{ paidPct }}% {{ $t('of') }}
                    {{ hidden ? '••••' : formatFCFA(totalBilled) }}
                    {{ $t('paid') }}
                </p>

                <div
                    class="mt-5 h-2 overflow-hidden rounded-full bg-[#0071e3]/15"
                >
                    <div
                        class="h-full rounded-full bg-[#0071e3]"
                        :style="{ width: paidPct + '%' }"
                    />
                </div>
                <p class="mt-2 text-[13px] leading-5 text-[#525252]">
                    {{
                        next
                            ? $t(next.status === 'Overdue' ? 'Overdue since :a · Shop :b' : 'Next due :a · Shop :b', { a: formatDate(next.dueDate), b: next.shopCode })
                            : $t('Thank you — nothing pending.')
                    }}
                </p>
            </section>

            <!-- KPI tiles -->
            <div
                class="-mx-4 flex snap-x snap-mandatory scroll-px-4 [scrollbar-width:none] gap-2.5 overflow-x-auto px-4 pb-1 [&::-webkit-scrollbar]:hidden"
            >
                <button
                    v-for="t in tiles"
                    :key="t.label"
                    class="m-ripple w-[calc((100%-0.625rem)/2)] shrink-0 snap-start rounded-2xl border border-black/10 p-3.5 text-left active:bg-black/[.04]"
                    @click="t.go()"
                >
                    <p class="text-[12.5px] text-[#737373]">
                        {{ $t(t.label) }}
                    </p>
                    <p
                        class="mt-0.5 text-[20px] leading-7 font-bold tabular-nums"
                        :class="t.tone"
                    >
                        {{ $tr(t.value) }}
                    </p>
                    <p class="text-[12px] text-[#737373]">{{ $t(t.note) }}</p>
                </button>
            </div>

            <!-- Billed vs paid -->
            <div :class="card" class="p-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p :class="title">{{ $t('Invoices & payments') }}</p>
                        <p class="mt-0.5 text-[12.5px] text-[#737373]">
                            <b
                                class="font-semibold text-[#171717] tabular-nums"
                                >{{ formatFCFA(shownTotal) }}</b
                            >
                            {{
                                $t('paid in the last :a months', {
                                    a: String(range),
                                })
                            }}
                        </p>
                    </div>
                    <div
                        class="inline-flex shrink-0 rounded-xl bg-[#f0f0f2] p-0.5"
                        role="group"
                    >
                        <button
                            v-for="m in [3, 6, 12]"
                            :key="m"
                            :aria-pressed="range === m"
                            class="min-h-8 rounded-lg px-2.5 text-[12.5px] font-medium transition"
                            :class="
                                range === m
                                    ? 'bg-white text-[#171717] shadow-sm'
                                    : 'text-[#737373]'
                            "
                            @click="range = m"
                        >
                            {{ $tr(m) }}M
                        </button>
                    </div>
                </div>
                <div class="mt-3">
                    <MArea
                        :key="range"
                        :collected="shown.collected"
                        :billed="shown.billed"
                        :height="140"
                    />
                </div>
                <div
                    class="mt-2 flex justify-between text-[11px] font-medium text-[#737373]"
                >
                    <span
                        v-for="(l, i) in shown.labels"
                        :key="i"
                        :class="range > 6 && i % 2 ? 'opacity-0' : ''"
                        >{{ $tr(l) }}</span
                    >
                </div>
                <div class="mt-2 flex gap-4 text-[12px] text-[#525252]">
                    <span class="flex items-center gap-1.5"
                        ><i class="size-2 rounded-full bg-[#0071e3]" />{{
                            $t('Paid')
                        }}</span
                    >
                    <span class="flex items-center gap-1.5"
                        ><i
                            class="h-0 w-4 border-t-2 border-dashed border-[#f97316]"
                        />{{ $t('Billed') }}</span
                    >
                </div>
            </div>

            <!-- Heads-up: issues and lease -->
            <div class="grid grid-cols-2 gap-2.5">
                <button
                    :class="card"
                    class="m-ripple flex flex-col items-start gap-2 p-3.5 text-left"
                    @click="push('TIssues')"
                >
                    <span
                        class="grid size-9 place-items-center rounded-xl"
                        :class="
                            openIssues.length
                                ? 'bg-[#fee2e2] text-[#ef4444]'
                                : 'bg-[#dcfce7] text-[#16a34a]'
                        "
                        ><TriangleAlert :size="19"
                    /></span>
                    <span
                        ><b class="block text-[18px] leading-6 tabular-nums">{{
                            openIssues.length
                        }}</b
                        ><span class="text-[12.5px] text-[#737373]">{{
                            $t('Open shop issues')
                        }}</span></span
                    >
                </button>
                <button
                    :class="card"
                    class="m-ripple flex flex-col items-start gap-2 p-3.5 text-left"
                    @click="push('TSubscriptions')"
                >
                    <span
                        class="grid size-9 place-items-center rounded-xl bg-[#0071e3]/10 text-[#0071e3]"
                        ><FileText :size="19"
                    /></span>
                    <span
                        ><b class="block text-[18px] leading-6">{{
                            firstLease ? formatDate(firstLease.endDate) : '—'
                        }}</b
                        ><span class="text-[12.5px] text-[#737373]">{{
                            $t('First lease ends')
                        }}</span></span
                    >
                </button>
            </div>

            <!-- Recent invoices -->
            <div :class="card" class="overflow-hidden">
                <div class="flex items-center justify-between px-4 pt-3.5 pb-2">
                    <div>
                        <p :class="title" class="flex items-center gap-2">
                            {{ $t('Recent invoices')
                            }}<span
                                v-if="open.length"
                                class="rounded-full bg-[#fee2e2] px-2 text-[11px] leading-5 font-semibold text-[#ef4444] tabular-nums"
                                >{{ open.length }}</span
                            >
                        </p>
                        <p class="text-[12.5px] text-[#737373]">
                            {{ $t('Your latest bills') }}
                        </p>
                    </div>
                    <button
                        class="flex shrink-0 items-center text-[13px] font-semibold text-[#0071e3]"
                        @click="selectTab('invoices')"
                    >
                        {{ $t('See all') }}<ChevronRight :size="16" />
                    </button>
                </div>
                <div v-if="tenantInvoices.length" class="space-y-2 px-3 pb-3">
                    <button
                        v-for="i in tenantInvoices.slice(0, 4)"
                        :key="i.id"
                        class="m-ripple flex w-full items-center gap-3 rounded-xl bg-[#f7f7f9] px-3 py-2.5 text-left active:bg-black/[.05]"
                        @click="
                            push('MInvoiceDetail', {
                                id: i.id,
                                tenantView: true,
                            })
                        "
                    >
                        <span class="min-w-0 flex-1"
                            ><span
                                class="block truncate text-[14.5px] leading-5 font-bold tabular-nums"
                                >{{ i.invoiceNumber }}</span
                            ><span
                                class="block truncate text-[12px] text-[#737373]"
                                >{{ $tr(i.periodLabel) }} ·
                                {{ formatDate(i.dueDate) }}</span
                            ></span
                        >
                        <b
                            class="shrink-0 text-[14.5px] tabular-nums"
                            :style="{ color: tone(i) }"
                            >{{
                                compactFCFA(
                                    i.amountDue - i.amountPaid > 0
                                        ? i.amountDue - i.amountPaid
                                        : i.amountDue,
                                )
                            }}</b
                        >
                    </button>
                </div>
                <div
                    v-else
                    class="flex flex-col items-center border-t border-[#f0f0f2] py-8 text-center"
                >
                    <span
                        class="grid size-10 place-items-center rounded-full bg-[#dcfce7] text-[#16a34a]"
                        ><Check :size="20"
                    /></span>
                    <p class="mt-2 text-[14.5px] font-bold">
                        {{ $t('No invoices yet.') }}
                    </p>
                </div>
            </div>

            <!-- Latest receipts -->
            <div :class="card" class="overflow-hidden">
                <div class="flex items-center justify-between px-4 pt-3.5 pb-2">
                    <div>
                        <p :class="title">{{ $t('Latest receipts') }}</p>
                        <p class="text-[12.5px] text-[#737373]">
                            {{ $t('Proof of payment') }}
                        </p>
                    </div>
                    <button
                        class="flex shrink-0 items-center text-[13px] font-semibold text-[#0071e3]"
                        @click="selectTab('receipts')"
                    >
                        {{ $t('Vault') }}<ChevronRight :size="16" />
                    </button>
                </div>
                <div v-if="tenantReceipts.length" class="space-y-2 px-3 pb-3">
                    <button
                        v-for="r in tenantReceipts.slice(0, 4)"
                        :key="r.id"
                        class="m-ripple flex w-full items-center gap-3 rounded-xl bg-[#f7f7f9] px-3 py-2.5 text-left active:bg-black/[.05]"
                        @click="push('MReceiptDetail', { id: r.id })"
                    >
                        <span class="min-w-0 flex-1"
                            ><span
                                class="block truncate text-[14.5px] leading-5 font-bold tabular-nums"
                                >{{ r.receiptNumber }}</span
                            ><span
                                class="block truncate text-[12px] text-[#737373]"
                                >{{ $t(r.paymentMethod) }} ·
                                {{ formatDate(r.paidAt) }}</span
                            ></span
                        >
                        <b
                            class="shrink-0 text-[14.5px] text-[#65a30d] tabular-nums"
                            >+ {{ compactFCFA(r.amountPaid) }}</b
                        >
                    </button>
                </div>
                <p
                    v-else
                    class="border-t border-[#f0f0f2] px-4 py-6 text-center text-[13px] text-[#737373]"
                >
                    {{ $t('Receipts are issued after each payment.') }}
                </p>
            </div>
        </div>
    </MPage>
</template>
