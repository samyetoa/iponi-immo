<script setup lang="ts">
import { Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import { useRecordDelete, type DeletableType } from '../useRecordDelete';
import type { SelectMode } from './useSelectMode';

/**
 * Bottom bar of a phone list in "Select" mode: how many are ticked, select all, and delete.
 * `expand` turns a ticked card's id into the ids to delete (a subscription card can hold several shops).
 */
const props = defineProps<{
    sel: SelectMode;
    type: DeletableType;
    allIds: string[];
    expand?: (id: string) => string[];
}>();
const emit = defineEmits<{ deleted: [] }>();
const { deleting, remove } = useRecordDelete();

const allTicked = computed(
    () =>
        props.allIds.length > 0 &&
        props.allIds.every((id) => props.sel.ids.has(id)),
);
const doDelete = () => {
    const ids = [...props.sel.ids].flatMap((id) =>
        props.expand ? props.expand(id) : [id],
    );
    remove(props.type, ids, undefined, () => {
        props.sel.stop();
        emit('deleted');
    });
};
</script>

<template>
    <div
        class="flex items-center gap-2 bg-[#f5f5f5] px-4 pt-3 pb-3 shadow-[0_-1px_0_#e5e5e5]"
    >
        <button
            class="h-12 rounded-2xl px-3 text-[14px] font-medium text-[#0071e3] active:bg-black/5"
            @click="sel.all(allIds)"
        >
            {{ allTicked ? $t('Select none') : $t('Select all') }}
        </button>
        <span class="flex-1 text-center text-[14px] text-[#737373] tabular-nums"
            >{{ sel.ids.size }} {{ $t('selected') }}</span
        >
        <button
            class="flex h-12 items-center gap-2 rounded-2xl bg-[#ef4444] px-5 text-[15px] font-medium text-white disabled:opacity-40"
            :disabled="!sel.ids.size || deleting"
            @click="doDelete"
        >
            <Trash2 :size="18" />{{ $t('Delete') }}
        </button>
    </div>
</template>
