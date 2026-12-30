<script setup lang="ts">
import { Banknote, Hash, LoaderCircle, Phone } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import { useSubmitLock } from './useSubmitLock';
import { btnPrimary, formatDate, inputCls, labelCls } from './shared';
import IconField from './IconField.vue';
import { METHOD_ICON } from './paymentIcons';
import CollectorSelect from './CollectorSelect.vue';
import SlideOver from './SlideOver.vue';
import type { PaymentMethod } from './types';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const {
    activeInvoiceForPayment: invoice,
    closePaymentDrawer,
    recordPayment,
    getTenantById,
    role,
} = useBoutikFlowStore();

const methods: PaymentMethod[] = ['Cash', 'Mobile Money', 'Bank Transfer'];
const form = reactive({
    amount: 0,
    method: 'Mobile Money' as PaymentMethod,
    ref: '',
    phone: '',
    collector: '',
});
const momoOk = computed(
    () =>
        form.method !== 'Mobile Money' ||
        (form.ref.trim().length >= 4 &&
            form.phone.replace(/\D/g, '').length >= 8),
);
const balance = computed(() =>
    invoice.value ? invoice.value.amountDue - invoice.value.amountPaid : 0,
);

watch(invoice, (i) => {
    if (i) {
        form.amount = i.amountDue - i.amountPaid;
        form.ref = '';
        form.phone = '';
    }
});

const { locked, run, unlock } = useSubmitLock();
watch(invoice, () => unlock());
const submit = () => {
    const inv = invoice.value;
    if (!inv) return;
    run(() => recordPayment({
        invoiceId: inv.id,
        amount: form.amount,
        paymentMethod: form.method,
        referenceId: form.method === 'Cash' ? '' : form.ref,
        payerPhone: form.method === 'Mobile Money' ? form.phone : undefined,
        collectorId: form.collector || undefined,
    }));
};
</script>

<template>
    <SlideOver
        :open="!!invoice"
        :title="$tr(role === 'manager' ? 'Record Payment' : 'Pay Bill')"
        :subtitle="
            invoice ? $t(':a · Shop :b', { a: String(invoice.invoiceNumber), b: String(invoice.shopCode) }) : ''
        "
        @close="closePaymentDrawer"
    >
        <form
            v-if="invoice"
            id="pay-form"
            class="space-y-5"
            @submit.prevent="submit"
        >
            <div class="rounded-xl bg-slate-50 p-4">
                <p class="text-xs text-slate-500">
                    {{ getTenantById(invoice.tenantId)?.contactName }} ·
                    {{ $tr(invoice.periodLabel) }}
                </p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ formatFCFA(balance) }}
                </p>
                <p class="text-xs text-slate-500 tabular-nums">
                    {{ $t('outstanding · due :a', { a: formatDate(invoice.dueDate) }) }}
                </p>
            </div>
            <div>
                <label :class="labelCls">{{ $t('Amount (FCFA)') }}</label>
                <IconField :icon="Banknote"><input
                    v-model.number="form.amount"
                    type="number"
                    min="1"
                    :max="balance"
                    required
                    :class="inputCls"
                    class="tabular-nums"
                /></IconField>
                <div class="mt-2 flex gap-2">
                    <button
                        type="button"
                        class="rounded-full border border-slate-200 px-3 py-1 text-xs font-semibold hover:border-bf-accent"
                        @click="form.amount = balance"
                    >
                        {{ $t('Full balance') }}
                    </button>
                    <button
                        type="button"
                        class="rounded-full border border-slate-200 px-3 py-1 text-xs font-semibold hover:border-bf-accent"
                        @click="form.amount = Math.round(balance / 2)"
                    >
                        50%
                    </button>
                </div>
            </div>
            <div>
                <label :class="labelCls">{{ $t('Payment method') }}</label>
                <div class="grid grid-cols-3 gap-2">
                    <button
                        v-for="m in methods"
                        :key="m"
                        type="button"
                        class="rounded-lg border px-2 py-2 text-xs font-semibold transition"
                        :class="
                            form.method === m
                                ? 'border-bf-accent bg-blue-50 text-bf-accent'
                                : 'border-slate-200 text-slate-600 hover:bg-slate-50'
                        "
                        @click="form.method = m"
                    >
                        <component :is="METHOD_ICON[m]" class="mr-1 -mt-0.5 inline h-3.5 w-3.5" />{{ $tr(m) }}
                    </button>
                </div>
            </div>
            <div v-if="form.method !== 'Cash'">
                <label :class="labelCls"
                    >{{
                        form.method === 'Mobile Money'
                            ? $t('Transaction ID')
                            : $t('Reference ID')
                    }}<span
                        v-if="form.method === 'Mobile Money'"
                        class="text-rose-500"
                    >
                        *</span
                    ></label
                >
                <IconField :icon="Hash"><input
                    v-model="form.ref"
                    :class="inputCls"
                    :placeholder="$t('e.g. MOMO-20261209-1234')"
                /></IconField>
            </div>
            <CollectorSelect v-model="form.collector" />
            <div v-if="form.method === 'Mobile Money'">
                <label :class="labelCls"
                    >{{ $t('Phone number that paid')
                    }}<span class="text-rose-500"> *</span></label
                >
                <IconField :icon="Phone"><input
                    v-model="form.phone"
                    type="tel"
                    :class="inputCls"
                    placeholder="+237 6XX XX XX XX"
                /></IconField>
            </div>
        </form>
        <template #footer>
            <button
                type="submit"
                form="pay-form"
                :class="btnPrimary"
                class="w-full"
                :disabled="!momoOk || locked"
            >
                <LoaderCircle v-if="locked" class="h-4 w-4 animate-spin" />
                {{ $t('Confirm & Issue Receipt') }}
            </button>
        </template>
    </SlideOver>
</template>
