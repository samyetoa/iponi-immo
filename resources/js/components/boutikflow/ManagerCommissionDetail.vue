<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { router } from '@inertiajs/vue3';
import { Banknote, ChevronRight, LoaderCircle, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    STATUS_DOT,
    STATUS_LABEL,
    STATUS_PILL,
    monthLabel,
    type CommissionLease,
    type CommissionMonth,
    type CommissionPaymentRow,
    type CommissionZone,
} from './commissionTypes';
import { btnGhost, btnPrimary, card, formatDate, formatStart, inputCls, labelCls } from './shared';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import SlideOver from './SlideOver.vue';
import PaginationComponent from './PaginationComponent.vue';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const props = defineProps<{
    summary: CommissionMonth;
    leaseRows: CommissionLease[];
    zoneTotals: CommissionZone[];
    payments: CommissionPaymentRow[];
}>();

const EYEBROW =
    'text-[11px] font-medium uppercase tracking-[0.08em] text-slate-400';
const RAIL = 'text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase';

const TABS = computed(() => [
    ['leases', 'Leases', props.leaseRows.length],
    ['zones', 'By zone', props.zoneTotals.length],
] as const);
const tab = ref<'leases' | 'zones'>('leases');
const search = ref('');
const rows = computed(() => {
    const q = search.value.trim().toLowerCase();
    return props.leaseRows.filter(
        (r) =>
            !q || `${r.shop} ${r.tenant} ${r.zone}`.toLowerCase().includes(q),
    );
});

const PAGE = 8;
const page = ref(1);
const pages = computed(() => Math.max(1, Math.ceil(rows.value.length / PAGE)));
const shown = computed(() =>
    rows.value.slice((page.value - 1) * PAGE, page.value * PAGE),
);
watch([search, tab], () => (page.value = 1));

const expanded = ref(new Set<number>());
const toggle = (id: number) => {
    const n = new Set(expanded.value);
    n.has(id) ? n.delete(id) : n.add(id);
    expanded.value = n;
};
watch(page, () => (expanded.value = new Set()));
const monthsBetween = (a: string, b: string) =>
    (Number(b.slice(0, 4)) - Number(a.slice(0, 4))) * 12 +
    Number(b.slice(5, 7)) -
    Number(a.slice(5, 7)) +
    1;
const nth = (r: CommissionLease) =>
    monthsBetween(r.start, `${props.summary.month}-01`);

const canPay = computed(
    () => props.summary.closed && props.summary.balance > 0,
);
const payOpen = ref(false);
const amount = ref<number | null>(null);
const payError = ref('');
const processing = ref(false);
const { pushToast } = useBoutikFlowStore();
const openPay = () => {
    amount.value = props.summary.balance;
    payError.value = '';
    payOpen.value = true;
};
const submitPay = () => {
    const a = Number(amount.value);
    if (!Number.isInteger(a) || a < 1 || a > props.summary.balance) {
        payError.value = trans('Enter an amount between 1 and :a.', { a: String(props.summary.balance) });
        return;
    }
    if (processing.value) return;
    processing.value = true;
    payError.value = '';
    router.post(
        `/commissions/${props.summary.month}/pay`,
        { amount: a },
        {
            preserveScroll: true,
            onSuccess: () => {
                payOpen.value = false;
                pushToast('Commission payment recorded', `${formatFCFA(a)} · ${monthLabel(props.summary.month)}`, 'emerald');
            },
            onError: (e) => {
                payError.value = Object.values(e)[0] as string;
                pushToast('Payment not recorded', payError.value, 'amber');
            },
            onFinish: () => (processing.value = false),
        },
    );
};
const progress = computed(() =>
    props.summary.commission
        ? Math.min(100, Math.round((props.summary.paid / props.summary.commission) * 100))
        : 0,
);
</script>

<template>
    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav class="flex min-w-0 items-center gap-2 text-[15px]">
                <button
                    class="text-slate-500 transition hover:text-slate-900"
                    @click="router.visit('/commissions')"
                >
                    {{ $t('Commissions') }}
                </button>
                <ChevronRight class="h-4 w-4 shrink-0 text-slate-300" />
                <span class="truncate font-semibold text-slate-900">{{
                    monthLabel(summary.month)
                }}</span>
            </nav>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="router.visit('/commissions')"
                >
                    {{ $t('All months') }}
                </button>
                <button
                    v-if="canPay"
                    :class="btnPrimary"
                    class="!rounded-xl"
                    @click="openPay"
                >
                    <Banknote class="h-4 w-4" />{{ $t('Record payment') }}
                </button>
            </div>
        </div>

        <!-- Hero -->
        <section class="flex flex-wrap items-center gap-5 pt-1">
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1
                        class="text-[24px] leading-tight font-semibold tracking-[-0.02em] text-slate-900"
                    >
                        {{ $t('Commission for :a', { a: monthLabel(summary.month) }) }}
                    </h1>
                    <span
                        class="inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-medium"
                        :class="STATUS_PILL[summary.status]"
                        ><i class="h-1.5 w-1.5 rounded-full" :class="STATUS_DOT[summary.status]" />{{ $t(STATUS_LABEL[summary.status]) }}</span
                    >
                </div>
                <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-slate-500">
                    <span class="font-medium text-slate-700">{{
                        $t(':a leases', { a: String(summary.leases) })
                    }}</span>
                    <span>{{ $t('Calculated on the rent agreed at lease creation, paid or not') }}</span>
                    <span v-if="summary.paidAt">{{
                        $t('Last payment :a', { a: String(formatDate(summary.paidAt)) })
                    }}</span>
                </p>
            </div>
        </section>

        <!-- Key facts strip -->
        <dl class="grid grid-cols-2 border-y border-slate-200/70 lg:grid-cols-4">
            <div class="py-4 pr-6">
                <dt :class="EYEBROW">{{ $t('Commission') }}</dt>
                <dd class="mt-1.5 text-[22px] leading-none font-semibold text-bf-accent tabular-nums">
                    {{ formatFCFA(summary.commission) }}
                </dd>
            </div>
            <div class="border-l border-slate-200/70 px-6 py-4">
                <dt :class="EYEBROW">{{ $t('Total rents') }}</dt>
                <dd class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums">
                    {{ formatFCFA(summary.rentTotal) }}
                </dd>
            </div>
            <div class="border-t border-slate-200/70 py-4 pr-6 lg:border-t-0 lg:border-l lg:px-6">
                <dt :class="EYEBROW">{{ $t('Rate') }}</dt>
                <dd class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums">
                    {{ summary.rate }}%
                </dd>
            </div>
            <div class="border-t border-l border-slate-200/70 px-6 py-4 lg:border-t-0">
                <dt :class="EYEBROW">{{ $t('Balance') }}</dt>
                <dd class="mt-1.5 text-[22px] leading-none font-semibold tabular-nums" :class="summary.balance ? 'text-rose-600' : 'text-emerald-600'">
                    {{ formatFCFA(summary.balance) }}
                </dd>
            </div>
        </dl>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_310px]">
            <!-- LEFT: tabbed card -->
            <section :class="card" class="min-w-0 self-start overflow-hidden">
                <div role="tablist" class="flex items-center gap-1 border-b border-slate-100 px-3.5">
                    <button
                        v-for="t in TABS"
                        :key="t[0]"
                        role="tab"
                        class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                        :class="tab === t[0] ? 'text-slate-900' : 'text-slate-500 hover:text-slate-800'"
                        @click="tab = t[0]"
                    >
                        {{ $t(t[1]) }}<span class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums">{{ $tr(t[2]) }}</span>
                        <span v-if="tab === t[0]" class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent" />
                    </button>
                </div>

                <div v-if="tab === 'leases'">
                    <div class="border-b border-slate-100 px-6 py-4">
                        <div class="relative w-64">
                            <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <input v-model="search" :class="inputCls" class="!h-9 !pl-9" :placeholder="$t('Search shop or tenant…')" />
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase">
                                <tr>
                                    <th class="p-3.5 pl-6 text-left">{{ $t('Shop') }}</th>
                                    <th class="p-3.5 text-left">{{ $t('Tenant') }}</th>
                                    <th class="p-3.5 text-right">{{ $t('Agreed rent') }}</th>
                                    <th class="p-3.5 text-right">{{ $t('Rate') }}</th>
                                    <th class="p-3.5 pr-6 text-right">{{ $t('Commission') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template v-for="r in shown" :key="r.id">
                                <tr class="cursor-pointer transition" :class="expanded.has(r.id) ? 'bg-slate-50' : 'hover:bg-slate-50/70'" @click="toggle(r.id)">
                                    <td class="p-3.5 pl-6">
                                        <span class="rounded-lg bg-slate-100 px-2 py-0.5 text-xs font-semibold tabular-nums">{{ r.shop }}</span>
                                    </td>
                                    <td class="p-3.5">
                                        <div class="flex items-center gap-2.5">
                                            <AvatarInitialsComponent :name="r.tenant" size="sm" variant="soft" />
                                            <span class="text-slate-700">{{ r.tenant }}</span>
                                        </div>
                                    </td>
                                    <td class="p-3.5 text-right text-slate-600 tabular-nums">{{ formatFCFA(r.rent) }}</td>
                                    <td class="p-3.5 text-right">
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700 tabular-nums">{{ r.rate }}%</span>
                                        <span v-if="r.zoneOverride" class="mt-0.5 block text-[10.5px] text-slate-400">{{ $t('zone rate') }}</span>
                                    </td>
                                    <td class="p-3.5 pr-6 text-right font-semibold tabular-nums">{{ formatFCFA(r.commission) }}</td>
                                </tr>
                                <Transition name="bf-unfold" :duration="{ enter: 380, leave: 200 }">
                                    <tr v-if="expanded.has(r.id)">
                                        <td colspan="5" class="border-t border-slate-100 bg-slate-50 p-0">
                                            <div class="bf-unfold-grid">
                                                <div class="bf-unfold-inner">
                                                    <div class="px-6 pt-5 pb-6">
                                                        <p class="mb-4 text-[13px] text-slate-500">
                                                            <span class="font-medium text-slate-900">{{ $t('Shop :a', { a: String(r.shop) }) }}</span>
                                                            · {{ r.tenant }} · {{ r.zone }}
                                                        </p>
                                                        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                                                            <div class="rounded-xl border border-slate-100 bg-white p-4">
                                                                <p class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase">{{ $t('Calculation') }}</p>
                                                                <p class="text-[12.5px] text-slate-500 tabular-nums">{{ formatFCFA(r.rent) }} × {{ r.rate }}%</p>
                                                                <p class="mt-1 text-[22px] leading-none font-semibold text-bf-accent tabular-nums">{{ formatFCFA(r.commission) }}</p>
                                                                <p class="mt-2 text-[11.5px] text-slate-400">{{ r.zoneOverride ? $t('Rate set for the zone') : $t('Default rate') }}</p>
                                                            </div>
                                                            <div class="rounded-xl border border-slate-100 bg-white p-4">
                                                                <p class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase">{{ $t('Contract') }}</p>
                                                                <dl class="space-y-2 text-[12.5px]">
                                                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $t('Zone') }}</dt><dd class="truncate font-medium">{{ r.zone }}</dd></div>
                                                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $t('Starts') }}</dt><dd class="font-medium tabular-nums">{{ formatStart(r.start, r.startUnknown) }}</dd></div>
                                                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $t('Ends') }}</dt><dd class="font-medium tabular-nums">{{ formatDate(r.end) }}</dd></div>
                                                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $t('Length') }}</dt><dd class="font-medium tabular-nums">{{ r.startUnknown ? '—' : $t(':a months', { a: String(monthsBetween(r.start, r.end)) }) }}</dd></div>
                                                                </dl>
                                                            </div>
                                                            <div class="rounded-xl border border-slate-100 bg-white p-4">
                                                                <p class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase">{{ $t('This month') }}</p>
                                                                <dl class="space-y-2 text-[12.5px]">
                                                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $t('Month of contract') }}</dt><dd class="font-medium tabular-nums">{{ r.startUnknown ? '—' : `${nth(r)} / ${monthsBetween(r.start, r.end)}` }}</dd></div>
                                                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $t('Status') }}</dt><dd class="font-medium">{{ $t(r.status) }}</dd></div>
                                                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $t('Agreed rent') }}</dt><dd class="font-medium tabular-nums">{{ formatFCFA(r.rent) }}</dd></div>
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
                                    <td colspan="5" class="px-6 py-14 text-center text-slate-400">{{ $t('No lease matches.') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <PaginationComponent
                        :current-page="page"
                        :total-pages="pages"
                        :total-items="rows.length"
                        :items-per-page="PAGE"
                        @change-page="page = $event"
                    />
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th class="p-3.5 pl-6 text-left">{{ $t('Zone') }}</th>
                                <th class="p-3.5 text-right">{{ $t('Leases') }}</th>
                                <th class="p-3.5 text-right">{{ $t('Total rents') }}</th>
                                <th class="p-3.5 text-right">{{ $t('Rate') }}</th>
                                <th class="p-3.5 pr-6 text-right">{{ $t('Commission') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="z in zoneTotals" :key="z.zone">
                                <td class="p-3.5 pl-6">
                                    <div class="flex items-center gap-2.5">
                                        <AvatarInitialsComponent :name="z.zone" size="sm" variant="soft" class="!bg-slate-100 !text-slate-600" />
                                        <span class="font-medium text-slate-900">{{ z.zone }}</span>
                                    </div>
                                </td>
                                <td class="p-3.5 text-right tabular-nums">{{ z.leases }}</td>
                                <td class="p-3.5 text-right tabular-nums">{{ formatFCFA(z.rent) }}</td>
                                <td class="p-3.5 text-right tabular-nums">{{ z.rate }}%</td>
                                <td class="p-3.5 pr-6 text-right font-semibold text-bf-accent tabular-nums">{{ formatFCFA(z.commission) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- RIGHT: open sections -->
            <aside class="min-w-0 divide-y divide-slate-200/70 lg:sticky lg:top-0 lg:self-start">
                <section class="pb-5">
                    <h2 :class="RAIL" class="mb-3">{{ $t('Payment') }}</h2>
                    <dl class="space-y-2 text-[13px]">
                        <div class="flex justify-between gap-3">
                            <dt class="text-slate-500">{{ $t('Status') }}</dt>
                            <dd class="font-medium text-slate-900">{{ $t(STATUS_LABEL[summary.status]) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-slate-500">{{ $t('Commission') }}</dt>
                            <dd class="font-medium text-slate-900 tabular-nums">{{ formatFCFA(summary.commission) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-slate-500">{{ $t('Paid') }}</dt>
                            <dd class="font-medium text-emerald-600 tabular-nums">{{ formatFCFA(summary.paid) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-slate-500">{{ $t('Balance') }}</dt>
                            <dd class="font-medium tabular-nums" :class="summary.balance ? 'text-rose-600' : 'text-slate-900'">{{ formatFCFA(summary.balance) }}</dd>
                        </div>
                    </dl>
                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full bg-emerald-500 transition-[width] duration-500" :style="{ width: progress + '%' }" />
                    </div>
                    <p v-if="!summary.closed" class="mt-3 text-[12px] text-slate-400">
                        {{ $t('This month is not over yet. It can be paid once it ends.') }}
                    </p>
                </section>
                <section class="py-5">
                    <h2 :class="RAIL" class="mb-3">{{ $t('Payment history') }}</h2>
                    <ul v-if="payments.length" class="space-y-2.5 text-[13px]">
                        <li v-for="p in payments" :key="p.id" class="flex items-start justify-between gap-3">
                            <span>
                                <span class="block font-medium text-slate-900 tabular-nums">{{ formatFCFA(p.amount) }}</span>
                                <span class="block text-[11.5px] text-slate-400">{{ formatDate(p.paidAt) }}<template v-if="p.by"> · {{ p.by }}</template><template v-if="p.reference"> · {{ p.reference }}</template></span>
                            </span>
                        </li>
                    </ul>
                    <p v-else class="text-[12.5px] text-slate-400">{{ $t('No payment recorded yet.') }}</p>
                </section>
                <section class="pt-5">
                    <h2 :class="RAIL" class="mb-3">{{ $t('Payable to') }}</h2>
                    <ul v-if="summary.beneficiaries.length" class="space-y-2 text-[13px]">
                        <li v-for="c in summary.beneficiaries" :key="c.id" class="flex items-center justify-between gap-3">
                            <span class="min-w-0">
                                <span class="block truncate font-medium text-slate-900">{{ c.name }}</span>
                                <span class="block text-[11.5px] text-slate-400">{{ c.type === 'owner' ? $t('Proprietor') : c.type === 'manager' ? $t('App manager') : $t('Administrator') }} · {{ c.rate }}%</span>
                            </span>
                            <span class="font-medium text-slate-900 tabular-nums">{{ formatFCFA(c.amount) }}</span>
                        </li>
                    </ul>
                    <p v-else class="text-[12.5px] text-slate-400">
                        {{ $t('No beneficiary is set for this month.') }}
                    </p>
                </section>
            </aside>
        </div>

        <SlideOver
            :open="payOpen"
            :title="$t('Record payment')"
            @close="payOpen = false"
        >
            <form id="commission-pay" class="space-y-5" @submit.prevent="submitPay">
                <p class="text-[13px] text-slate-500">
                    {{ $t('Commission for :a', { a: monthLabel(summary.month) }) }} ·
                    {{ $t('Balance') }} {{ formatFCFA(summary.balance) }}
                </p>
                <div>
                    <label :class="labelCls">{{ $t('Amount paid') }}</label>
                    <div class="relative"><Banknote class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" /><input v-model.number="amount" type="number" min="1" :max="summary.balance" :class="inputCls" class="!pl-9" /></div>
                    <button type="button" class="mt-2 text-[12px] font-medium text-bf-accent hover:underline" @click="amount = summary.balance">
                        {{ $t('Pay the full balance') }}
                    </button>
                </div>
                <p v-if="payError" class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-[12.5px] text-rose-700">{{ payError }}</p>
            </form>
            <template #footer>
                <button type="submit" form="commission-pay" :disabled="processing" :class="btnPrimary" class="w-full !rounded-xl disabled:opacity-45">
                    <LoaderCircle v-if="processing" class="h-4 w-4 animate-spin" />
                    {{ processing ? $t('Recording…') : $t('Record payment') }}
                </button>
            </template>
        </SlideOver>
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
