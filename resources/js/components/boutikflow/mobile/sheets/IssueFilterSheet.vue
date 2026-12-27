<script setup lang="ts">
import { ChevronLeft } from '@lucide/vue';
import { computed } from 'vue';
import { issF } from '../issueFilters';
import { closeSheet } from '../nav';
import { CATEGORIES } from '../../shopLogs';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';

const { state } = useBoutikFlowStore();
const count = computed(
    () => [issF.shop, issF.cat, issF.sev].filter(Boolean).length,
);
const reset = () => {
    issF.shop = issF.cat = issF.sev = '';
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
        <div class="max-h-[60vh] space-y-5 overflow-y-auto px-4 pt-2 pb-4">
            <section>
                <p class="mb-2 text-[13px] font-semibold text-[#737373]">
                    {{ $t('Severity') }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="s in ['', 'Low', 'Medium', 'High']"
                        :key="s"
                        :class="[chip, issF.sev === s ? on : off]"
                        @click="issF.sev = s"
                    >
                        {{ s ? $t(s) : $t('Any') }}
                    </button>
                </div>
            </section>
            <section>
                <p class="mb-2 text-[13px] font-semibold text-[#737373]">
                    {{ $t('Category') }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="c in ['', ...CATEGORIES]"
                        :key="c"
                        :class="[chip, issF.cat === c ? on : off]"
                        @click="issF.cat = c"
                    >
                        {{ c ? $t(c) : $t('All categories') }}
                    </button>
                </div>
            </section>
            <section>
                <p class="mb-2 text-[13px] font-semibold text-[#737373]">
                    {{ $t('Shop') }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <button
                        :class="[chip, issF.shop === '' ? on : off]"
                        @click="issF.shop = ''"
                    >
                        {{ $t('All shops') }}
                    </button>
                    <button
                        v-for="s in state.shops"
                        :key="s.id"
                        :class="[chip, issF.shop === s.id ? on : off]"
                        class="tabular-nums"
                        @click="issF.shop = s.id"
                    >
                        {{ s.code }}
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
