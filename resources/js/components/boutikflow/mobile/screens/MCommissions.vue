<script setup lang="ts">
import { ChevronRight, Percent, Plus, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    monthLabel,
    STATUS_LABEL,
    type CommissionMonth,
} from '../../commissionTypes';
import { formatFCFA } from '../../useBoutikFlowStore';
import MPage from '../MPage.vue';
import MPill from '../MPill.vue';
import MSegmented from '../MSegmented.vue';
import { openSheet, push } from '../nav';
import { useServerPage } from '../serverData';
import { COLORS } from '../ui';

// Desktop "Commissions": the management commission owed per month, with payments recorded against the database.
const { data, loading, error, reload } = useServerPage<{
    months: CommissionMonth[];
    defaultRate: number;
}>('/commissions', 'manager/Commissions', ['months', 'defaultRate']);

const months = computed(() => data.value?.months ?? []);
const TABS = ['All', 'Paid', 'Partial', 'Unpaid'] as const;
const tab = ref<(typeof TABS)[number]>('All');
const q = ref('');
const tone = (s: CommissionMonth['status']) =>
    s === 'Paid' ? COLORS.green : s === 'Partial' ? COLORS.orange : COLORS.red;
const rows = computed(() => {
    const s = q.value.trim().toLowerCase();
    return months.value.filter(
        (m) =>
            (tab.value === 'All' || m.status === tab.value) &&
            (!s || `${monthLabel(m.month)} ${m.month}`.toLowerCase().includes(s)),
    );
});
const owed = computed(() =>
    months.value.filter((m) => m.closed).reduce((t, m) => t + m.balance, 0),
);
const settled = computed(() => months.value.reduce((t, m) => t + m.paid, 0));
const payable = computed(() =>
    months.value.filter((m) => m.closed && m.balance > 0),
);
const card =
    'overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
</script>

<template>
    <MPage :title="$t('Commissions')">
        <div class="space-y-4 px-4 pb-6">
            <div class="grid grid-cols-2 gap-3">
                <div :class="card" class="p-3.5">
                    <p class="text-[12px] text-[#737373]">{{ $t('Owed (closed months)') }}</p>
                    <p class="text-[17px] font-bold tabular-nums" :class="owed ? 'text-[#ef4444]' : 'text-[#16a34a]'">{{ formatFCFA(owed) }}</p>
                </div>
                <div :class="card" class="p-3.5">
                    <p class="text-[12px] text-[#737373]">{{ $t('Paid so far') }}</p>
                    <p class="text-[17px] font-bold tabular-nums">{{ formatFCFA(settled) }}</p>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <button
                    class="m-ripple flex h-12 items-center justify-center gap-2 rounded-2xl bg-[#0071e3] text-[15px] font-semibold text-white disabled:opacity-40"
                    :disabled="!payable.length"
                    @click="openSheet('CommissionPaySheet', { months: payable, onDone: reload })"
                >
                    <Plus :size="18" />{{ $t('Record payment') }}
                </button>
                <button
                    class="m-ripple flex h-12 items-center justify-center gap-2 rounded-2xl bg-white text-[15px] font-semibold shadow-[0_1px_2px_rgba(0,0,0,.05)]"
                    @click="push('MCommissionRates')"
                >
                    <Percent :size="18" />{{ $t('Commission rates') }}
                </button>
            </div>
            <button class="m-ripple h-11 w-full rounded-2xl bg-white text-[14px] font-medium text-[#0071e3] shadow-[0_1px_2px_rgba(0,0,0,.05)]" @click="push('MCommissionReport')">
                {{ $t('Commission report') }}
            </button>

            <div class="flex h-12 items-center gap-3 rounded-xl bg-[#e9eaee] px-4">
                <Search :size="18" class="shrink-0 text-[#44474e]" />
                <input v-model="q" :placeholder="$t('Search a month…')" class="min-w-0 flex-1 bg-transparent text-[16px] outline-none" />
            </div>
            <MSegmented
                v-model="tab"
                :options="TABS.map((t) => ({ k: t, l: $t(t) }))"
            />

            <p v-if="loading && !data" class="py-10 text-center text-[#737373]">{{ $t('Loading…') }}</p>
            <p v-else-if="error" class="py-10 text-center text-[#ef4444]">{{ error }}</p>
            <div v-else-if="rows.length" :class="card" class="divide-y divide-[#f0f0f2]">
                <button
                    v-for="m in rows"
                    :key="m.month"
                    class="m-ripple flex w-full items-center gap-3 px-4 py-3 text-left"
                    @click="push('MCommissionDetail', { month: m.month })"
                >
                    <span class="min-w-0 flex-1">
                        <span class="block text-[15.5px] font-medium">{{ monthLabel(m.month) }}</span>
                        <span class="block text-[12.5px] text-[#737373]">
                            {{ m.leases }} {{ $t('leases') }} · {{ formatFCFA(m.commission) }}
                        </span>
                    </span>
                    <span class="flex flex-col items-end gap-1">
                        <MPill :color="tone(m.status)" dot>{{ $t(STATUS_LABEL[m.status]) }}</MPill>
                        <span v-if="m.closed && m.balance" class="text-[12px] tabular-nums text-[#ef4444]">{{ formatFCFA(m.balance) }}</span>
                    </span>
                    <ChevronRight :size="18" class="shrink-0 text-[#c4c4c4]" />
                </button>
            </div>
            <p v-else class="py-10 text-center text-[#737373]">{{ months.length ? $t('No months match.') : $t('No rent paid yet, so no commission.') }}</p>
        </div>
    </MPage>
</template>
