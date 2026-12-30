<script setup lang="ts">
defineProps<{ header?: string; footer?: string; flush?: boolean }>();
</script>

<template>
    <section :class="flush ? '' : 'mb-6'">
        <h3
            v-if="header"
            class="px-4 pt-2 pb-1 text-[14px] leading-5 font-medium text-[#0071e3]"
        >
            {{ $tr(header) }}
        </h3>
        <div class="overflow-hidden"><slot /></div>
        <p v-if="footer" class="px-4 pt-2 text-[13px] text-[#737373]">
            {{ $tr(footer) }}
        </p>
    </section>
</template>
