<script setup lang="ts">
import { Check, Download, Share } from '@lucide/vue';
import { computed } from 'vue';
import { exportReceiptsPdf } from '@/lib/pdf/exports';
import MPage from '../MPage.vue';
import { formatDate } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

const props = defineProps<{ id: string }>();
const { state } = useBoutikFlowStore();
const r = computed(() => state.receipts.find((x) => x.id === props.id)!);
const rows = computed(() => [
    ['Receipt', r.value.receiptNumber],
    ['Invoice', r.value.invoiceNumber],
    ['Tenant', r.value.tenantContactName],
    ['Shop', r.value.shopCode],
    ['Period', r.value.periodLabel],
    ['Method', r.value.paymentMethod],
    ['Reference', r.value.referenceId],
    ...(r.value.payerPhone ? [['Paid from', r.value.payerPhone]] : []),
    ['Issued by', r.value.issuedBy],
]);
</script>

<template>
    <MPage :title="$t('Receipt')">
        <template #trailing>
            <button
                class="p-1.5"
                :aria-label="$t('Share')"
                @click="exportReceiptsPdf([r.id], 'share')"
            >
                <Share :size="22" />
            </button>
        </template>

        <div class="m-card mx-4 rounded-2xl bg-white px-5 pt-7 pb-5">
            <div
                class="mx-auto grid size-16 place-items-center rounded-2xl bg-[#65a30d]/12 text-[#65a30d]"
            >
                <Check :size="36" :stroke-width="3" class="m-pop" />
            </div>
            <p
                class="mt-3 text-center text-[15px] font-semibold text-[#737373]"
            >
                {{ $t('Payment received') }}
            </p>
            <p class="text-center text-[32px] font-bold tracking-tight">
                {{ formatFCFA(r.amountPaid) }}
            </p>
            <p class="text-center text-[14px] text-[#737373]">
                {{ formatDate(r.paidAt) }}
            </p>

            <div class="relative my-5 border-t-2 border-dashed border-black/10">
                <i
                    class="absolute -top-[11px] -left-8 size-5 rounded-full bg-[#f5f5f7]"
                />
                <i
                    class="absolute -top-[11px] -right-8 size-5 rounded-full bg-[#f5f5f7]"
                />
            </div>

            <dl class="space-y-2.5 text-[15px]">
                <div
                    v-for="[k, v] in rows"
                    :key="k"
                    class="flex justify-between gap-4"
                >
                    <dt class="text-[#737373]">{{ $tr(k) }}</dt>
                    <dd class="text-right font-semibold">{{ $tr(v) }}</dd>
                </div>
                <div class="my-1 h-px bg-black/10" />
                <div class="flex justify-between">
                    <dt class="text-[#737373]">{{ $t('Previous balance') }}</dt>
                    <dd class="font-semibold">
                        {{ formatFCFA(r.previousBalance) }}
                    </dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-[#737373]">{{ $t('Remaining') }}</dt>
                    <dd
                        class="font-bold"
                        :class="
                            r.remainingBalance
                                ? 'text-[#ef4444]'
                                : 'text-[#65a30d]'
                        "
                    >
                        {{ formatFCFA(r.remainingBalance) }}
                    </dd>
                </div>
            </dl>
        </div>

        <button
            class="mx-4 mt-5 flex h-12 w-[calc(100%-2rem)] items-center justify-center gap-2 rounded-2xl bg-[#0071e3] text-[15px] font-medium text-white"
            @click="exportReceiptsPdf([r.id])"
        >
            <Download :size="20" />{{ $t('Download PDF') }}
        </button>
    </MPage>
</template>

<style scoped>
.m-pop {
    animation: pop 0.55s cubic-bezier(0.32, 1.6, 0.5, 1) both 0.15s;
}
@keyframes pop {
    from {
        transform: scale(0);
    }
    to {
        transform: scale(1);
    }
}
</style>
