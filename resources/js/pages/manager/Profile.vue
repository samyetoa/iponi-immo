<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { reactive, watch } from 'vue';
import UserProfile from '@/components/boutikflow/UserProfile.vue';
import type { UserCommission } from '@/components/boutikflow/commissionTypes';
import {
    ROLE_COLOR,
    type ActivityEntry,
    type AppUser,
    type RoleRow,
} from '@/components/boutikflow/usersData';

const props = defineProps<{
    profile: AppUser;
    roles: RoleRow[];
    perms: string[];
    activity: ActivityEntry[];
    commission?: UserCommission | null;
}>();

// Local copy so the form edits stay reactive; refreshed whenever the server sends new data.
const me = reactive<AppUser>({ ...props.profile });
watch(
    () => props.profile,
    (p) => Object.assign(me, p),
);
const colors = {
    ...ROLE_COLOR,
    ...Object.fromEntries(
        props.roles
            .filter((r) => r.color)
            .map((r) => [r.name, r.color as string]),
    ),
};
</script>

<template>
    <Head :title="$t('My Profile')" />
    <UserProfile
        :key="me.id"
        :user-id="me.id"
        :user="me"
        :roles="roles"
        :perms="perms"
        :colors="colors"
        :activity="activity"
        :commission="commission ?? null"
        self
    />
</template>
