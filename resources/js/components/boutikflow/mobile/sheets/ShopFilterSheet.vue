<script setup lang="ts">
import { ChevronLeft } from '@lucide/vue';
import { computed } from 'vue';
import { closeSheet } from '../nav';
import { shopF } from '../shopFilters';
import { zones } from '../../zonesData';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';

const { state } = useBoutikFlowStore();
const floors = computed(() =>
    [...new Set(state.shops.map((s) => s.floor))].sort(),
);
const count = computed(
    () =>
        [shopF.complex, shopF.floor, shopF.min, shopF.max].filter(
            (v) => v !== '',
        ).length,
);
const reset = () => {
    shopF.complex = shopF.floor = shopF.min = shopF.max = '';
};
const chip =
    'h-10 rounded-xl px-4 text-[14px] font-medium transition-colors active:brightness-95';
const on = 'bg-[#0071e3] text-white';
const off = 'bg-white shadow-[0_0_0_1px_rgba(0,0,0,.08)]';
const field =
    'h-12 w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none focus:bg-[#e1e3e8]';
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
                    {{ $t('Zone') }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="z in [{ id: '', name: $t('All zones') }, ...zones]"
                        :key="z.id"
                        :class="[chip, shopF.complex === z.id ? on : off]"
                        @click="shopF.complex = z.id"
                    >
                        {{ z.id ? z.name : $t('All zones') }}
                    </button>
                </div>
            </section>
            <section>
                <p class="mb-2 text-[13px] font-semibold text-[#737373]">
                    {{ $t('Floor') }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="f in ['', ...floors]"
                        :key="f"
                        :class="[chip, shopF.floor === f ? on : off]"
                        @click="shopF.floor = f"
                    >
                        {{ f || $t('All floors') }}
                    </button>
                </div>
            </section>
            <section>
                <p class="mb-2 text-[13px] font-semibold text-[#737373]">
                    {{ $t('Rent / month') }}
                </p>
                <div class="grid grid-cols-2 gap-3">
                    <input
                        v-model="shopF.min"
                        inputmode="numeric"
                        :placeholder="$t('Min rent')"
                        :class="field"
                    />
                    <input
                        v-model="shopF.max"
                        inputmode="numeric"
                        :placeholder="$t('Max rent')"
                        :class="field"
                    />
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
