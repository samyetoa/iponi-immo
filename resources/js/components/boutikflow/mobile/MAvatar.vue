<script setup lang="ts">
withDefaults(
    defineProps<{ initials: string; color?: string; size?: number }>(),
    { color: '#24304c', size: 42 },
);
</script>

<template>
    <span
        class="grid shrink-0 place-items-center rounded-full font-medium text-white"
        :style="{
            width: size + 'px',
            height: size + 'px',
            fontSize: size * 0.38 + 'px',
            background: color,
        }"
        >{{ initials }}</span
    >
</template>
