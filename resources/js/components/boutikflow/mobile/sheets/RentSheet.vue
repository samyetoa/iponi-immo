<script setup lang="ts">
import { trans, transChoice } from 'laravel-vue-i18n';
import { ChevronLeft, Search, X } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import { closeSheet, vibrate } from '../nav';
import { TODAY } from '../../shared';
import type { BillingCycle } from '../../types';
import {
    formatFCFA,
    useBoutikFlowStore,
    visibleComplexes,
} from '../../useBoutikFlowStore';

// New lease: same capabilities as the desktop "Rent a Shop" drawer.
const props = defineProps<{ shopId?: string }>();
const { availableShops, state, createLease, closeShopDrawer, pushToast } =
    useBoutikFlowStore();

const CYCLES: BillingCycle[] = ['Monthly', 'Quarterly', 'Yearly'];
const form = reactive({
    customer: '__new',
    businessName: '',
    contactName: '',
    phone: '',
    email: '',
    language: 'en' as 'en' | 'fr',
    activity: '',
    cycle: 'Monthly' as BillingCycle,
    startDate: TODAY,
});

// One entry per selected shop, each with its own rent, deposit and months paid upfront
const picks = reactive<
    Record<string, { rent: number; deposit: number; months: number }>
>({});
const selected = computed(() =>
    availableShops.value.filter((s) => picks[s.id]),
);
const firstInvoice = computed(() =>
    selected.value.reduce(
        (a, s) => a + picks[s.id]!.rent * picks[s.id]!.months,
        0,
    ),
);

const zoneFilter = ref('all');
const query = ref('');
const matches = computed(() => {
    const q = query.value.trim().toLowerCase();
    return availableShops.value.filter(
        (s) =>
            !picks[s.id] &&
            (zoneFilter.value === 'all' || s.complexId === zoneFilter.value) &&
            (!q ||
                `${s.code} ${s.block} ${s.floor} ${s.complexName}`
                    .toLowerCase()
                    .includes(q)),
    );
});
const minMonths = (id: string) =>
    availableShops.value.find((s) => s.id === id)?.minMonths ?? 3;

function toggle(id: string) {
    vibrate(5);
    if (picks[id]) {
        delete picks[id];
        return;
    }
    const s = availableShops.value.find((x) => x.id === id);
    if (s)
        picks[id] = {
            rent: s.monthlyRent,
            deposit: s.monthlyRent * 2,
            months: s.minMonths ?? 3,
        };
}
const first = props.shopId ?? availableShops.value[0]?.id;
if (first) toggle(first);

const valid = computed(
    () =>
        selected.value.length > 0 &&
        selected.value.every(
            (s) => picks[s.id]!.rent > 0 && picks[s.id]!.months > 0,
        ) &&
        (form.customer !== '__new' ||
            form.contactName.trim() !== '') &&
        form.activity.trim() !== '' &&
        !!form.startDate,
);

function submit() {
    if (!valid.value) return;
    let tenantId: string | null =
        form.customer === '__new' ? null : form.customer;
    for (const s of selected.value) {
        const p = picks[s.id]!;
        // The first lease creates the tenant; the next ones reuse it.
        tenantId = createLease({
            shopId: s.id,
            existingTenantId: tenantId,
            newTenant: tenantId
                ? undefined
                : {
                      businessName: form.businessName,
                      contactName: form.contactName,
                      phone: form.phone,
                      email: form.email,
                      category: 'Retail',
                      language: form.language,
                  },
            monthlyRent: p.rent,
            billingCycle: form.cycle,
            startDate: form.startDate,
            securityDeposit: p.deposit,
            activity: form.activity,
            monthsUpfront: p.months,
            silent: true,
        });
        if (!tenantId) return;
    }
    const n = selected.value.length;
    closeSheet();
    closeShopDrawer();
    pushToast(
        n === 1 ? 'Lease activated' : trans(':a leases activated', { a: String(n) }),
        transChoice(':a invoice issued.|:a invoices issued.', n, { a: String(n) }),
        'indigo',
    );
}

// M3 filled text field
const field =
    'h-12 w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none transition-colors focus:bg-[#e1e3e8] placeholder:text-[#5c5f66]';
const label = 'mb-1.5 block text-[13px] font-medium text-[#44474e]';
</script>

<template>
    <div class="flex min-h-full flex-col">
        <!-- Top app bar, same as every page: 56px, back button in a 48px target, 17px title -->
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
                {{ $t('Rent a Shop') }}
            </h2>
        </header>

        <div class="flex-1 space-y-5 px-4 pt-2 pb-4">
            <p
                v-if="!availableShops.length"
                class="rounded-xl bg-[#fff1e6] p-3.5 text-[14px] text-[#c2410c]"
            >
                {{
                    $t(
                        'No shops are currently available. Add a new shop first.',
                    )
                }}
            </p>

            <!-- Shops -->
            <section>
                <p :class="label">
                    {{ $t('Shops to rent') }}
                    <span class="font-normal text-[#737373]"
                        >· {{ selected.length }} {{ $t('selected') }}</span
                    >
                </p>

                <div
                    class="no-scrollbar -mx-4 mb-2 flex gap-1.5 overflow-x-auto px-4"
                >
                    <button
                        v-for="z in [
                            { id: 'all', name: $t('All zones') },
                            ...visibleComplexes,
                        ]"
                        :key="z.id"
                        type="button"
                        class="h-8 shrink-0 rounded-lg px-3 text-[13px] font-medium"
                        :class="
                            zoneFilter === z.id
                                ? 'bg-[#0071e3] text-white'
                                : 'bg-white shadow-[0_0_0_1px_rgba(0,0,0,.08)]'
                        "
                        @click="zoneFilter = z.id"
                    >
                        {{ $t(z.name) }}
                    </button>
                </div>

                <div
                    class="flex h-12 items-center gap-3 rounded-xl bg-[#e9eaee] px-4 transition-colors focus-within:bg-[#e1e3e8]"
                >
                    <Search
                        :size="18"
                        :stroke-width="2.2"
                        class="shrink-0 text-[#44474e]"
                    />
                    <input
                        v-model="query"
                        autocomplete="off"
                        :placeholder="$t('Type a shop number or name…')"
                        class="min-w-0 flex-1 bg-transparent text-[16px] outline-none placeholder:text-[#5c5f66]"
                    />
                </div>

                <!-- Available shops (tap to add) -->
                <ul
                    v-if="query || matches.length"
                    class="mt-2 max-h-44 overflow-y-auto rounded-xl bg-white"
                >
                    <li
                        v-for="s in matches"
                        :key="s.id"
                        class="border-b border-[#f0f0f2] last:border-0"
                    >
                        <button
                            type="button"
                            class="m-ripple flex min-h-12 w-full items-center justify-between gap-3 px-3.5 py-2 text-left"
                            @click="
                                toggle(s.id);
                                query = '';
                            "
                        >
                            <span class="min-w-0 truncate text-[14px]"
                                ><b class="font-semibold">{{ s.code }}</b> <span
                                    class="text-[#737373]"
                                    >· {{ s.areaSqm }} m² ·
                                    {{ s.complexName }}</span
                                ></span
                            >
                            <span
                                class="shrink-0 text-[12.5px] text-[#737373] tabular-nums"
                                >{{ formatFCFA(s.monthlyRent) }}</span
                            >
                        </button>
                    </li>
                    <li
                        v-if="!matches.length"
                        class="px-3.5 py-3 text-center text-[13px] text-[#737373]"
                    >
                        {{ $t('No available shop matches.') }}
                    </li>
                </ul>

                <!-- Selected shops -->
                <div
                    v-for="s in selected"
                    :key="s.id"
                    class="mt-2.5 rounded-xl bg-white p-3.5"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="min-w-0 truncate text-[14px]"
                            ><b class="font-semibold">{{ s.code }}</b> <span
                                class="text-[#737373]"
                                >· {{ s.areaSqm }} m² ·
                                {{ s.complexName }}</span
                            ></span
                        >
                        <button
                            type="button"
                            class="m-ripple grid size-8 shrink-0 place-items-center rounded-full text-[#737373]"
                            :aria-label="$t('Remove')"
                            @click="toggle(s.id)"
                        >
                            <X :size="18" />
                        </button>
                    </div>
                    <div class="mt-2.5 grid grid-cols-3 gap-2">
                        <label
                            ><span
                                class="mb-1 block text-[11px] text-[#737373]"
                                >{{ $t('Months to pay') }}</span
                            ><input
                                v-model.number="picks[s.id]!.months"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                :class="field"
                                class="!h-11 tabular-nums"
                        /></label>
                        <label
                            ><span
                                class="mb-1 block text-[11px] text-[#737373]"
                                >{{ $t('Monthly rent') }}</span
                            ><input
                                v-model.number="picks[s.id]!.rent"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                :class="field"
                                class="!h-11 tabular-nums"
                        /></label>
                        <label
                            ><span
                                class="mb-1 block text-[11px] text-[#737373]"
                                >{{ $t('Security deposit') }}</span
                            ><input
                                v-model.number="picks[s.id]!.deposit"
                                type="number"
                                inputmode="numeric"
                                min="0"
                                :class="field"
                                class="!h-11 tabular-nums"
                        /></label>
                    </div>
                    <p
                        class="mt-2 text-[12px]"
                        :class="
                            picks[s.id]!.months < minMonths(s.id)
                                ? 'text-[#c2410c]'
                                : 'text-[#737373]'
                        "
                    >
                        {{
                            $t('Shop minimum: :a months', {
                                a: String(minMonths(s.id)),
                            })
                        }}<template
                            v-if="picks[s.id]!.months < minMonths(s.id)"
                        >
                            · {{ $t('negotiated') }}</template
                        >
                        · {{ $t('Due now') }}
                        <b class="tabular-nums">{{
                            formatFCFA(picks[s.id]!.rent * picks[s.id]!.months)
                        }}</b>
                    </p>
                </div>
            </section>

            <!-- Customer -->
            <section>
                <label :class="label" for="rent-customer">{{
                    $t('Customer')
                }}</label>
                <select
                    id="rent-customer"
                    v-model="form.customer"
                    :class="field"
                >
                    <option value="__new">
                        {{ $t('+ Create new customer') }}
                    </option>
                    <option
                        v-for="t in state.tenants"
                        :key="t.id"
                        :value="t.id"
                    >
                        {{ t.contactName }} · {{ t.phone }}
                    </option>
                </select>
                <div
                    v-if="form.customer === '__new'"
                    class="mt-2 grid grid-cols-2 gap-2"
                >
                    <input
                        v-model="form.contactName"
                        :placeholder="$t('Tenant name')"
                        :class="field"
                        class="col-span-2"
                    />
                    <input
                        v-model="form.businessName"
                        :placeholder="$t('Company (optional)')"
                        :class="field"
                    />
                    <input
                        v-model="form.phone"
                        type="tel"
                        inputmode="tel"
                        :placeholder="$t('Phone')"
                        :class="field"
                    />
                    <input
                        v-model="form.email"
                        type="email"
                        inputmode="email"
                        :placeholder="$t('Email')"
                        :class="field"
                        class="col-span-2"
                    />
                    <select
                        v-model="form.language"
                        :aria-label="$t('Notification language')"
                        :class="field"
                        class="col-span-2"
                    >
                        <option value="en">
                            {{ $t('Notify in English') }}
                        </option>
                        <option value="fr">
                            {{ $t('Notify in French') }}
                        </option>
                    </select>
                </div>
            </section>

            <!-- Billing cycle -->
            <section>
                <p :class="label">{{ $t('Billing cycle') }}</p>
                <div class="grid grid-cols-3 gap-2">
                    <button
                        v-for="c in CYCLES"
                        :key="c"
                        type="button"
                        class="h-11 rounded-xl text-[14px] font-semibold transition"
                        :class="
                            form.cycle === c
                                ? 'bg-[#0071e3]/10 text-[#0071e3] shadow-[inset_0_0_0_1.5px_#0071e3]'
                                : 'bg-white shadow-[0_0_0_1px_rgba(0,0,0,.08)]'
                        "
                        @click="form.cycle = c"
                    >
                        {{ $t(c) }}
                    </button>
                </div>
            </section>

            <!-- Activity -->
            <section>
                <label :class="label" for="rent-activity">{{
                    $t('Activity in the shop')
                }}</label>
                <input
                    id="rent-activity"
                    v-model="form.activity"
                    maxlength="150"
                    :placeholder="$t('e.g. Clothing, Phone repair, Restaurant')"
                    :class="field"
                />
            </section>

            <!-- Start date -->
            <section>
                <label :class="label" for="rent-start">{{
                    $t('Start date')
                }}</label>
                <input
                    id="rent-start"
                    v-model="form.startDate"
                    type="date"
                    :class="field"
                />
            </section>
        </div>

        <!-- Sticky footer: first invoice + submit -->
        <div
            class="sticky bottom-0 border-t border-black/5 bg-[#f5f5f7] px-4 pt-3 pb-3"
        >
            <div
                class="mb-2.5 flex items-center justify-between rounded-xl bg-[#0071e3]/10 px-3.5 py-2.5 text-[14px] text-[#0b4f9c]"
            >
                <span>{{
                    $t(
                        selected.length > 1
                            ? 'First invoices (:a shops)'
                            : 'First invoice',
                        { a: String(selected.length) },
                    )
                }}</span>
                <b class="tabular-nums">{{ formatFCFA(firstInvoice) }}</b>
            </div>
            <button
                class="m-ripple h-12 w-full rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white disabled:opacity-40"
                :disabled="!valid"
                @click="submit"
            >
                {{
                    selected.length > 1
                        ? $t('Create :a leases', { a: String(selected.length) })
                        : $t('Create Lease')
                }}
            </button>
        </div>
    </div>
</template>
