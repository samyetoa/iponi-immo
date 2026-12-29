<script setup lang="ts">
import { Trash2 } from '@lucide/vue';
import { useRecordDelete, type DeletableType } from './useRecordDelete';

/** "Delete" in a list's selection bar: deletes the selected rows, then empties the selection. Administrators only. */
const props = defineProps<{ type: DeletableType; ids: Iterable<string> }>();
const emit = defineEmits<{ done: [] }>();
const { canDelete, deleting, remove } = useRecordDelete();
</script>

<template>
    <button
        v-if="canDelete"
        type="button"
        class="inline-flex h-8 items-center gap-1.5 rounded-full bg-rose-500 px-4 text-[12.5px] font-medium text-white transition hover:bg-rose-600 disabled:opacity-60"
        :disabled="deleting"
        @click="remove(props.type, [...props.ids], undefined, () => emit('done'))"
    >
        <Trash2 class="h-3.5 w-3.5" />
        {{ $t('Delete') }}
    </button>
</template>
