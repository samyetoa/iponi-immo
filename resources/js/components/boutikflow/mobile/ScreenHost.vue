<script setup lang="ts">
import { provide } from 'vue';
import type { Screen } from './nav';
import { SCREENS } from './screens';

const props = defineProps<{ screen: Screen; tab: string }>();
provide('screenCtx', { screen: props.screen, tab: props.tab });
</script>

<template>
    <component :is="SCREENS[screen.name]" v-bind="screen.props" />
</template>
