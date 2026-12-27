<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ManagerCommissions from '@/components/boutikflow/ManagerCommissions.vue';
import type { CommissionMonth } from '@/components/boutikflow/commissionTypes';

defineProps<{
    months: CommissionMonth[];
    defaultRate: number;
}>();
</script>

<template>
    <Head :title="$t('Commissions')" />
    <ManagerCommissions
        :months="months"
        :default-rate="defaultRate"
    />
</template>
