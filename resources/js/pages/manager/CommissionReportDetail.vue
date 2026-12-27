<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ManagerCommissionReportDetail from '@/components/boutikflow/ManagerCommissionReportDetail.vue';

defineProps<{
    contract: InstanceType<typeof ManagerCommissionReportDetail>['$props']['contract'];
    months: InstanceType<typeof ManagerCommissionReportDetail>['$props']['months'];
    payments: InstanceType<typeof ManagerCommissionReportDetail>['$props']['payments'];
}>();
</script>

<template>
    <Head :title="$t('Commission report')" />
    <ManagerCommissionReportDetail :contract="contract" :months="months" :payments="payments" />
</template>
