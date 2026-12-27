<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ManagerCollections from '@/components/boutikflow/ManagerCollections.vue';
</script>

<template>
    <Head :title="$t('Collections by Collector')" />
    <ManagerCollections />
</template>
