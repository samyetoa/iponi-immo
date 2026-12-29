<script setup lang="ts">
import { Trash2 } from '@lucide/vue';
import { useRecordDelete, type DeletableType } from './useRecordDelete';

/** Trash icon on one row of a list. Administrators only; it does not open the row. */
const props = defineProps<{ type: DeletableType; id: string; name?: string }>();
const emit = defineEmits<{ done: [] }>();
const { canDelete, deleting, remove } = useRecordDelete();
</script>

<template>
    <button
        v-if="canDelete"
        type="button"
        class="grid h-7 w-7 shrink-0 place-items-center rounded-md text-slate-400 transition hover:bg-rose-50 hover:text-rose-600 disabled:opacity-50 dark:hover:bg-rose-500/10"
        :title="$t('Delete')"
        :aria-label="name ? $t('Delete :name', { name }) : $t('Delete')"
        :disabled="deleting"
        @click.stop="remove(props.type, [props.id], props.name, () => emit('done'))"
    >
        <Trash2 class="h-3.5 w-3.5" />
    </button>
</template>
