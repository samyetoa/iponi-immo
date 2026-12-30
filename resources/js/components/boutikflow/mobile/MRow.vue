<script setup lang="ts">
import type { Component } from 'vue';
import { vibrate } from './nav';

// Material list tile: ≥56px, 16px text, 14px supporting text, ripple on press.
withDefaults(
    defineProps<{
        title?: string;
        subtitle?: string;
        value?: string;
        icon?: Component;
        color?: string;
        chevron?: boolean;
        tap?: boolean;
        danger?: boolean;
    }>(),
    { color: '#171717', chevron: false, tap: true },
);
const emit = defineEmits<{ click: [] }>();
</script>

<template>
    <component
        :is="tap ? 'button' : 'div'"
        class="m-row relative flex min-h-14 w-full items-center gap-4 px-4 py-2 text-left"
        :class="tap ? 'm-ripple' : ''"
        @click="tap && (vibrate(4), emit('click'))"
    >
        <slot name="leading">
            <span
                v-if="icon"
                class="grid size-6 shrink-0 place-items-center"
                :style="{ color: danger ? '#ef4444' : '#525252' }"
            >
                <component :is="icon" :size="24" :stroke-width="1.7" />
            </span>
        </slot>
        <span class="min-w-0 flex-1">
            <slot>
                <span
                    class="block truncate text-[16px] leading-6"
                    :class="danger ? 'text-[#ef4444]' : 'text-[#171717]'"
                    >{{ $tr(title) }}</span
                >
                <span
                    v-if="subtitle"
                    class="block truncate text-[14px] leading-5 text-[#737373]"
                    >{{ $tr(subtitle) }}</span
                >
            </slot>
        </span>
        <span v-if="value" class="shrink-0 text-[14px] text-[#737373]">{{
            $tr(value)
        }}</span>
        <slot name="trailing" />
    </component>
</template>
