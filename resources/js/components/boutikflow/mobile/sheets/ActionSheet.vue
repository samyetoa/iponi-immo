<script setup lang="ts">
import { Check } from '@lucide/vue';
import { closeSheet, vibrate } from '../nav';

type Opt = {
    label: string;
    value: string;
    selected?: boolean;
    destructive?: boolean;
};
const props = defineProps<{
    title?: string;
    options: Opt[];
    onSelect: (v: string) => void;
}>();

const choose = (o: Opt) => {
    vibrate(6);
    closeSheet();
    props.onSelect(o.value);
};
</script>

<template>
    <div class="pb-2">
        <p
            v-if="title"
            class="px-6 pt-1 pb-2 text-[18px] font-semibold text-[#171717]"
        >
            {{ $tr(title) }}
        </p>
        <button
            v-for="o in options"
            :key="o.value"
            class="m-ripple flex h-14 w-full items-center justify-between px-6 text-left text-[16px]"
            :class="[
                o.destructive ? 'text-[#ef4444]' : 'text-[#171717]',
                o.selected ? 'font-semibold' : '',
            ]"
            @click="choose(o)"
        >
            {{ $tr(o.label)
            }}<Check
                v-if="o.selected"
                :size="22"
                :stroke-width="2.4"
                class="text-[#0071e3]"
            />
        </button>
        <div class="px-6 pt-2">
            <button
                class="m-ripple h-12 w-full rounded-full border border-[#171717] text-[15px] font-medium text-[#171717]"
                @click="closeSheet"
            >
                {{ $t('Cancel') }}
            </button>
        </div>
    </div>
</template>
