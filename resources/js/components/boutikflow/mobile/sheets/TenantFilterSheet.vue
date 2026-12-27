<script setup lang="ts">
import { ChevronLeft } from '@lucide/vue';
import { computed } from 'vue';
import { closeSheet } from '../nav';
import { tenantF } from '../tenantFilters';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';

const { state } = useBoutikFlowStore();
const categories = computed(() =>
    [...new Set(state.tenants.map((t) => t.category))].sort(),
);
const count = computed(
    () => [tenantF.category, tenantF.shops].filter(Boolean).length,
);
const reset = () => {
    tenantF.category = '';
    tenantF.shops = '';
};
const chip =
    'h-10 rounded-xl px-4 text-[14px] font-medium transition-colors active:brightness-95';
const on = 'bg-[#0071e3] text-white';
const off = 'bg-white shadow-[0_0_0_1px_rgba(0,0,0,.08)]';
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
        <div class="space-y-5 px-4 pt-2 pb-4">
            <section>
                <p class="mb-2 text-[13px] font-semibold text-[#737373]">
                    {{ $t('Category') }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="c in ['', ...categories]"
                        :key="c"
                        :class="[chip, tenantF.category === c ? on : off]"
                        @click="tenantF.category = c"
                    >
                        {{ c ? $t(c) : $t('All categories') }}
                    </button>
                </div>
            </section>
            <section>
                <p class="mb-2 text-[13px] font-semibold text-[#737373]">
                    {{ $t('Shops') }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="o in [
                            { k: '', l: 'Any' },
                            { k: 'with', l: 'Has shops' },
                            { k: 'none', l: 'No shop' },
                        ] as const"
                        :key="o.k"
                        :class="[chip, tenantF.shops === o.k ? on : off]"
                        @click="tenantF.shops = o.k"
                    >
                        {{ $t(o.l) }}
                    </button>
                </div>
            </section>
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
