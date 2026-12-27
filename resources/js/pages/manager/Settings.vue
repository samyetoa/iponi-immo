<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ManagerSettings from '@/components/boutikflow/ManagerSettings.vue';

defineProps<{
    appSettings: InstanceType<typeof ManagerSettings>['$props']['appSettings'];
    usage: InstanceType<typeof ManagerSettings>['$props']['usage'];
    samples: InstanceType<typeof ManagerSettings>['$props']['samples'];
}>();
</script>

<template>
    <Head :title="$t('Settings')" />
    <ManagerSettings :app-settings="appSettings" :usage="usage" :samples="samples" />
</template>
