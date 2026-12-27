<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ManagerStats from '@/components/boutikflow/ManagerStats.vue';
</script>

<template>
    <Head :title="$t('Stats')" />
    <ManagerStats />
</template>
