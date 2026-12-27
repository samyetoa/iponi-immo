<script setup lang="ts">
import { dateLocale } from '@/lib/dateLocale';
import { ChevronLeft } from '@lucide/vue';
import { computed } from 'vue';
import { colF } from '../collectionFilters';
import { closeSheet } from '../nav';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';

const { state } = useBoutikFlowStore();
const periods = computed(() =>
    [...new Set(state.receipts.map((r) => r.paidAt.slice(0, 7)))]
        .sort()
        .reverse(),
);
const label = (k: string) =>
    new Date(`${k}-01T00:00:00`).toLocaleDateString(dateLocale(), {
        month: 'long',
        year: 'numeric',
    });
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
                v-if="colF.period !== 'all'"
                class="h-10 rounded-xl px-3 text-[14px] font-semibold text-[#0071e3] active:bg-black/5"
                @click="colF.period = 'all'"
            >
                {{ $t('Reset') }}
            </button>
        </div>
        <div class="px-4 pt-2 pb-4">
            <p class="mb-2 text-[13px] font-semibold text-[#737373]">
                {{ $t('Period') }}
            </p>
            <div class="flex flex-wrap gap-2">
                <button
                    v-for="p in ['all', ...periods]"
                    :key="p"
                    :class="[chip, colF.period === p ? on : off]"
                    @click="colF.period = p"
                >
                    {{ p === 'all' ? $t('All time') : label(p) }}
                </button>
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
