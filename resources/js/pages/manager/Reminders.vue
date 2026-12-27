<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { watch } from 'vue';
import ManagerReminders from '@/components/boutikflow/ManagerReminders.vue';
import {
    hydrateCatalog,
    type CatalogProps,
} from '@/components/boutikflow/hydrateCatalog';

const props = defineProps<CatalogProps>();
// Runs before the screen renders, so it shows the database rows; again whenever the server sends fresh data.
hydrateCatalog(props);
watch(
    () => [
        props.dbZones,
        props.dbShops,
        props.dbTenants,
        props.dbLeases,
        props.dbInvoices,
        props.dbReceipts,
        props.dbReminders,
    ],
    () => hydrateCatalog(props),
);
</script>

<template>
    <Head :title="$t('Reminders')" />
    <ManagerReminders />
</template>
