<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { watch } from 'vue';
import ManagerReports from '@/components/boutikflow/ManagerReports.vue';
import {
    hydrateCatalog,
    type CatalogProps,
} from '@/components/boutikflow/hydrateCatalog';

const props = defineProps<CatalogProps & { kind: string }>();
// Runs before the screen renders, so the reports are built from the database rows.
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
    <Head :title="$t('Reports')" />
    <ManagerReports :kind="kind" />
</template>
