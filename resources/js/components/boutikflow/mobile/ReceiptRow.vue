<script setup lang="ts">
import { BadgeCheck } from '@lucide/vue';
import MRow from './MRow.vue';
import { push } from './nav';
import { compactFCFA } from './ui';
import { formatDate } from '../shared';
import type { Receipt } from '../types';

defineProps<{ r: Receipt }>();
</script>

<template>
    <MRow
        style="--row-inset: 70px"
        @click="push('MReceiptDetail', { id: r.id })"
    >
        <template #leading
            ><span
                class="grid size-[42px] shrink-0 place-items-center rounded-xl bg-[#65a30d]/15 text-[#65a30d]"
                ><BadgeCheck :size="22" /></span
        ></template>
        <span class="block truncate text-[16.5px] font-medium">{{
            r.receiptNumber
        }}</span>
        <span class="block truncate text-[13.5px] text-[#737373]"
            >{{ r.shopCode }} · {{ $t(r.paymentMethod) }} ·
            {{ formatDate(r.paidAt) }}</span
        >
        <template #trailing
            ><b class="text-[16px] text-[#65a30d]"
                >+{{ compactFCFA(r.amountPaid) }}</b
            ></template
        >
    </MRow>
</template>
