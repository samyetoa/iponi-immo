<script setup lang="ts">
import { Banknote, Check, Landmark, Smartphone } from '@lucide/vue';
import { computed, ref } from 'vue';
import MGroup from '../MGroup.vue';
import MRow from '../MRow.vue';
import MSegmented from '../MSegmented.vue';
import { closeSheet, push, vibrate } from '../nav';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';
import type { PaymentMethod } from '../../types';

const props = defineProps<{ invoiceId: string; tenantView?: boolean }>();
const { state, recordPayment, activeReceiptId, pushToast } =
    useBoutikFlowStore();

const inv = computed(() =>
    state.invoices.find((i) => i.id === props.invoiceId)!,
);
const balance = computed(() =>
    Math.max(0, inv.value.amountDue - inv.value.amountPaid),
);
const part = ref<string | number>('full');
const method = ref<PaymentMethod>('Mobile Money');
const txId = ref('');
const payerPhone = ref('');
const isMomo = computed(() => method.value === 'Mobile Money');
const momoOk = computed(
    () =>
        !isMomo.value ||
        (txId.value.trim().length >= 4 &&
            payerPhone.value.replace(/\D/g, '').length >= 8),
);
const busy = ref(false);
const receiptId = ref<string | null>(null);
const paidShown = ref(0);
const amount = computed(() =>
    part.value === 'half' ? Math.round(balance.value / 2) : balance.value,
);

const METHODS = computed(() => [
    ...(props.tenantView
        ? []
        : [{ m: 'Cash' as PaymentMethod, i: Banknote, c: '#65a30d' }]),
    { m: 'Mobile Money' as PaymentMethod, i: Smartphone, c: '#f97316' },
    { m: 'Bank Transfer' as PaymentMethod, i: Landmark, c: '#8b5cf6' },
]);

async function confirm() {
    busy.value = true;
    await new Promise((r) => setTimeout(r, 1000));
    const paidAmount = amount.value;
    paidShown.value = paidAmount;
    const r = recordPayment({
        invoiceId: inv.value.id,
        amount: paidAmount,
        paymentMethod: method.value,
        referenceId: isMomo.value ? txId.value : '',
        payerPhone: isMomo.value ? payerPhone.value : undefined,
    });
    // The desktop layout opens the receipt modal through this ref (and would navigate): the phone UI shows its own success state.
    activeReceiptId.value = null;
    busy.value = false;
    if (r) {
        receiptId.value = r.id;
        vibrate(30);
    } else pushToast('Payment failed', 'Please try again', 'amber');
}

const viewReceipt = () => {
    const id = receiptId.value!;
    closeSheet();
    push('MReceiptDetail', { id });
};
</script>

<template>
    <div v-if="receiptId" class="px-6 pt-4 pb-6 text-center">
        <div
            class="mx-auto grid size-20 place-items-center rounded-full bg-[#65a30d] text-white"
        >
            <Check :size="46" :stroke-width="3.2" class="m-pop" />
        </div>
        <h2 class="mt-4 text-[24px] font-bold tracking-tight">
            {{ $t('Payment received') }}
        </h2>
        <p class="mt-1 text-[15px] text-[#737373]">
            {{
                $t(':a via :b.', {
                    a: String(formatFCFA(paidShown)),
                    b: String(method),
                })
            }}<br />{{ $t('A receipt has been issued.') }}
        </p>
        <button
            class="mt-6 h-12 w-full rounded-2xl bg-[#0071e3] text-[15px] font-medium text-white"
            @click="viewReceipt"
        >
            {{ $t('View receipt') }}
        </button>
        <button
            class="mt-2 w-full py-3 text-[17px] font-semibold text-[#0071e3]"
            @click="closeSheet"
        >
            {{ $t('Done') }}
        </button>
    </div>
    <div v-else class="pb-5">
        <div class="px-6 pb-3">
            <h2 class="text-[24px] font-bold tracking-tight">
                {{ tenantView ? $t('Pay invoice') : $t('Record payment') }}
            </h2>
            <p class="text-[14px] text-[#737373]">
                {{
                    $t(':a · Shop :b', {
                        a: String(inv.invoiceNumber),
                        b: String(inv.shopCode),
                    })
                }}
            </p>
        </div>
        <MSegmented
            v-model="part"
            :options="[
                { k: 'full', l: 'Full balance' },
                { k: 'half', l: 'Half' },
            ]"
        />
        <p class="py-4 text-center text-[34px] font-bold tracking-tight">
            {{ formatFCFA(amount) }}
        </p>
        <MGroup flush>
            <MRow
                v-for="x in METHODS"
                :key="x.m"
                :icon="x.i"
                :color="x.c"
                :title="$tr(x.m)"
                style="--row-inset: 58px"
                @click="method = x.m"
            >
                <template #trailing
                    ><span
                        class="grid size-[22px] place-items-center rounded-full border-2 transition"
                        :class="
                            method === x.m
                                ? 'border-[#0071e3] bg-[#0071e3]'
                                : 'border-[#d4d4d4]'
                        "
                        ><Check
                            v-if="method === x.m"
                            :size="13"
                            :stroke-width="4"
                            color="#fff" /></span
                ></template>
            </MRow>
        </MGroup>
        <div v-if="isMomo" class="space-y-3 px-4 pt-4">
            <div>
                <label
                    for="pay-tx"
                    class="mb-1.5 block text-[13px] font-medium text-[#44474e]"
                    >{{ $t('Transaction ID') }}</label
                ><input
                    id="pay-tx"
                    v-model="txId"
                    autocapitalize="characters"
                    :placeholder="$t('e.g. MP261209.1234.A56789')"
                    class="h-12 w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none placeholder:text-[#5c5f66] focus:bg-[#e1e3e8]"
                />
            </div>
            <div>
                <label
                    for="pay-ph"
                    class="mb-1.5 block text-[13px] font-medium text-[#44474e]"
                    >{{ $t('Phone number that paid') }}</label
                ><input
                    id="pay-ph"
                    v-model="payerPhone"
                    type="tel"
                    inputmode="tel"
                    autocomplete="tel"
                    placeholder="+237 6XX XX XX XX"
                    class="h-12 w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] tabular-nums outline-none placeholder:text-[#5c5f66] focus:bg-[#e1e3e8]"
                />
            </div>
        </div>
        <div class="px-4 pt-5">
            <button
                class="flex h-12 w-full items-center justify-center rounded-2xl bg-[#0071e3] text-[15px] font-medium text-white disabled:opacity-60"
                :disabled="busy || !momoOk"
                @click="confirm"
            >
                <span
                    v-if="busy"
                    class="size-5 animate-spin rounded-full border-[2.5px] border-white/40 border-t-white"
                />
                <span v-else>{{
                    tenantView ? $t('Pay :a', { a: formatFCFA(amount) }) : $t('Confirm payment')
                }}</span>
            </button>
        </div>
    </div>
</template>

<style scoped>
.m-pop {
    animation: pop 0.55s cubic-bezier(0.32, 1.6, 0.5, 1) both 0.1s;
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
