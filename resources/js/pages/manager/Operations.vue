<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { watch } from 'vue';
import ManagerOperations from '@/components/boutikflow/ManagerOperations.vue';
import {
    hydrateCatalog,
    type CatalogProps,
} from '@/components/boutikflow/hydrateCatalog';
import {
    hydrateOperations,
    type WorkOrder,
} from '@/components/boutikflow/operations';

const props = defineProps<CatalogProps & { dbOrders: WorkOrder[] }>();
// Runs before the screen renders, so it shows the database rows; again whenever the server sends fresh data.
const load = () => {
    hydrateCatalog(props);
    hydrateOperations(props.dbOrders);
};
load();
watch(() => [props.dbZones, props.dbShops, props.dbOrders], load);
</script>

<template>
    <Head :title="$t('Operations')" />
    <ManagerOperations />
</template>
