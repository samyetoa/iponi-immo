<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import AuthLayout from '@/layouts/auth/AuthPremiumLayout.vue';

const {
    title = '',
    description = '',
    headerTitle = '',
    step,
    totalSteps,
    backHref,
} = defineProps<{
    title?: string;
    description?: string;
    headerTitle?: string;
    step?: number;
    totalSteps?: number;
    backHref?: InertiaLinkProps['href'];
}>();
</script>

<template>
    <AuthLayout
        :title="title"
        :description="description"
        :header-title="headerTitle"
        :step="step"
        :total-steps="totalSteps"
        :back-href="backHref"
    >
        <slot />
    </AuthLayout>
</template>
