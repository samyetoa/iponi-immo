<script setup lang="ts">
import { Banknote, Share, Smartphone } from '@lucide/vue';
import { computed } from 'vue';
import { exportInvoicePdf } from '@/lib/pdf/exports';
import MGroup from '../MGroup.vue';
import MPage from '../MPage.vue';
import ReceiptRow from '../ReceiptRow.vue';
import { openSheet } from '../nav';
import { invColor } from '../ui';
import { formatDate } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

const props = defineProps<{ id: string; tenantView?: boolean }>();
const { state, getTenantById } = useBoutikFlowStore();

const inv = computed(() => state.invoices.find((i) => i.id === props.id)!);
const tenant = computed(() => getTenantById(inv.value.tenantId));
const balance = computed(() =>
    Math.max(0, inv.value.amountDue - inv.value.amountPaid),
);
const paid = computed(() => balance.value === 0);
const related = computed(() =>
    state.receipts.filter((r) => r.invoiceId === inv.value.id),
);
const color = computed(() => invColor[inv.value.status]);
</script>

<template>
    <MPage :title="inv.invoiceNumber">
        <template #trailing>
            <button
                class="p-1.5"
                :aria-label="$t('Share')"
                @click="exportInvoicePdf(inv.id, 'share')"
            >
                <Share :size="22" />
            </button>
        </template>

        <div
            class="mx-4 mb-5 rounded-2xl p-5 text-white"
            :style="{
                background: `linear-gradient(135deg, ${color}, color-mix(in srgb, ${color} 55%, black))`,
            }"
        >
            <div class="flex items-center justify-between">
                <span
                    class="rounded-full bg-white/25 px-3 py-1 text-[12.5px] font-bold"
                    >{{ $t(inv.status) }}</span
                >
                <span class="text-[14px] font-semibold text-white/80">{{
                    $tr(inv.periodLabel)
                }}</span>
            </div>
            <p class="mt-5 text-[14px] font-semibold text-white/80">
                {{ paid ? $t('Paid in full') : $t('Balance due') }}
            </p>
            <p class="text-[34px] leading-tight font-bold tracking-tight">
                {{ formatFCFA(paid ? inv.amountDue : balance) }}
            </p>
            <p class="mt-3 text-[14.5px] font-semibold">
                {{
                    inv.daysLate > 0 && !paid
                        ? $t(':a days late · ', { a: String(inv.daysLate) })
                        : ''
                }}{{ $t('Due :a', { a: formatDate(inv.dueDate) }) }}
            </p>
        </div>

        <MGroup>
            <div class="m-kv">
                <span>{{ $t('Shop') }}</span><b>{{ inv.shopCode }}</b>
            </div>
            <div v-if="!tenantView" class="m-kv">
                <span>{{ $t('Tenant') }}</span><b>{{ tenant?.contactName }}</b>
            </div>
            <div class="m-kv">
                <span>{{ $t('Complex') }}</span><b>{{ inv.complexName }}</b>
            </div>
            <div class="m-kv">
                <span>{{ $t('Already paid') }}</span
                ><b>{{ formatFCFA(inv.amountPaid) }}</b>
            </div>
        </MGroup>

        <MGroup header="Charges">
            <div v-for="it in inv.items" :key="it.description" class="m-kv">
                <span class="pr-3">{{ $tr(it.description) }}</span
                ><b>{{ formatFCFA(it.amount) }}</b>
            </div>
            <div class="m-kv">
                <span class="font-bold !text-[#171717]">{{ $t('Total') }}</span
                ><b class="text-[17px]">{{ formatFCFA(inv.amountDue) }}</b>
            </div>
        </MGroup>

        <MGroup v-if="related.length" header="Payments"
            ><ReceiptRow v-for="r in related" :key="r.id" :r="r"
        /></MGroup>

        <template v-if="!paid && !tenantView" #bottom>
            <div class="bg-[#f5f5f5] px-4 pt-3 pb-3 shadow-[0_-1px_0_#e5e5e5]">
                <button
                    class="flex h-12 w-full items-center justify-center gap-2 rounded-2xl bg-[#0071e3] text-[15px] font-medium text-white"
                    @click="
                        openSheet('PaySheet', { invoiceId: inv.id, tenantView })
                    "
                >
                    <component
                        :is="tenantView ? Smartphone : Banknote"
                        :size="20"
                    />{{
                        tenantView
                            ? $t('Pay :a', { a: formatFCFA(balance) })
                            : $t('Record payment')
                    }}
                </button>
            </div>
        </template>
    </MPage>
</template>

<style scoped>
.m-kv {
    position: relative;
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 13px 16px;
    font-size: 16px;
}
.m-kv > span {
    color: #737373;
}
.m-kv > b {
    font-weight: 600;
    text-align: right;
}
.m-kv:not(:last-child)::after {
    content: '';
    position: absolute;
    right: 0;
    bottom: 0;
    left: 16px;
    height: 0.5px;
    background: rgba(60, 60, 67, 0.2);
}
</style>
