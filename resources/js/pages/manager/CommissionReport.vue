<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ManagerCommissionReport from '@/components/boutikflow/ManagerCommissionReport.vue';
import type { CommissionMonth } from '@/components/boutikflow/commissionTypes';

defineProps<{ months: CommissionMonth[]; defaultRate: number }>();
</script>

<template>
    <Head :title="$t('Commission Report')" />
    <ManagerCommissionReport :months="months" :default-rate="defaultRate" />
</template>
