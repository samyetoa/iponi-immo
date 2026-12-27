<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';

// Previous / next pager with "1–8 of 24".
defineProps<{
    page: number;
    pages: number;
    from: number;
    to: number;
    total: number;
}>();
defineEmits<{ go: [page: number] }>();
</script>

<template>
    <nav
        class="mt-3 flex items-center justify-between rounded-2xl bg-white px-2 py-1.5 shadow-[0_1px_2px_rgba(0,0,0,.05)]"
        :aria-label="$t('Pagination')"
    >
        <button
            class="m-ripple grid size-11 place-items-center rounded-full disabled:opacity-30"
            :disabled="page === 1"
            :aria-label="$t('Previous page')"
            @click="$emit('go', page - 1)"
        >
            <ChevronLeft :size="22" />
        </button>
        <p class="text-center text-[13px] text-[#44474e] tabular-nums">
            <b class="text-[14px] text-[#171717]">{{ from }}–{{ to }}</b>
            {{ $t('of') }} {{ total }}
            <span class="block text-[11.5px] text-[#737373]"
                >{{ $t('Page') }} {{ page }} / {{ pages }}</span
            >
        </p>
        <button
            class="m-ripple grid size-11 place-items-center rounded-full disabled:opacity-30"
            :disabled="page === pages"
            :aria-label="$t('Next page')"
            @click="$emit('go', page + 1)"
        >
            <ChevronRight :size="22" />
        </button>
    </nav>
</template>
