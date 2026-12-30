<script setup lang="ts">
import { computed } from 'vue';
import { vibrate } from './nav';

// Material primary tabs: 48px, label 14px medium, 3px sliding indicator.
const props = defineProps<{
    options: { k: string | number; l: string; n?: number }[];
    modelValue: string | number;
}>();
const emit = defineEmits<{ 'update:modelValue': [v: string | number] }>();
const idx = computed(() =>
    Math.max(
        0,
        props.options.findIndex((o) => o.k === props.modelValue),
    ),
);
</script>

<template>
    <div class="relative flex border-b border-[#e5e5e5]">
        <button
            v-for="o in options"
            :key="o.k"
            class="m-ripple h-12 min-w-0 flex-1 truncate px-2 text-[14px] font-medium transition-colors"
            :class="o.k === modelValue ? 'text-[#0071e3]' : 'text-[#737373]'"
            @click="(vibrate(4), emit('update:modelValue', o.k))"
        >
            {{ $tr(o.l)
            }}<span
                v-if="o.n !== undefined"
                class="ml-1.5 text-[12px] tabular-nums"
                :class="
                    o.k === modelValue ? 'text-[#0071e3]' : 'text-[#a3a3a3]'
                "
                >{{ o.n }}</span
            >
        </button>
        <i
            class="absolute bottom-0 left-0 flex justify-center transition-transform duration-300 ease-[cubic-bezier(.2,0,0,1)]"
            :style="{
                width: `${100 / options.length}%`,
                transform: `translateX(${idx * 100}%)`,
            }"
            ><b class="h-[3px] w-2/3 rounded-t-full bg-[#0071e3]"
        /></i>
    </div>
</template>
