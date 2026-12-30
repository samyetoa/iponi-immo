<script setup lang="ts">
import { ChevronLeft } from '@lucide/vue';
import { computed } from 'vue';
import { closeSheet } from '../nav';
import { activityF } from '../activityFilters';
import { useActivityEvents } from '../screens/activityData';

const events = useActivityEvents();
const tenants = computed(() =>
    [...new Set(events.value.map((e) => e.who))].sort(),
);
const shops = computed(() =>
    [...new Set(events.value.map((e) => e.shop))].sort(),
);
const count = computed(
    () =>
        [activityF.tenant, activityF.shop, activityF.from, activityF.to].filter(
            Boolean,
        ).length,
);
const reset = () => {
    activityF.tenant = activityF.shop = activityF.from = activityF.to = '';
};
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
        <div class="space-y-4 px-4 pt-2 pb-4">
            <label class="block"
                ><span
                    class="mb-1.5 block text-[13px] font-semibold text-[#737373]"
                    >{{ $t('Tenant') }}</span
                >
                <select v-model="activityF.tenant" :class="field">
                    <option value="">{{ $t('All tenants') }}</option>
                    <option v-for="t in tenants" :key="t" :value="t">
                        {{ $tr(t) }}
                    </option>
                </select></label
            >
            <label class="block"
                ><span
                    class="mb-1.5 block text-[13px] font-semibold text-[#737373]"
                    >{{ $t('Shop') }}</span
                >
                <select v-model="activityF.shop" :class="field">
                    <option value="">{{ $t('All shops') }}</option>
                    <option v-for="s in shops" :key="s" :value="s">
                        {{ $tr(s) }}
                    </option>
                </select></label
            >
            <div class="grid grid-cols-2 gap-3">
                <label class="block"
                    ><span
                        class="mb-1.5 block text-[13px] font-semibold text-[#737373]"
                        >{{ $t('From') }}</span
                    ><input v-model="activityF.from" type="date" :class="field"
                /></label>
                <label class="block"
                    ><span
                        class="mb-1.5 block text-[13px] font-semibold text-[#737373]"
                        >{{ $t('To') }}</span
                    ><input v-model="activityF.to" type="date" :class="field"
                /></label>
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
