<script setup lang="ts">
import { UserCheck } from '@lucide/vue';
import { usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import IconField from './IconField.vue';
import { actingUser, isAdmin } from './access';
import { inputCls, labelCls } from './shared';
import type { AppUser } from './usersData';

// Who received the money. Only administrators can record a payment for someone else.
const model = defineModel<string>({ required: true });

const staff = computed(() =>
    (
        (usePage().props as { dbStaff?: AppUser[] | null }).dbStaff ?? []
    ).filter((u) => u.active && u.role !== 'Tenant'),
);
watch(
    () => actingUser.value.id,
    (id) => {
        if (!model.value) model.value = id;
    },
    { immediate: true },
);
</script>

<template>
    <div v-if="isAdmin && staff.length">
        <label :class="labelCls">{{ $t('Collected by') }}</label>
        <IconField :icon="UserCheck"><select v-model="model" :class="inputCls">
            <option v-for="u in staff" :key="u.id" :value="u.id">
                {{ u.name }} · {{ $tr(u.role) }}{{ u.id === actingUser.id ? ` (${$t('me')})` : '' }}
            </option>
        </select></IconField>
    </div>
</template>
