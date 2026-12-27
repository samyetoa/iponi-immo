<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ManagerCommissionBeneficiaries from '@/components/boutikflow/ManagerCommissionBeneficiaries.vue';

defineProps<{
    assignments: InstanceType<typeof ManagerCommissionBeneficiaries>['$props']['assignments'];
    admins: InstanceType<typeof ManagerCommissionBeneficiaries>['$props']['admins'];
}>();
</script>

<template>
    <Head :title="$t('Commission rates')" />
    <ManagerCommissionBeneficiaries :assignments="assignments" :admins="admins" />
</template>
