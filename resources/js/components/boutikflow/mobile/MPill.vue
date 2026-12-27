<script setup lang="ts">
defineProps<{ color: string; dot?: boolean }>();
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-lg px-2 py-[3px] text-[12px] font-medium whitespace-nowrap"
        :style="{
            color: `color-mix(in srgb, ${color} var(--m-pill-ink), white)`,
            background: `color-mix(in srgb, ${color} var(--m-pill-tint), var(--m-pill-base))`,
        }"
    >
        <i
            v-if="dot"
            class="size-1.5 rounded-full"
            :style="{ background: color }"
        />
        <slot />
    </span>
</template>
