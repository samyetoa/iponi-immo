<script setup lang="ts">
/**
 * Card-footer pagination for the data tables: "1–8 of 24" on the left,
 * quiet page buttons on the right. Renders nothing when everything fits on one page.
 *
 *   <PaginationComponent :current-page="page" :total-pages="pages" :total-items="rows.length"
 *     :items-per-page="8" @change-page="page = $event" />
 */
import { computed } from 'vue';

interface Props {
    currentPage: number;
    totalPages: number;
    totalItems: number;
    itemsPerPage: number;
}

interface Emits {
    (e: 'changePage', page: number): void;
}

const props = defineProps<Props>();
const emit = defineEmits<Emits>();

const first = computed(() => (props.currentPage - 1) * props.itemsPerPage + 1);
const last = computed(() =>
    Math.min(props.currentPage * props.itemsPerPage, props.totalItems),
);

const go = (page: number) => {
    if (page >= 1 && page <= props.totalPages && page !== props.currentPage)
        emit('changePage', page);
};

// First, last, and one page either side of the current one; gaps collapse to '…'.
const pageItems = computed<(number | '…')[]>(() => {
    const total = props.totalPages;
    const current = props.currentPage;
    if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1);

    const items: (number | '…')[] = [1];
    const start = Math.max(2, Math.min(current - 1, total - 4));
    const end = Math.min(total - 1, Math.max(current + 1, 5));
    if (start > 2) items.push('…');
    for (let p = start; p <= end; p++) items.push(p);
    if (end < total - 1) items.push('…');
    items.push(total);
    return items;
});
</script>

<template>
    <nav
        v-if="totalItems > itemsPerPage"
        :aria-label="$t('Pagination')"
        class="flex w-full flex-shrink-0 items-center justify-between gap-4 border-t border-slate-100 px-6 py-3"
    >
        <!-- Where we are -->
        <p class="text-[12.5px] text-slate-500">
            <span class="font-medium text-slate-800 tabular-nums"
                >{{ first }}–{{ last }}</span
            >
            {{ $t('of') }} <span class="tabular-nums">{{ totalItems }}</span>
        </p>

        <!-- Pages -->
        <div class="flex items-center gap-1">
            <button
                type="button"
                @click="go(currentPage - 1)"
                :disabled="currentPage === 1"
                :aria-label="$t('Previous page')"
                class="grid size-8 place-items-center rounded-[0.75rem] text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900 disabled:pointer-events-none disabled:opacity-35"
            >
                <svg
                    class="size-4"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                    stroke-width="2"
                    aria-hidden="true"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M15.75 19.5L8.25 12l7.5-7.5"
                    />
                </svg>
            </button>

            <template
                v-for="(item, index) in pageItems"
                :key="`${item}-${index}`"
            >
                <span
                    v-if="item === '…'"
                    class="grid w-6 place-items-center text-[12.5px] text-slate-400 select-none"
                    aria-hidden="true"
                    >…</span
                >
                <button
                    v-else
                    type="button"
                    @click="go(item)"
                    :aria-current="currentPage === item ? 'page' : undefined"
                    :aria-label="$t('Page :a', { a: String(item) })"
                    class="grid h-8 min-w-8 place-items-center rounded-[0.75rem] px-2 text-[12.5px] tabular-nums transition-colors"
                    :class="
                        currentPage === item
                            ? 'bg-bf-accent/10 font-semibold text-bf-accent'
                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                    "
                >
                    {{ item }}
                </button>
            </template>

            <button
                type="button"
                @click="go(currentPage + 1)"
                :disabled="currentPage === totalPages"
                :aria-label="$t('Next page')"
                class="grid size-8 place-items-center rounded-[0.75rem] text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900 disabled:pointer-events-none disabled:opacity-35"
            >
                <svg
                    class="size-4"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                    stroke-width="2"
                    aria-hidden="true"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M8.25 4.5l7.5 7.5-7.5 7.5"
                    />
                </svg>
            </button>
        </div>
    </nav>
</template>
