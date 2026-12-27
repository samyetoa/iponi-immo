<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ManagerOverview from '@/components/boutikflow/ManagerOverview.vue';
</script>

<template>
    <Head :title="$t('Dashboard')" />
    <ManagerOverview />
</template>
