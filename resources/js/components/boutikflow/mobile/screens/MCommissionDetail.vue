<script setup lang="ts">
import { computed, ref } from 'vue';
import {
    monthLabel,
    STATUS_LABEL,
    type CommissionLease,
    type CommissionMonth,
    type CommissionPaymentRow,
    type CommissionZone,
} from '../../commissionTypes';
import { formatDate } from '../../shared';
import { formatFCFA } from '../../useBoutikFlowStore';
import MPage from '../MPage.vue';
import MPill from '../MPill.vue';
import MSegmented from '../MSegmented.vue';
import { openSheet } from '../nav';
import { useServerPage } from '../serverData';
import { COLORS } from '../ui';

// Desktop "Commission" month page: leases, zones and payments of one month; pay the balance once the month is over.
const props = defineProps<{ month: string }>();
const { data, loading, error, reload } = useServerPage<{
    summary: CommissionMonth;
    leaseRows: CommissionLease[];
    zoneTotals: CommissionZone[];
    payments: CommissionPaymentRow[];
}>(() => `/commissions/${props.month}`, 'manager/CommissionDetail', [
    'summary',
    'leaseRows',
    'zoneTotals',
    'payments',
]);

const s = computed(() => data.value?.summary ?? null);
const tab = ref<'leases' | 'zones' | 'payments'>('leases');
const canPay = computed(() => !!s.value && s.value.closed && s.value.balance > 0);
const tone = (st: CommissionMonth['status']) =>
    st === 'Paid' ? COLORS.green : st === 'Partial' ? COLORS.orange : COLORS.red;
const progress = computed(() =>
    s.value?.commission
        ? Math.min(100, Math.round((s.value.paid / s.value.commission) * 100))
        : 0,
);
const card =
    'overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
</script>

<template>
    <MPage :title="monthLabel(month)">
        <p v-if="loading && !data" class="py-16 text-center text-[#737373]">{{ $t('Loading…') }}</p>
        <p v-else-if="error" class="py-16 text-center text-[#ef4444]">{{ error }}</p>
        <div v-else-if="s && data" class="space-y-4 px-4 pb-6">
            <div :class="card" class="space-y-3 p-4">
                <div class="flex items-center justify-between">
                    <p class="text-[13px] text-[#737373]">{{ $t('Commission') }} · {{ s.rate }}%</p>
                    <MPill :color="tone(s.status)" dot>{{ $t(STATUS_LABEL[s.status]) }}</MPill>
                </div>
                <p class="text-[26px] font-bold tabular-nums">{{ formatFCFA(s.commission) }}</p>
                <div class="h-2 overflow-hidden rounded-full bg-[#e9eaee]">
                    <i class="block h-full rounded-full bg-[#0071e3]" :style="{ width: progress + '%' }" />
                </div>
                <div class="grid grid-cols-3 gap-2 text-[12.5px]">
                    <div><p class="text-[#737373]">{{ $t('Rent base') }}</p><p class="font-semibold tabular-nums">{{ formatFCFA(s.rentTotal) }}</p></div>
                    <div><p class="text-[#737373]">{{ $t('Paid') }}</p><p class="font-semibold tabular-nums">{{ formatFCFA(s.paid) }}</p></div>
                    <div><p class="text-[#737373]">{{ $t('Balance') }}</p><p class="font-semibold tabular-nums">{{ formatFCFA(s.balance) }}</p></div>
                </div>
                <button
                    v-if="canPay"
                    class="m-ripple h-12 w-full rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white"
                    @click="openSheet('CommissionPaySheet', { months: [s], onDone: reload })"
                >
                    {{ $t('Record payment') }}
                </button>
                <p v-else-if="!s.closed" class="text-[12.5px] text-[#737373]">{{ $t('The month is not over yet.') }}</p>
            </div>

            <div v-if="s.beneficiaries.length" :class="card" class="divide-y divide-[#f0f0f2]">
                <div v-for="b in s.beneficiaries" :key="b.ref" class="flex items-center justify-between px-4 py-2.5">
                    <div>
                        <p class="text-[14.5px] font-medium">{{ b.name }}</p>
                        <p class="text-[12px] text-[#737373]">{{ b.rate }}%</p>
                    </div>
                    <div class="text-right text-[13px] tabular-nums">
                        <p class="font-semibold">{{ formatFCFA(b.amount) }}</p>
                        <p class="text-[#737373]">{{ formatFCFA(b.paid) }} {{ $t('paid') }}</p>
                    </div>
                </div>
            </div>

            <MSegmented
                v-model="tab"
                :options="[
                    { k: 'leases', l: $t('Leases'), n: data.leaseRows.length },
                    { k: 'zones', l: $t('By zone'), n: data.zoneTotals.length },
                    { k: 'payments', l: $t('Payments'), n: data.payments.length },
                ]"
            />

            <div v-if="tab === 'leases'" :class="card" class="divide-y divide-[#f0f0f2]">
                <div v-for="r in data.leaseRows" :key="r.id" class="flex items-center justify-between gap-3 px-4 py-2.5">
                    <div class="min-w-0">
                        <p class="truncate text-[14.5px] font-medium">{{ r.shop }} · {{ r.tenant }}</p>
                        <p class="truncate text-[12px] text-[#737373]">{{ r.zone }} · {{ formatFCFA(r.rent) }} · {{ r.rate }}%</p>
                    </div>
                    <p class="shrink-0 text-[14px] font-semibold tabular-nums">{{ formatFCFA(r.commission) }}</p>
                </div>
                <p v-if="!data.leaseRows.length" class="px-4 py-8 text-center text-[#737373]">{{ $t('No leases this month.') }}</p>
            </div>
            <div v-else-if="tab === 'zones'" :class="card" class="divide-y divide-[#f0f0f2]">
                <div v-for="z in data.zoneTotals" :key="z.zone" class="flex items-center justify-between gap-3 px-4 py-2.5">
                    <div class="min-w-0">
                        <p class="truncate text-[14.5px] font-medium">{{ z.zone }}</p>
                        <p class="text-[12px] text-[#737373]">{{ z.leases }} {{ $t('leases') }} · {{ formatFCFA(z.rent) }} · {{ z.rate }}%</p>
                    </div>
                    <p class="shrink-0 text-[14px] font-semibold tabular-nums">{{ formatFCFA(z.commission) }}</p>
                </div>
            </div>
            <div v-else :class="card" class="divide-y divide-[#f0f0f2]">
                <div v-for="p in data.payments" :key="p.id" class="flex items-center justify-between gap-3 px-4 py-2.5">
                    <div>
                        <p class="text-[14.5px] font-medium">{{ p.reference ?? `#${p.id}` }}</p>
                        <p class="text-[12px] text-[#737373]">{{ formatDate(p.paidAt) }}{{ p.by ? ' · ' + p.by : '' }}</p>
                    </div>
                    <p class="text-[14px] font-semibold tabular-nums">{{ formatFCFA(p.amount) }}</p>
                </div>
                <p v-if="!data.payments.length" class="px-4 py-8 text-center text-[#737373]">{{ $t('No payment recorded yet.') }}</p>
            </div>
        </div>
    </MPage>
</template>
