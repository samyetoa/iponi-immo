<script setup lang="ts">
import { Mail, Phone } from '@lucide/vue';
import { computed, ref } from 'vue';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import { monthLabel, STATUS_LABEL, type CommissionMonth } from '../../commissionTypes';
import { formatDate, TODAY } from '../../shared';
import { formatFCFA } from '../../useBoutikFlowStore';
import MPage from '../MPage.vue';
import MPill from '../MPill.vue';
import MSegmented from '../MSegmented.vue';
import { useServerPage } from '../serverData';
import { COLORS } from '../ui';

// Desktop "Commission report" for one beneficiary contract: its rate and dates, month by month, and the payments received.
const props = defineProps<{ id: number | string }>();
type Line = { month: string; leases: number; rentTotal: number; rate: number; amount: number; paid: number; balance: number; status: CommissionMonth['status']; closed: boolean };
type Pay = { id: number; reference?: string | null; month: string; amount: number; paidAt: string; by: string | null };
type Contract = { id: number; userId: number; name: string; type: string | null; email: string; phone: string | null; rate: number; startsOn: string; endsOn: string | null };
const { data, loading, error } = useServerPage<{ contract: Contract; months: Line[]; payments: Pay[] }>(
    () => `/reports/commission/${props.id}`,
    'manager/CommissionReportDetail',
    ['contract', 'months', 'payments'],
);
const c = computed(() => data.value?.contract ?? null);
const tab = ref<'months' | 'payments'>('months');
const state = computed(() => (!c.value ? '' : c.value.startsOn > TODAY ? 'Upcoming' : !c.value.endsOn || c.value.endsOn >= TODAY ? 'Active' : 'Ended'));
const tone = (s: CommissionMonth['status']) => (s === 'Paid' ? COLORS.green : s === 'Partial' ? COLORS.orange : COLORS.red);
const earned = computed(() => (data.value?.months ?? []).reduce((t, m) => t + m.amount, 0));
const paid = computed(() => (data.value?.months ?? []).reduce((t, m) => t + m.paid, 0));
const due = computed(() => (data.value?.months ?? []).filter((m) => m.closed).reduce((t, m) => t + m.balance, 0));
const card = 'overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
</script>

<template>
    <MPage :title="c?.name ?? $t('Commission report')">
        <p v-if="loading && !data" class="py-16 text-center text-[#737373]">{{ $t('Loading…') }}</p>
        <p v-else-if="error" class="py-16 text-center text-[#ef4444]">{{ error }}</p>
        <div v-else-if="c && data" class="space-y-4 px-4 pb-6">
            <div :class="card" class="space-y-3 p-4">
                <div class="flex items-center gap-3">
                    <AvatarInitialsComponent :name="c.name" size="lg" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-[17px] font-bold">{{ c.name }}</p>
                        <p class="text-[12.5px] text-[#737373]">{{ c.rate }}% · {{ formatDate(c.startsOn) }} → {{ c.endsOn ? formatDate(c.endsOn) : $t('open') }}</p>
                    </div>
                    <MPill :color="state === 'Active' ? COLORS.green : state === 'Upcoming' ? '#0ea5e9' : COLORS.grey" dot>{{ $t(state) }}</MPill>
                </div>
                <a :href="`mailto:${c.email}`" class="flex items-center gap-2 text-[13.5px] text-[#0071e3]"><Mail :size="15" />{{ c.email }}</a>
                <a v-if="c.phone" :href="`tel:${c.phone}`" class="flex items-center gap-2 text-[13.5px] text-[#0071e3]"><Phone :size="15" />{{ c.phone }}</a>
                <div class="grid grid-cols-3 gap-2 text-[12.5px]">
                    <div><p class="text-[#737373]">{{ $t('Earned') }}</p><p class="font-semibold tabular-nums">{{ formatFCFA(earned) }}</p></div>
                    <div><p class="text-[#737373]">{{ $t('Paid') }}</p><p class="font-semibold tabular-nums">{{ formatFCFA(paid) }}</p></div>
                    <div><p class="text-[#737373]">{{ $t('Due') }}</p><p class="font-semibold tabular-nums text-[#ef4444]">{{ formatFCFA(due) }}</p></div>
                </div>
            </div>
            <MSegmented v-model="tab" :options="[{ k: 'months', l: $t('Months'), n: data.months.length }, { k: 'payments', l: $t('Payments'), n: data.payments.length }]" />
            <div v-if="tab === 'months'" :class="card" class="divide-y divide-[#f0f0f2]">
                <div v-for="m in data.months" :key="m.month" class="flex items-center justify-between gap-3 px-4 py-2.5">
                    <div>
                        <p class="text-[14.5px] font-medium">{{ monthLabel(m.month) }}</p>
                        <p class="text-[12px] text-[#737373]">{{ m.leases }} {{ $t('leases') }} · {{ m.rate }}%</p>
                    </div>
                    <div class="flex flex-col items-end gap-1">
                        <span class="text-[14px] font-semibold tabular-nums">{{ formatFCFA(m.amount) }}</span>
                        <MPill :color="tone(m.status)" dot>{{ $t(STATUS_LABEL[m.status]) }}</MPill>
                    </div>
                </div>
            </div>
            <div v-else :class="card" class="divide-y divide-[#f0f0f2]">
                <div v-for="p in data.payments" :key="p.id" class="flex items-center justify-between gap-3 px-4 py-2.5">
                    <div>
                        <p class="text-[14.5px] font-medium">{{ p.reference ?? `#${p.id}` }} · {{ monthLabel(p.month) }}</p>
                        <p class="text-[12px] text-[#737373]">{{ formatDate(p.paidAt) }}{{ p.by ? ' · ' + p.by : '' }}</p>
                    </div>
                    <p class="text-[14px] font-semibold tabular-nums">{{ formatFCFA(p.amount) }}</p>
                </div>
                <p v-if="!data.payments.length" class="px-4 py-8 text-center text-[#737373]">{{ $t('No payment recorded yet.') }}</p>
            </div>
        </div>
    </MPage>
</template>
