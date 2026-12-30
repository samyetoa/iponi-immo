<script setup lang="ts">
import { ChevronLeft } from '@lucide/vue';
import { computed } from 'vue';
import { closeSheet } from '../nav';
import { invF, recF } from '../paymentFilters';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';

// One filter sheet for both lists: invoices filter on the due date, payments on the paid date.
const props = defineProps<{ kind: 'invoices' | 'receipts' }>();
const { state, getTenantById } = useBoutikFlowStore();
const f = computed(() => (props.kind === 'invoices' ? invF : recF));
const tenants = computed(() =>
    [
        ...new Set(
            props.kind === 'invoices'
                ? state.invoices.map(
                      (i) => getTenantById(i.tenantId)?.contactName ?? '—',
                  )
                : state.receipts.map((r) => r.tenantContactName),
        ),
    ].sort(),
);
const shops = computed(() =>
    [
        ...new Set(
            (props.kind === 'invoices' ? state.invoices : state.receipts).map(
                (x) => x.shopCode,
            ),
        ),
    ].sort(),
);
const count = computed(
    () =>
        [f.value.tenant, f.value.shop, f.value.from, f.value.to].filter(Boolean)
            .length,
);
const reset = () => {
    f.value.tenant = f.value.shop = f.value.from = f.value.to = '';
};
const field =
    'h-12 w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none transition-colors focus:bg-[#e1e3e8]';
const label = 'mb-1.5 block text-[13px] font-medium text-[#44474e]';
</script>

<template>
    <div class="pb-3">
        <div class="flex items-center gap-2 pr-2 pb-2 pl-1.5">
            <button
                :aria-label="$t('Close')"
                class="m-ripple grid size-10 shrink-0 place-items-center rounded-full"
                @click="closeSheet"
            >
                <ChevronLeft :size="24" :stroke-width="2.2" />
            </button>
            <h2 class="flex-1 text-[17px] leading-6 font-bold">
                {{ $t('Filters') }}
            </h2>
            <button
                v-if="count"
                class="h-10 rounded-xl px-3 text-[14px] font-semibold text-[#0071e3] active:bg-black/5"
                @click="reset"
            >
                {{ $t('Reset') }}
            </button>
        </div>
        <div class="space-y-4 px-4 pt-2 pb-4">
            <div>
                <label :class="label" for="pf-tenant">{{ $t('Tenant') }}</label>
                <select id="pf-tenant" v-model="f.tenant" :class="field">
                    <option value="">{{ $t('All tenants') }}</option>
                    <option v-for="t in tenants" :key="t" :value="t">
                        {{ $tr(t) }}
                    </option>
                </select>
            </div>
            <div>
                <label :class="label" for="pf-shop">{{ $t('Shop') }}</label>
                <select id="pf-shop" v-model="f.shop" :class="field">
                    <option value="">{{ $t('All shops') }}</option>
                    <option v-for="s in shops" :key="s" :value="s">
                        {{ $tr(s) }}
                    </option>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label :class="label" for="pf-from">{{
                        $t(kind === 'invoices' ? 'Due from' : 'Paid from')
                    }}</label
                    ><input
                        id="pf-from"
                        v-model="f.from"
                        type="date"
                        :class="field"
                    />
                </div>
                <div>
                    <label :class="label" for="pf-to">{{
                        $t(kind === 'invoices' ? 'Due to' : 'Paid to')
                    }}</label
                    ><input
                        id="pf-to"
                        v-model="f.to"
                        type="date"
                        :class="field"
                    />
                </div>
            </div>
        </div>
        <div class="px-4">
            <button
                class="m-ripple h-12 w-full rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white"
                @click="closeSheet"
            >
                {{ $t('Show results') }}
            </button>
        </div>
    </div>
</template>
