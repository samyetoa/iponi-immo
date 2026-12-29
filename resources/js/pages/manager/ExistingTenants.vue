<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import type { Entered, FreeShop, TenantChoice } from '@/components/boutikflow/existingTenantsCsv';
import ManagerExistingTenants from '@/components/boutikflow/ManagerExistingTenants.vue';

defineProps<{ entered: Entered[]; freeShops: FreeShop[]; tenantChoices: TenantChoice[] }>();
</script>

<template>
    <Head :title="$t('Existing tenants')" />
    <ManagerExistingTenants :entered="entered" :free-shops="freeShops" :tenant-choices="tenantChoices" />
</template>
