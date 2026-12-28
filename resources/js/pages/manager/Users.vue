<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ManagerUsers from '@/components/boutikflow/ManagerUsers.vue';
import type { UserCommission } from '@/components/boutikflow/commissionTypes';
import type { ActivityEntry, AppUser, RoleRow } from '@/components/boutikflow/usersData';

// Users, roles and permissions come from the database (UserController).
defineProps<{
    users: AppUser[];
    tenantUsers: AppUser[];
    roles: RoleRow[];
    perms: string[];
    canManageUsers: boolean;
    activity: Record<string, ActivityEntry[]>;
    commission?: Record<string, UserCommission>;
}>();
</script>

<template>
    <Head :title="$t('Users & User Roles')" />
    <ManagerUsers
        :users="users"
        :tenant-users="tenantUsers"
        :roles="roles"
        :perms="perms"
        :can-manage-users="canManageUsers"
        :activity="activity"
        :commission="commission"
    />
</template>
