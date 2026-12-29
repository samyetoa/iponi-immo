<script setup lang="ts">
import { ListChecks, X } from '@lucide/vue';
import { canDeleteRecords } from '../useRecordDelete';
import type { SelectMode } from './useSelectMode';

/** Header button that turns a list's "Select" mode on and off (administrators only). */
defineProps<{ sel: SelectMode }>();
</script>

<template>
    <button
        v-if="canDeleteRecords"
        class="grid size-10 place-items-center rounded-full active:bg-black/10"
        :aria-label="sel.on ? $t('Cancel selection') : $t('Select')"
        :aria-pressed="sel.on"
        @click="sel.on ? sel.stop() : sel.start()"
    >
        <component :is="sel.on ? X : ListChecks" :size="22" :stroke-width="2.1" />
    </button>
</template>
