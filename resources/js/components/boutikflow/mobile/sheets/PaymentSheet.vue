<script setup lang="ts">
import { ChevronLeft } from '@lucide/vue';
import { computed } from 'vue';
import MAvatar from '../MAvatar.vue';
import ReceiptDetails from '../ReceiptDetails.vue';
import { closeSheet, push } from '../nav';
import { formatDate } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

const props = defineProps<{ receiptId: string }>();
const { state, getTenantById } = useBoutikFlowStore();
const r = computed(
    () => state.receipts.find((x) => x.id === props.receiptId) ?? null,
);
const tenant = computed(() =>
    r.value ? getTenantById(r.value.tenantId) : null,
);
const openReceipt = () => {
    if (!r.value) return;
    closeSheet();
    push('MReceiptDetail', { id: r.value.id });
};
</script>

<template>
    <div v-if="r" class="pb-3">
        <div class="flex items-center gap-2 pr-4 pb-3 pl-1.5">
            <button
                :aria-label="$t('Close')"
                class="m-ripple grid size-10 shrink-0 place-items-center rounded-full"
                @click="closeSheet"
            >
                <ChevronLeft :size="24" :stroke-width="2.2" />
            </button>
            <MAvatar
                :initials="tenant?.avatarInitials ?? '?'"
                :color="tenant?.accentColor"
                :size="40"
            />
            <div class="min-w-0 flex-1">
                <h2 class="truncate text-[17px] leading-6 font-bold">
                    {{ r.receiptNumber }}
                </h2>
                <p class="truncate text-[13px] text-[#737373]">
                    {{ r.tenantBusinessName }} · {{ formatDate(r.paidAt) }}
                </p>
            </div>
            <b class="shrink-0 text-[15px] text-[#65a30d] tabular-nums"
                >+ {{ formatFCFA(r.amountPaid) }}</b
            >
        </div>

        <div class="mx-4 rounded-2xl bg-white p-3.5">
            <ReceiptDetails :r="r" />
        </div>

        <div class="px-4 pt-3">
            <button
                class="m-ripple h-12 w-full rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white active:opacity-90"
                @click="openReceipt"
            >
                {{ $t('View & print receipt') }}
            </button>
        </div>
    </div>
</template>
