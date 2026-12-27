<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ManagerActivity, {
    type ActivityEvent,
} from '@/components/boutikflow/ManagerActivity.vue';
import type { IssueInfo } from '@/components/boutikflow/ActivityIssueSummary.vue';

// Rows of the activity log table (ActivityController).
defineProps<{ dbActivity: ActivityEvent[]; activityIssues?: Record<number, IssueInfo> }>();
</script>

<template>
    <Head :title="$t('Activity Log')" />
    <ManagerActivity :entries="dbActivity" :issues="activityIssues" />
</template>
