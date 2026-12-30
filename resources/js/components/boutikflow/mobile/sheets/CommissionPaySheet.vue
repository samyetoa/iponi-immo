<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { router } from '@inertiajs/vue3';
import { ChevronLeft } from '@lucide/vue';
import { computed, ref } from 'vue';
import { monthLabel, type CommissionMonth } from '../../commissionTypes';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';
import { closeSheet, vibrate } from '../nav';

// Record a commission payment: pick closed months, one amount covers them oldest first (same rule as the desktop form).
const props = defineProps<{ months: CommissionMonth[]; onDone?: () => void }>();
const { pushToast } = useBoutikFlowStore();

const picked = ref(new Set<string>(props.months.length === 1 ? [props.months[0].month] : []));
const amount = ref<number | ''>(props.months.length === 1 ? props.months[0].balance : '');
const error = ref('');
const busy = ref(false);

const ordered = computed(() =>
    props.months.filter((m) => picked.value.has(m.month)).sort((a, b) => a.month.localeCompare(b.month)),
);
const owed = computed(() => ordered.value.reduce((t, m) => t + m.balance, 0));
const paying = computed(() => Number(amount.value) || 0);
const plan = computed(() => {
    let left = paying.value;
    return ordered.value
        .map((m) => {
            const apply = Math.max(0, Math.min(left, m.balance));
            left -= apply;
            return { month: m.month, amount: apply };
        })
        .filter((p) => p.amount > 0);
});
const toggle = (k: string) => {
    vibrate(4);
    const n = new Set(picked.value);
    n.has(k) ? n.delete(k) : n.add(k);
    picked.value = n;
    amount.value = n.size ? props.months.filter((m) => n.has(m.month)).reduce((t, m) => t + m.balance, 0) : '';
};
const submit = () => {
    error.value = '';
    if (!picked.value.size) return (error.value = 'Select at least one month.');
    if (paying.value < 1 || !Number.isInteger(paying.value)) return (error.value = 'Enter the amount paid.');
    if (paying.value > owed.value) return (error.value = trans('The amount is above what is owed (:a).', { a: String(owed.value) }));
    busy.value = true;
    const total = paying.value;
    router.post(
        '/commissions/pay',
        { payments: plan.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                pushToast('Commission payment recorded', formatFCFA(total), 'emerald');
                props.onDone?.();
                closeSheet();
            },
            onError: (e) => {
                error.value = String(Object.values(e)[0] ?? 'Something went wrong');
                pushToast('Payment not recorded', error.value, 'amber');
            },
            onFinish: () => (busy.value = false),
        },
    );
};
const field = 'h-12 w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none focus:bg-[#e1e3e8]';
</script>

<template>
    <div class="flex min-h-full flex-col">
        <header class="sticky top-0 z-10 flex h-14 shrink-0 items-center gap-1 bg-[#f5f5f7] pl-1">
            <button :aria-label="$t('Close')" class="m-ripple grid size-12 place-items-center rounded-full" @click="closeSheet"><ChevronLeft :size="24" /></button>
            <h2 class="flex-1 text-[17px] font-semibold">{{ $t('Record commission payment') }}</h2>
        </header>
        <div class="flex-1 space-y-4 px-4 pb-4">
            <div class="overflow-hidden rounded-2xl bg-white divide-y divide-[#f0f0f2]">
                <label v-for="m in months" :key="m.month" class="flex items-center gap-3 px-4 py-3">
                    <input type="checkbox" class="size-5" :checked="picked.has(m.month)" @change="toggle(m.month)" />
                    <span class="flex-1 text-[15px]">{{ monthLabel(m.month) }}</span>
                    <span class="text-[13px] tabular-nums text-[#737373]">{{ formatFCFA(m.balance) }}</span>
                </label>
            </div>
            <div>
                <label class="mb-1.5 block text-[13px] font-medium text-[#44474e]">{{ $t('Amount paid (FCFA)') }}</label>
                <input v-model.number="amount" type="number" inputmode="numeric" min="1" :class="field" />
                <p class="mt-1 text-[12.5px] text-[#737373]">{{ $t('Owed for the selection') }}: {{ formatFCFA(owed) }}</p>
            </div>
            <p v-if="error" class="text-[13.5px] text-[#ef4444]">{{ $t(error) }}</p>
        </div>
        <div class="px-4 pb-4">
            <button class="m-ripple h-12 w-full rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white disabled:opacity-50" :disabled="busy" @click="submit">
                {{ busy ? $t('Saving…') : $t('Record payment') }}
            </button>
        </div>
    </div>
</template>
