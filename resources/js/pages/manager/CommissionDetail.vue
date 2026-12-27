<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ManagerCommissionDetail from '@/components/boutikflow/ManagerCommissionDetail.vue';
import type {
    CommissionLease,
    CommissionMonth,
    CommissionPaymentRow,
    CommissionZone,
} from '@/components/boutikflow/commissionTypes';

defineProps<{
    summary: CommissionMonth;
    leaseRows: CommissionLease[];
    zoneTotals: CommissionZone[];
    payments: CommissionPaymentRow[];
}>();
</script>

<template>
    <Head :title="$t('Commission')" />
    <ManagerCommissionDetail
        :summary="summary"
        :lease-rows="leaseRows"
        :zone-totals="zoneTotals"
        :payments="payments"
    />
</template>
