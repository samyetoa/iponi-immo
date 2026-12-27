<script setup lang="ts">
import type { Component } from 'vue';

// Puts a small icon inside the left edge of the input or select it wraps.
defineProps<{ icon: Component }>();
</script>

<template>
    <div class="relative [&>input]:!pl-10 [&>select]:!pl-10">
        <component
            :is="icon"
            class="pointer-events-none absolute top-1/2 left-3.5 z-10 h-4 w-4 -translate-y-1/2 text-slate-400"
        />
        <slot />
    </div>
</template>
