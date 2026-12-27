<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { watch } from 'vue';
import ManagerAgenda from '@/components/boutikflow/ManagerAgenda.vue';
import {
    hydrateCatalog,
    type CatalogProps,
} from '@/components/boutikflow/hydrateCatalog';

const props = defineProps<CatalogProps & { commissionPayments?: { id: string; date: string; amount: number; months: string[]; by: string | null }[] }>();
// Runs before the screen renders, so the agenda shows the database rows; again whenever the server sends fresh data.
hydrateCatalog(props);
watch(
    () => [
        props.dbZones,
        props.dbShops,
        props.dbTenants,
        props.dbLeases,
        props.dbInvoices,
        props.dbReceipts,
    ],
    () => hydrateCatalog(props),
);
</script>

<template>
    <Head :title="$t('Agenda')" />
    <ManagerAgenda :commission-payments="commissionPayments" />
</template>
