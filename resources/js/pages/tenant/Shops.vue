<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import TenantPortal from '@/components/boutikflow/TenantPortal.vue';
</script>

<template>
    <Head :title="$t('My Subscribed Shops')" />
    <TenantPortal />
</template>
