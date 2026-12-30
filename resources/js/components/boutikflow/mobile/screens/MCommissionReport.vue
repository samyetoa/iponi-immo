<script setup lang="ts">
import { ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import { monthLabel, type CommissionMonth } from '../../commissionTypes';
import { formatFCFA } from '../../useBoutikFlowStore';
import MPage from '../MPage.vue';
import { push } from '../nav';
import { useServerPage } from '../serverData';

// Desktop "Commission report": what each beneficiary earned and was paid, for one month or all of them.
const { data, loading, error } = useServerPage<{ months: CommissionMonth[]; defaultRate: number }>(
    '/reports/commission',
    'manager/CommissionReport',
    ['months', 'defaultRate'],
);
const months = computed(() => data.value?.months ?? []);
const period = ref('all');
const periods = computed(() => [...new Set(months.value.map((m) => m.month))].sort().reverse());
const inPeriod = computed(() => months.value.filter((m) => period.value === 'all' || m.month === period.value));
type Row = { key: number; id: number; name: string; type: string | null; rate: number; earned: number; paid: number };
const rows = computed<Row[]>(() => {
    const by = new Map<number, Row>();
    for (const m of inPeriod.value)
        for (const b of m.beneficiaries) {
            const r = by.get(b.ref) ?? { key: b.ref, id: b.id, name: b.name, type: b.type, rate: b.rate, earned: 0, paid: 0 };
            r.earned += b.amount;
            r.paid += b.paid;
            by.set(b.ref, r);
        }
    return [...by.values()].sort((a, b) => b.earned - a.earned);
});
const earned = computed(() => inPeriod.value.reduce((t, m) => t + m.commission, 0));
const paid = computed(() => inPeriod.value.reduce((t, m) => t + m.paid, 0));
const due = computed(() => inPeriod.value.filter((m) => m.closed).reduce((t, m) => t + m.balance, 0));
const card = 'overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
</script>

<template>
    <MPage :title="$t('Commission report')">
        <p v-if="loading && !data" class="py-16 text-center text-[#737373]">{{ $t('Loading…') }}</p>
        <p v-else-if="error" class="py-16 text-center text-[#ef4444]">{{ error }}</p>
        <div v-else class="space-y-4 px-4 pb-6">
            <select v-model="period" class="h-12 w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none">
                <option value="all">{{ $t('All months') }}</option>
                <option v-for="p in periods" :key="p" :value="p">{{ $tr(monthLabel(p)) }}</option>
            </select>
            <div class="grid grid-cols-3 gap-3">
                <div :class="card" class="p-3"><p class="text-[11.5px] text-[#737373]">{{ $t('Earned') }}</p><p class="text-[14px] font-bold tabular-nums">{{ formatFCFA(earned) }}</p></div>
                <div :class="card" class="p-3"><p class="text-[11.5px] text-[#737373]">{{ $t('Paid') }}</p><p class="text-[14px] font-bold tabular-nums">{{ formatFCFA(paid) }}</p></div>
                <div :class="card" class="p-3"><p class="text-[11.5px] text-[#737373]">{{ $t('Due') }}</p><p class="text-[14px] font-bold tabular-nums text-[#ef4444]">{{ formatFCFA(due) }}</p></div>
            </div>
            <div :class="card" class="divide-y divide-[#f0f0f2]">
                <button v-for="r in rows" :key="r.key" class="m-ripple flex w-full items-center gap-3 px-4 py-3 text-left" @click="push('MCommissionReportDetail', { id: r.key })">
                    <AvatarInitialsComponent :name="r.name" size="sm" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-[15px] font-medium">{{ r.name }}</span>
                        <span class="block text-[12px] text-[#737373]">{{ r.rate }}% · {{ formatFCFA(r.paid) }} {{ $t('paid') }}</span>
                    </span>
                    <span class="text-[14px] font-semibold tabular-nums">{{ formatFCFA(r.earned) }}</span>
                    <ChevronRight :size="18" class="shrink-0 text-[#c4c4c4]" />
                </button>
                <p v-if="!rows.length" class="px-4 py-10 text-center text-[#737373]">{{ $t('No beneficiary in this period.') }}</p>
            </div>
            <div :class="card" class="divide-y divide-[#f0f0f2]">
                <div v-for="m in [...inPeriod].reverse()" :key="m.month" class="flex items-center justify-between px-4 py-2.5">
                    <span class="text-[14.5px]">{{ monthLabel(m.month) }}</span>
                    <span class="text-[14px] tabular-nums">{{ formatFCFA(m.commission) }}</span>
                </div>
            </div>
        </div>
    </MPage>
</template>
