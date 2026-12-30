<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { Banknote, Hash, LoaderCircle, Phone, Store, User } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useSubmitLock } from './useSubmitLock';
import { TODAY, btnPrimary, formatDate, inputCls, labelCls } from './shared';
import IconField from './IconField.vue';
import { METHOD_ICON } from './paymentIcons';
import CollectorSelect from './CollectorSelect.vue';
import SlideOver from './SlideOver.vue';
import type { PaymentMethod } from './types';
import {
    allocatePayment,
    formatFCFA,
    useBoutikFlowStore,
} from './useBoutikFlowStore';

const open = defineModel<boolean>({ required: true });
const { state, getTenantById, recordTenantPayment, pushToast } =
    useBoutikFlowStore();

const METHODS: PaymentMethod[] = ['Cash', 'Mobile Money', 'Bank Transfer'];
const tenantId = ref('');
const shopId = ref(''); // '' = all of the tenant's shops
const amount = ref<number | ''>('');
const method = ref<PaymentMethod>('Cash');
const reference = ref('');
const payerPhone = ref('');
const collector = ref('');
const momoOk = computed(
    () =>
        method.value !== 'Mobile Money' ||
        (reference.value.trim().length >= 4 &&
            payerPhone.value.replace(/\D/g, '').length >= 8),
);

const balance = (i: { amountDue: number; amountPaid: number }) =>
    Math.max(0, i.amountDue - i.amountPaid);

/** Tenants who currently owe something, with the total. */
const debtors = computed(() => {
    const m = new Map<string, number>();
    for (const i of state.invoices)
        if (balance(i) > 0)
            m.set(i.tenantId, (m.get(i.tenantId) ?? 0) + balance(i));
    return [...m]
        .map(([id, owed]) => ({
            id,
            owed,
            name: getTenantById(id)?.contactName ?? '—',
        }))
        .sort((a, b) => a.name.localeCompare(b.name));
});
/** The tenant's shops that have something to pay, with what each owes. */
const shops = computed(() => {
    const m = new Map<string, { id: string; code: string; owed: number }>();
    for (const i of state.invoices) {
        if (i.tenantId !== tenantId.value || balance(i) <= 0) continue;
        const e = m.get(i.shopId) ?? {
            id: i.shopId,
            code: i.shopCode,
            owed: 0,
        };
        e.owed += balance(i);
        m.set(i.shopId, e);
    }
    return [...m.values()].sort((a, b) => a.code.localeCompare(b.code));
});
const invoices = computed(() =>
    state.invoices
        .filter(
            (i) =>
                i.tenantId === tenantId.value &&
                (!shopId.value || i.shopId === shopId.value) &&
                balance(i) > 0,
        )
        .sort((a, b) => (a.dueDate < b.dueDate ? -1 : 1)),
);
const totalOwed = computed(() =>
    invoices.value.reduce((a, i) => a + balance(i), 0),
);

const paying = computed(() => Number(amount.value) || 0);
const plan = computed(() => allocatePayment(invoices.value, paying.value));
const applyTo = (id: string) =>
    plan.value.find((p) => p.invoice.id === id)?.apply ?? 0;
const applied = computed(() => plan.value.reduce((a, p) => a + p.apply, 0));
const surplus = computed(() => Math.max(0, paying.value - totalOwed.value));

watch(open, (o) => {
    if (!o) return;
    tenantId.value = debtors.value[0]?.id ?? '';
    shopId.value = '';
    amount.value = '';
    method.value = 'Cash';
    reference.value = '';
    payerPhone.value = '';
});
watch(tenantId, () => {
    shopId.value = '';
    amount.value = '';
});
watch(shopId, () => {
    amount.value = '';
});

const { locked, run, unlock } = useSubmitLock();
watch(open, () => unlock());
const submit = () => {
    if (locked.value) return;
    if (!tenantId.value || paying.value <= 0) {
        pushToast('Enter the amount received', undefined, 'amber');
        return;
    }
    if (surplus.value > 0) {
        pushToast(
            'Amount is above what the tenant owes',
            trans('Maximum is :a', { a: formatFCFA(totalOwed.value) }),
            'amber',
        );
        return;
    }
    run(() => recordTenantPayment({
        tenantId: tenantId.value,
        shopId: shopId.value || undefined,
        amount: paying.value,
        paymentMethod: method.value,
        referenceId: method.value === 'Cash' ? '' : reference.value,
        payerPhone:
            method.value === 'Mobile Money' ? payerPhone.value : undefined,
        collectorId: collector.value || undefined,
    }));
    open.value = false;
};

const lateDays = (due: string) =>
    Math.max(0, Math.round((Date.parse(TODAY) - Date.parse(due)) / 86400000));
</script>

<template>
    <SlideOver
        :open="open"
        :title="$t('Record Payment')"
        :subtitle="$t('Applied to the tenant\'s oldest invoices first')"
        @close="open = false"
    >
        <p
            v-if="!debtors.length"
            class="rounded-xl bg-slate-50 p-6 text-center text-[13px] text-slate-500"
        >
            {{ $t('No tenant owes anything right now.') }}
        </p>
        <form
            v-else
            id="record-pay-form"
            class="space-y-5"
            @submit.prevent="submit"
        >
            <div>
                <label :class="labelCls">{{ $t('Tenant') }}</label>
                <IconField :icon="User"><select v-model="tenantId" :class="inputCls">
                    <option v-for="d in debtors" :key="d.id" :value="d.id">
                        {{ d.name }}
                    </option>
                </select></IconField>
            </div>
            <div>
                <label :class="labelCls">{{ $t('Shop') }}</label>
                <IconField :icon="Store"><select v-model="shopId" :class="inputCls">
                    <option value="">
                        {{
                            shops.length > 1
                                ? $t('All shops (oldest invoice first)')
                                : $t('All')
                        }}
                    </option>
                    <option v-for="s in shops" :key="s.id" :value="s.id">
                        {{ $t('Shop :a', { a: s.code }) }} ·
                        {{ formatFCFA(s.owed) }}
                    </option>
                </select></IconField>
                <p
                    v-if="shops.length > 1"
                    class="mt-1.5 text-xs text-slate-500"
                >
                    {{
                        $t(
                            'This tenant rents :a shops. Each shop has its own invoices.',
                            { a: String(shops.length) },
                        )
                    }}
                </p>
            </div>

            <div class="rounded-xl bg-slate-50 p-4">
                <p class="text-xs text-slate-500">
                    {{ getTenantById(tenantId)?.contactName
                    }}<template v-if="shopId">
                        ·
                        {{
                            $t('Shop :a', {
                                a:
                                    shops.find((s) => s.id === shopId)?.code ??
                                    '',
                            })
                        }}</template
                    >
                </p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ formatFCFA(totalOwed) }}
                </p>
                <p class="text-xs text-slate-500 tabular-nums">
                    {{
                        $t('outstanding on :a invoice(s)', {
                            a: String(invoices.length),
                        })
                    }}
                </p>
            </div>

            <div>
                <label :class="labelCls">{{ $t('Amount (FCFA)') }}</label>
                <IconField :icon="Banknote"><input
                    v-model.number="amount"
                    type="number"
                    min="1"
                    :max="totalOwed"
                    required
                    :class="inputCls"
                    class="tabular-nums"
                /></IconField>
                <div class="mt-2 flex gap-2">
                    <button
                        type="button"
                        class="rounded-xl border border-slate-200 px-3 py-1 text-xs font-semibold hover:border-bf-accent"
                        @click="amount = totalOwed"
                    >
                        {{ $t('Full balance') }}
                    </button>
                    <button
                        type="button"
                        class="rounded-xl border border-slate-200 px-3 py-1 text-xs font-semibold hover:border-bf-accent"
                        @click="amount = Math.round(totalOwed / 2)"
                    >
                        50%
                    </button>
                </div>
                <p
                    v-if="surplus > 0"
                    class="mt-2 text-xs font-medium text-rose-600"
                >
                    {{
                        $t('This is :a more than the tenant owes.', {
                            a: String(formatFCFA(surplus)),
                        })
                    }}
                </p>
            </div>

            <div v-if="invoices.length">
                <label :class="labelCls">{{
                    $t('How it will be applied')
                }}</label>
                <ul
                    class="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200"
                >
                    <li
                        v-for="i in invoices"
                        :key="i.id"
                        class="flex items-center justify-between gap-3 px-3.5 py-2.5 text-[13px]"
                        :class="applyTo(i.id) ? 'bg-blue-50/60' : ''"
                    >
                        <div class="min-w-0">
                            <p
                                class="truncate font-medium text-slate-900 tabular-nums"
                            >
                                {{ i.invoiceNumber }}
                                <span class="font-normal text-slate-400"
                                    >· {{ i.shopCode }}</span
                                >
                            </p>
                            <p class="text-xs text-slate-500">
                                {{ $tr(i.periodLabel) }} ·
                                {{
                                    $t('due :a', {
                                        a: String(formatDate(i.dueDate)),
                                    })
                                }}<span
                                    v-if="lateDays(i.dueDate)"
                                    class="font-medium text-rose-600"
                                >
                                    · {{ lateDays(i.dueDate) }}d
                                    {{ $t('late') }}</span
                                >
                            </p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p
                                class="tabular-nums"
                                :class="
                                    applyTo(i.id)
                                        ? 'font-semibold text-emerald-600'
                                        : 'text-slate-500'
                                "
                            >
                                {{
                                    applyTo(i.id)
                                        ? '− ' + formatFCFA(applyTo(i.id))
                                        : formatFCFA(balance(i))
                                }}
                            </p>
                            <p
                                v-if="applyTo(i.id)"
                                class="text-xs tabular-nums"
                                :class="
                                    applyTo(i.id) >= balance(i)
                                        ? 'text-emerald-600'
                                        : 'text-amber-600'
                                "
                            >
                                {{
                                    applyTo(i.id) >= balance(i)
                                        ? $t('Settled')
                                        : $t(':a left', {
                                              a: String(
                                                  formatFCFA(
                                                      balance(i) -
                                                          applyTo(i.id),
                                                  ),
                                              ),
                                          })
                                }}
                            </p>
                        </div>
                    </li>
                </ul>
                <p v-if="applied" class="mt-2 text-xs text-slate-500">
                    {{
                        $t(
                            'Covers :a invoice(s). One receipt is issued per invoice.',
                            { a: String(plan.length) },
                        )
                    }}
                </p>
            </div>

            <CollectorSelect v-model="collector" />
            <div>
                <label :class="labelCls">{{ $t('Payment method') }}</label>
                <div class="grid grid-cols-3 gap-2">
                    <button
                        v-for="m in METHODS"
                        :key="m"
                        type="button"
                        class="rounded-xl border px-2 py-2 text-xs font-semibold transition"
                        :class="
                            method === m
                                ? 'border-bf-accent bg-blue-50 text-bf-accent'
                                : 'border-slate-200 text-slate-600 hover:bg-slate-50'
                        "
                        @click="method = m"
                    >
                        <component :is="METHOD_ICON[m]" class="mr-1 -mt-0.5 inline h-3.5 w-3.5" />{{ $t(m) }}
                    </button>
                </div>
            </div>
            <div v-if="method !== 'Cash'">
                <label :class="labelCls"
                    >{{
                        method === 'Mobile Money'
                            ? $t('Transaction ID')
                            : $t('Reference ID')
                    }}<span
                        v-if="method === 'Mobile Money'"
                        class="text-rose-500"
                    >
                        *</span
                    ></label
                >
                <IconField :icon="Hash"><input
                    v-model="reference"
                    :class="inputCls"
                    :placeholder="$t('e.g. MOMO-20261209-1234')"
                /></IconField>
            </div>
            <div v-if="method === 'Mobile Money'">
                <label :class="labelCls"
                    >{{ $t('Phone number that paid')
                    }}<span class="text-rose-500"> *</span></label
                >
                <IconField :icon="Phone"><input
                    v-model="payerPhone"
                    type="tel"
                    :class="inputCls"
                    placeholder="+237 6XX XX XX XX"
                /></IconField>
            </div>
        </form>
        <template #footer>
            <button
                type="submit"
                form="record-pay-form"
                :class="btnPrimary"
                class="w-full !rounded-xl"
                :disabled="
                    !debtors.length || paying <= 0 || surplus > 0 || !momoOk || locked
                "
            >
                <LoaderCircle v-if="locked" class="h-4 w-4 animate-spin" />
                {{ $t('Confirm & Issue Receipt') }}
            </button>
        </template>
    </SlideOver>
</template>
