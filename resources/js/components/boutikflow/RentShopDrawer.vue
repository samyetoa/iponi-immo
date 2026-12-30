<script setup lang="ts">
import { trans, transChoice } from 'laravel-vue-i18n';
import { CircleCheck, LoaderCircle, Search, X } from '@lucide/vue';
import { useSubmitLock } from './useSubmitLock';
import { computed, reactive, ref, watch } from 'vue';
import { TODAY, btnPrimary, inputCls, labelCls } from './shared';
import SlideOver from './SlideOver.vue';
import type { BillingCycle } from './types';
import {
    formatFCFA,
    useBoutikFlowStore,
    visibleComplexes,
} from './useBoutikFlowStore';

const {
    isRentShopModalOpen: open,
    rentShopPreselectedId,
    availableShops,
    state,
    closeRentShopModal,
    createLease,
    closeShopDrawer,
    pushToast,
} = useBoutikFlowStore();

const cycles: BillingCycle[] = ['Monthly', 'Quarterly', 'Yearly'];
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

// One entry per selected shop, each with its own rent and deposit
const picks = reactive<
    Record<
        string,
        { rent: number; deposit: number; months: number; cautionMonths: number }
    >
>({});
const selected = computed(() =>
    availableShops.value.filter((s) => picks[s.id]),
);
const mult = { Monthly: 1, Quarterly: 3, Yearly: 12 } as const;
const firstInvoice = computed(() =>
    selected.value.reduce(
        (a, s) =>
            a +
            (picks[s.id]?.rent ?? 0) * (picks[s.id]?.months ?? 1) +
            (picks[s.id]?.deposit ?? 0),
        0,
    ),
);

// Zone filter + type-ahead search (shop number, block or zone)
const zoneFilter = ref('all');
const query = ref('');
const menu = ref(false);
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
const choose = (id: string) => {
    toggle(id);
    query.value = '';
};
const toggle = (id: string) => {
    if (picks[id]) {
        delete picks[id];
        return;
    }
    const s = availableShops.value.find((x) => x.id === id);
    if (s)
        picks[id] = {
            rent: s.monthlyRent,
            deposit: s.monthlyRent * (s.cautionMonths ?? 2),
            months: s.minMonths ?? 3,
            cautionMonths: s.cautionMonths ?? 2,
        };
};

// Leases created since the panel was opened: it stays open for the next one.
const done = ref<{ tenant: string; shops: string }[]>([]);
watch(open, (isOpen) => {
    done.value = [];
    if (!isOpen) return;
    Object.keys(picks).forEach((k) => delete picks[k]);
    zoneFilter.value = 'all';
    query.value = '';
    form.activity = '';
    const first = rentShopPreselectedId.value ?? availableShops.value[0]?.id;
    if (first) toggle(first);
});

const { locked, run, unlock } = useSubmitLock(4000);
watch(open, () => unlock());
const submit = () => {
    if (!selected.value.length || !run(() => undefined)) return;
    let tenantId: string | null =
        form.customer === '__new' ? null : form.customer;
    // Read before renting: a rented shop leaves the "available" list.
    const shopCodes = selected.value.map((x) => x.code).join(', ');
    const n = selected.value.length;
    for (const s of [...selected.value]) {
        const p = picks[s.id]!;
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
        if (!tenantId) {
            unlock();
            return;
        }
    }
    const tenantName =
        state.tenants.find((t) => t.id === tenantId)?.contactName ||
        form.contactName;
    done.value.push({
        tenant: tenantName,
        shops: shopCodes,
    });
    // Ready for the next lease: no shop picked, a new tenant, same billing cycle and start date.
    Object.keys(picks).forEach((k) => delete picks[k]);
    Object.assign(form, {
        customer: '__new',
        businessName: '',
        contactName: '',
        phone: '',
        email: '',
        activity: '',
    });
    query.value = '';
    unlock();
    closeShopDrawer();
    pushToast(
        n === 1 ? 'Lease activated' : trans(':a leases activated', { a: String(n) }),
        transChoice(':a invoice issued.|:a invoices issued.', n, { a: String(n) }),
        'indigo',
    );
};
</script>

<template>
    <SlideOver
        :open="open"
        :title="$t('Rent a Shop')"
        :subtitle="$t('Create a new lease')"
        @close="closeRentShopModal"
    >
        <form id="rent-form" class="space-y-4" @submit.prevent="submit">
            <div
                v-if="done.length"
                class="flex gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-sm text-emerald-900"
                role="status"
            >
                <CircleCheck class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" />
                <div class="space-y-1">
                    <p
                        v-for="(d, i) in done"
                        :key="i"
                        class="font-semibold"
                    >
                        {{ $t('Lease created for :tenant (:shops).', { tenant: d.tenant, shops: d.shops }) }}
                    </p>
                    <p class="text-emerald-800">
                        {{ $t('You can create the next lease now: pick the shop and the tenant below. The billing cycle and start date are kept. Close this panel when you have finished.') }}
                    </p>
                </div>
            </div>
            <p
                v-if="!availableShops.length"
                class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800"
            >
                {{
                    $t(
                        'No shops are currently available. Add a new shop first.',
                    )
                }}
            </p>
            <div class="space-y-2">
                <label :class="labelCls"
                    >{{ $t('Shops to rent') }}
                    <span class="font-normal text-slate-400"
                        >· {{ selected.length }} {{ $t('selected') }}</span
                    ></label
                >
                <select
                    v-model="zoneFilter"
                    :class="inputCls"
                    :aria-label="$t('Zone')"
                >
                    <option value="all">{{ $t('All zones') }}</option>
                    <option
                        v-for="z in visibleComplexes"
                        :key="z.id"
                        :value="z.id"
                    >
                        {{ z.name }}
                    </option>
                </select>
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                    />
                    <input
                        v-model="query"
                        type="text"
                        autocomplete="off"
                        :placeholder="$t('Type a shop number or name…')"
                        :class="inputCls"
                        class="!pl-9"
                        @focus="menu = true"
                        @input="menu = true"
                        @blur="menu = false"
                        @keydown.enter.prevent="
                            matches[0] && choose(matches[0].id)
                        "
                    />
                    <ul
                        v-if="menu"
                        class="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 shadow-lg"
                    >
                        <li v-for="s in matches" :key="s.id">
                            <button
                                type="button"
                                class="flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2 text-left text-[13px] hover:bg-slate-50"
                                @mousedown.prevent="choose(s.id)"
                            >
                                <span
                                    ><b class="font-semibold text-slate-900">{{
                                        s.code
                                    }}</b> <span class="text-slate-500"
                                        >· {{ s.areaSqm }} m² ·
                                        {{ s.complexName }}</span
                                    ></span
                                ><span
                                    class="shrink-0 text-[12px] text-slate-500 tabular-nums"
                                    >{{ formatFCFA(s.monthlyRent) }}</span
                                >
                            </button>
                        </li>
                        <li
                            v-if="!matches.length"
                            class="px-3 py-3 text-center text-[12.5px] text-slate-400"
                        >
                            {{ $t('No available shop matches.') }}
                        </li>
                    </ul>
                </div>
                <div
                    v-for="s in selected"
                    :key="s.id"
                    class="rounded-xl border border-slate-200 bg-slate-50/60 p-3"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[13px]"
                            ><b class="font-semibold text-slate-900">{{
                                s.code
                            }}</b> <span class="text-slate-500"
                                >· {{ s.areaSqm }} m² ·
                                {{ s.complexName }}</span
                            ></span
                        ><button
                            type="button"
                            class="grid h-6 w-6 place-items-center rounded-xl text-slate-400 hover:bg-slate-200/70 hover:text-slate-700"
                            :aria-label="$t('Remove')"
                            @click="toggle(s.id)"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                    </div>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <div>
                            <span
                                class="mb-0.5 block text-[10.5px] text-slate-500"
                                >{{ $t('Months to pay') }}</span
                            ><input
                                v-model.number="picks[s.id]!.months"
                                type="number"
                                min="1"
                                required
                                :class="inputCls"
                                class="tabular-nums"
                            />
                        </div>
                        <div>
                            <span
                                class="mb-0.5 block text-[10.5px] text-slate-500"
                                >{{ $t('Monthly rent') }}</span
                            ><input
                                v-model.number="picks[s.id]!.rent"
                                type="number"
                                @input="
                                    picks[s.id]!.deposit =
                                        (picks[s.id]!.rent || 0) *
                                        picks[s.id]!.cautionMonths
                                "
                                min="1"
                                required
                                :class="inputCls"
                                class="tabular-nums"
                            />
                        </div>
                        <div>
                            <span
                                class="mb-0.5 block text-[10.5px] text-slate-500"
                                >{{ $t('Caution months') }}</span
                            ><input
                                v-model.number="picks[s.id]!.cautionMonths"
                                type="number"
                                min="0"
                                max="12"
                                :class="inputCls"
                                class="tabular-nums"
                                @input="
                                    picks[s.id]!.deposit =
                                        (picks[s.id]!.rent || 0) *
                                        (picks[s.id]!.cautionMonths || 0)
                                "
                            />
                        </div>
                        <div>
                            <span
                                class="mb-0.5 block text-[10.5px] text-slate-500"
                                >{{ $t('Caution amount') }}</span
                            ><input
                                v-model.number="picks[s.id]!.deposit"
                                type="number"
                                min="0"
                                :class="inputCls"
                                class="tabular-nums"
                            />
                        </div>
                    </div>
                    <p
                        class="mt-1.5 text-[11.5px]"
                        :class="
                            picks[s.id]!.months < (s.minMonths ?? 3)
                                ? 'text-amber-700'
                                : 'text-slate-500'
                        "
                    >
                        {{
                            $t('Shop minimum: :a months', {
                                a: String(s.minMonths ?? 3),
                            })
                        }}<template
                            v-if="picks[s.id]!.months < (s.minMonths ?? 3)"
                        >
                            · {{ $t('negotiated') }}</template
                        >
                        <template
                            v-if="picks[s.id]!.cautionMonths !== (s.cautionMonths ?? 2)"
                            >· {{ $t('Shop caution: :a months', { a: String(s.cautionMonths ?? 2) }) }}
                            ({{ $t('negotiated') }})</template
                        >
                        · {{ $t('Due now') }} ({{ $t('rent + caution') }})
                        <b class="tabular-nums">{{
                            formatFCFA(
                                picks[s.id]!.rent * picks[s.id]!.months +
                                    picks[s.id]!.deposit,
                            )
                        }}</b>
                    </p>
                </div>
            </div>
            <div>
                <label :class="labelCls">{{ $t('Customer') }}</label>
                <select v-model="form.customer" :class="inputCls">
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
            </div>
            <div
                v-if="form.customer === '__new'"
                class="grid grid-cols-2 gap-3 rounded-xl bg-slate-50 p-3"
            >
                <input
                    v-model="form.contactName"
                    required
                    :placeholder="$t('Tenant name')"
                    :class="inputCls"
                    class="col-span-2"
                />
                <input
                    v-model="form.businessName"
                    :placeholder="$t('Company (optional)')"
                    :class="inputCls"
                />
                <input
                    v-model="form.phone"
                    required
                    type="tel"
                    :placeholder="$t('Phone')"
                    :class="inputCls"
                />
                <input
                    v-model="form.email"
                    type="email"
                    :placeholder="$t('Email')"
                    :class="inputCls"
                    class="col-span-2"
                />
                <select
                    v-model="form.language"
                    required
                    :aria-label="$t('Notification language')"
                    :class="inputCls"
                    class="col-span-2"
                >
                    <option value="en">
                        {{ $t('Notify in English') }}
                    </option>
                    <option value="fr">{{ $t('Notify in French') }}</option>
                </select>
            </div>
            <div>
                <label :class="labelCls">{{ $t('Activity in the shop') }}</label>
                <input
                    v-model="form.activity"
                    required
                    maxlength="150"
                    :placeholder="$t('e.g. Clothing, Phone repair, Restaurant')"
                    :class="inputCls"
                />
            </div>
            <div>
                <label :class="labelCls">{{ $t('Billing cycle') }}</label>
                <div class="grid grid-cols-3 gap-2">
                    <button
                        v-for="c in cycles"
                        :key="c"
                        type="button"
                        class="rounded-xl border px-2 py-2 text-xs font-semibold transition"
                        :class="
                            form.cycle === c
                                ? 'border-bf-accent bg-blue-50 text-bf-accent'
                                : 'border-slate-200 text-slate-600 hover:bg-slate-50'
                        "
                        @click="form.cycle = c"
                    >
                        {{ $tr(c) }}
                    </button>
                </div>
            </div>
            <div>
                <label :class="labelCls">{{ $t('Start date') }}</label
                ><input
                    v-model="form.startDate"
                    type="date"
                    required
                    :class="inputCls"
                />
            </div>
            <div
                class="flex justify-between rounded-xl border border-blue-100 bg-blue-50 p-3 text-sm text-blue-800"
            >
                <span>{{
                    $t(
                        selected.length > 1
                            ? 'First invoices (:a shops)'
                            : 'First invoice',
                        { a: String(selected.length) },
                    )
                }}</span
                ><b class="tabular-nums">{{ formatFCFA(firstInvoice) }}</b>
            </div>
        </form>
        <template #footer>
            <button
                type="submit"
                form="rent-form"
                :class="btnPrimary"
                class="w-full !rounded-xl"
                :disabled="!selected.length || locked"
            >
                <LoaderCircle v-if="locked" class="h-4 w-4 animate-spin" />
                {{
                    selected.length > 1
                        ? $t('Create :a leases', { a: String(selected.length) })
                        : $t('Create Lease')
                }}
            </button>
            <button
                v-if="done.length"
                type="button"
                class="mt-2 w-full rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-100"
                @click="closeRentShopModal"
            >
                {{ $t('Done, close') }}
            </button>
        </template>
    </SlideOver>
</template>
