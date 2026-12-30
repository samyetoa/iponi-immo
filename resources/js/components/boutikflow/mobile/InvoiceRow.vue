<script setup lang="ts">
import { Receipt } from '@lucide/vue';
import MAvatar from './MAvatar.vue';
import MPill from './MPill.vue';
import MRow from './MRow.vue';
import { push } from './nav';
import { compactFCFA, invColor } from './ui';
import { formatDate } from '../shared';
import { useBoutikFlowStore } from '../useBoutikFlowStore';
import type { Invoice } from '../types';

defineProps<{ inv: Invoice; tenantView?: boolean }>();
const { getTenantById } = useBoutikFlowStore();
</script>

<template>
    <MRow
        style="--row-inset: 70px"
        @click="push('MInvoiceDetail', { id: inv.id, tenantView })"
    >
        <template #leading>
            <span
                v-if="tenantView"
                class="grid size-[42px] shrink-0 place-items-center rounded-xl"
                :style="{
                    background: invColor[inv.status] + '22',
                    color: invColor[inv.status],
                }"
                ><Receipt :size="22"
            /></span>
            <MAvatar
                v-else
                :initials="getTenantById(inv.tenantId)?.avatarInitials ?? '?'"
                :color="getTenantById(inv.tenantId)?.accentColor"
            />
        </template>
        <span class="block truncate text-[16.5px] font-medium">{{
            tenantView
                ? $t('Shop :a', { a: String(inv.shopCode) })
                : getTenantById(inv.tenantId)?.contactName
        }}</span>
        <span class="block truncate text-[13.5px] text-[#737373]">{{
            $tr(tenantView
                ? inv.periodLabel
                : `${inv.shopCode} · ${formatDate(inv.dueDate)}`)
        }}</span>
        <template #trailing>
            <span class="flex flex-col items-end gap-1">
                <b class="text-[16px]">{{
                    compactFCFA(
                        inv.status === 'Paid'
                            ? inv.amountDue
                            : inv.amountDue - inv.amountPaid,
                    )
                }}</b>
                <MPill :color="invColor[inv.status]">{{
                    $t(inv.status)
                }}</MPill>
            </span>
        </template>
    </MRow>
</template>
