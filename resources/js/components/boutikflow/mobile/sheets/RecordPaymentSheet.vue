<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { Banknote, ChevronLeft, Hash, Phone, Store, User } from '@lucide/vue';
import IconField from '../../IconField.vue';
import { METHOD_ICON } from '../../paymentIcons';
import CollectorSelect from '../../CollectorSelect.vue';
import { computed, ref, watch } from 'vue';
import { closeSheet, vibrate } from '../nav';
import { TODAY, formatDate } from '../../shared';
import type { PaymentMethod } from '../../types';
import {
    allocatePayment,
    formatFCFA,
    useBoutikFlowStore,
} from '../../useBoutikFlowStore';

// Record payment: same capabilities as the desktop modal (tenant → shop → amount → how it is applied → method → reference).
const props = defineProps<{ tenantId?: string }>();
const { state, getTenantById, recordTenantPayment, pushToast } =
    useBoutikFlowStore();

const METHODS: PaymentMethod[] = ['Cash', 'Mobile Money', 'Bank Transfer'];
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

const tenantId = ref(
    props.tenantId && debtors.value.some((d) => d.id === props.tenantId)
        ? props.tenantId
        : (debtors.value[0]?.id ?? ''),
);
const shopId = ref(''); // '' = all of the tenant's shops
const amount = ref<number | ''>('');
const method = ref<PaymentMethod>('Cash');
const reference = ref('');
const payerPhone = ref('');
const collector = ref('');
const isMomo = computed(() => method.value === 'Mobile Money');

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
const lateDays = (due: string) =>
    Math.max(0, Math.round((Date.parse(TODAY) - Date.parse(due)) / 86400000));
const momoOk = computed(
    () =>
        !isMomo.value ||
        (reference.value.trim().length >= 4 &&
            payerPhone.value.replace(/\D/g, '').length >= 8),
);
const canSubmit = computed(
    () =>
        debtors.value.length > 0 &&
        paying.value > 0 &&
        surplus.value === 0 &&
        momoOk.value,
);

watch(tenantId, () => {
    shopId.value = '';
    amount.value = '';
});
watch(shopId, () => {
    amount.value = '';
});

function submit() {
    if (!tenantId.value || paying.value <= 0)
        return pushToast('Enter the amount received', undefined, 'amber');
    if (surplus.value > 0)
        return pushToast(
            'Amount is above what the tenant owes',
            trans('Maximum is :a', { a: formatFCFA(totalOwed.value) }),
            'amber',
        );
    recordTenantPayment({
        tenantId: tenantId.value,
        shopId: shopId.value || undefined,
        amount: paying.value,
        paymentMethod: method.value,
        referenceId: method.value === 'Cash' ? '' : reference.value,
        payerPhone: isMomo.value ? payerPhone.value : undefined,
        collectorId: collector.value || undefined,
    });
    vibrate(30);
    closeSheet();
}

const field =
    'h-12 w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none transition-colors focus:bg-[#e1e3e8] placeholder:text-[#5c5f66]';
const label = 'mb-1.5 block text-[13px] font-medium text-[#44474e]';
</script>

<template>
    <div class="flex min-h-full flex-col">
        <!-- Top app bar -->
        <header
            class="sticky top-0 z-10 flex h-14 shrink-0 items-center gap-1 bg-[#f5f5f7] pr-1 pl-1"
        >
            <button
                :aria-label="$t('Close')"
                class="m-ripple grid size-12 shrink-0 place-items-center rounded-full"
                @click="closeSheet"
            >
                <ChevronLeft :size="24" :stroke-width="2" />
            </button>
            <h2
                class="min-w-0 flex-1 truncate pl-1 text-[17px] leading-6 font-semibold text-[#171717]"
            >
                {{ $t('Record Payment') }}
            </h2>
        </header>

        <p
            v-if="!debtors.length"
            class="mx-4 mt-4 rounded-2xl bg-white p-6 text-center text-[14px] text-[#737373]"
        >
            {{ $t('No tenant owes anything right now.') }}
        </p>

        <div v-else class="flex-1 space-y-5 px-4 pt-1 pb-4">
            <p class="text-[13px] text-[#737373]">
                {{ $t("Applied to the tenant's oldest invoices first") }}
            </p>

            <section>
                <label :class="label" for="rp-tenant">{{ $t('Tenant') }}</label>
                <IconField :icon="User"><select id="rp-tenant" v-model="tenantId" :class="field">
                    <option v-for="d in debtors" :key="d.id" :value="d.id">
                        {{ d.name }}
                    </option>
                </select></IconField>
            </section>

            <section>
                <label :class="label" for="rp-shop">{{ $t('Shop') }}</label>
                <IconField :icon="Store"><select id="rp-shop" v-model="shopId" :class="field">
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
                    class="mt-1.5 text-[12px] text-[#737373]"
                >
                    {{
                        $t(
                            'This tenant rents :a shops. Each shop has its own invoices.',
                            { a: String(shops.length) },
                        )
                    }}
                </p>
            </section>

            <!-- Outstanding -->
            <section class="rounded-2xl bg-white p-4">
                <p class="text-[12px] text-[#737373]">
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
                <p
                    class="mt-0.5 text-[26px] leading-8 font-bold tracking-tight tabular-nums"
                >
                    {{ formatFCFA(totalOwed) }}
                </p>
                <p class="text-[12px] text-[#737373] tabular-nums">
                    {{
                        $t('outstanding on :a invoice(s)', {
                            a: String(invoices.length),
                        })
                    }}
                </p>
            </section>

            <!-- Amount -->
            <section>
                <label :class="label" for="rp-amount">{{
                    $t('Amount (FCFA)')
                }}</label>
                <IconField :icon="Banknote"><input
                    id="rp-amount"
                    v-model.number="amount"
                    type="number"
                    inputmode="numeric"
                    min="1"
                    :max="totalOwed"
                    :class="field"
                    class="tabular-nums"
                /></IconField>
                <div class="mt-2 flex gap-2">
                    <button
                        type="button"
                        class="h-9 rounded-lg bg-white px-3.5 text-[13px] font-semibold shadow-[0_0_0_1px_rgba(0,0,0,.1)] transition-colors active:bg-black/5"
                        @click="amount = totalOwed"
                    >
                        {{ $t('Full balance') }}
                    </button>
                    <button
                        type="button"
                        class="h-9 rounded-lg bg-white px-3.5 text-[13px] font-semibold shadow-[0_0_0_1px_rgba(0,0,0,.1)] transition-colors active:bg-black/5"
                        @click="amount = Math.round(totalOwed / 2)"
                    >
                        50%
                    </button>
                </div>
                <p
                    v-if="surplus > 0"
                    class="mt-2 text-[12.5px] font-medium text-[#ef4444]"
                >
                    {{
                        $t('This is :a more than the tenant owes.', {
                            a: String(formatFCFA(surplus)),
                        })
                    }}
                </p>
            </section>

            <!-- How it will be applied -->
            <section v-if="invoices.length">
                <p :class="label">{{ $t('How it will be applied') }}</p>
                <ul
                    class="divide-y divide-[#f0f0f2] overflow-hidden rounded-2xl bg-white"
                >
                    <li
                        v-for="i in invoices"
                        :key="i.id"
                        class="flex items-center justify-between gap-3 px-3.5 py-2.5"
                        :class="applyTo(i.id) ? 'bg-[#0071e3]/[.06]' : ''"
                    >
                        <div class="min-w-0">
                            <p
                                class="truncate text-[13.5px] font-medium tabular-nums"
                            >
                                {{ i.invoiceNumber }}
                                <span class="font-normal text-[#a3a3a3]"
                                    >· {{ i.shopCode }}</span
                                >
                            </p>
                            <p class="text-[12px] text-[#737373]">
                                {{ $tr(i.periodLabel) }} ·
                                {{
                                    $t('due :a', {
                                        a: String(formatDate(i.dueDate)),
                                    })
                                }}<span
                                    v-if="lateDays(i.dueDate)"
                                    class="font-medium text-[#ef4444]"
                                >
                                    · {{ lateDays(i.dueDate) }}d
                                    {{ $t('late') }}</span
                                >
                            </p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p
                                class="text-[13.5px] tabular-nums"
                                :class="
                                    applyTo(i.id)
                                        ? 'font-semibold text-[#65a30d]'
                                        : 'text-[#737373]'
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
                                class="text-[11.5px] tabular-nums"
                                :class="
                                    applyTo(i.id) >= balance(i)
                                        ? 'text-[#65a30d]'
                                        : 'text-[#c2410c]'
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
                <p v-if="applied" class="mt-2 text-[12px] text-[#737373]">
                    {{
                        $t(
                            'Covers :a invoice(s). One receipt is issued per invoice.',
                            { a: String(plan.length) },
                        )
                    }}
                </p>
            </section>

            <CollectorSelect v-model="collector" />

            <!-- Method -->
            <section>
                <p :class="label">{{ $t('Payment method') }}</p>
                <div class="grid grid-cols-3 gap-2">
                    <button
                        v-for="m in METHODS"
                        :key="m"
                        type="button"
                        class="min-h-11 rounded-xl px-1.5 text-[13px] font-semibold transition"
                        :class="
                            method === m
                                ? 'bg-[#0071e3]/10 text-[#0071e3] shadow-[inset_0_0_0_1.5px_#0071e3]'
                                : 'bg-white shadow-[0_0_0_1px_rgba(0,0,0,.08)]'
                        "
                        @click="method = m"
                    >
                        <component :is="METHOD_ICON[m]" class="mr-1 -mt-0.5 inline h-4 w-4" />{{ $t(m) }}
                    </button>
                </div>
            </section>

            <!-- Reference / Mobile Money details -->
            <section v-if="method !== 'Cash'">
                <label :class="label" for="rp-ref"
                    >{{ isMomo ? $t('Transaction ID') : $t('Reference ID')
                    }}<span v-if="isMomo" class="text-[#ef4444]">
                        *</span
                    ></label
                >
                <IconField :icon="Hash"><input
                    id="rp-ref"
                    v-model="reference"
                    :class="field"
                    :placeholder="
                        isMomo
                            ? $t('e.g. MP261209.1234.A56789')
                            : $t('e.g. MOMO-20261209-1234')
                    "
                    autocapitalize="characters"
                /></IconField>
            </section>
            <section v-if="isMomo">
                <label :class="label" for="rp-phone"
                    >{{ $t('Phone number that paid')
                    }}<span class="text-[#ef4444]"> *</span></label
                >
                <IconField :icon="Phone"><input
                    id="rp-phone"
                    v-model="payerPhone"
                    type="tel"
                    inputmode="tel"
                    autocomplete="tel"
                    placeholder="+237 6XX XX XX XX"
                    :class="field"
                    class="tabular-nums"
                /></IconField>
                <p class="mt-1.5 text-[12px] text-[#737373]">
                    {{ $t('Required for Mobile Money payments.') }}
                </p>
            </section>
        </div>

        <!-- Sticky footer -->
        <div
            v-if="debtors.length"
            class="sticky bottom-0 border-t border-black/5 bg-[#f5f5f7] px-4 pt-3 pb-3"
        >
            <button
                class="m-ripple h-12 w-full rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white disabled:opacity-40"
                :disabled="!canSubmit"
                @click="submit"
            >
                {{ $t('Confirm & Issue Receipt') }}
            </button>
        </div>
    </div>
</template>
