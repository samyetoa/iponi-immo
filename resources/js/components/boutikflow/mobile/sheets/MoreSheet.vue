<script setup lang="ts">
import {
    BadgeCheck,
    Calendar,
    ChartColumn,
    ChartPie,
    FileText,
    History,
    LogOut,
    Settings,
    ShieldCheck,
    Users,
    Users2,
} from '@lucide/vue';
import MAvatar from '../MAvatar.vue';
import MRow from '../MRow.vue';
import { closeSheet, openSheet, push, signOutNow } from '../nav';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';
import { actingUser } from '../../access';

// "More" opens as a sheet of grouped list tiles, like the vema-blog admin.
const { state } = useBoutikFlowStore();
const go = (kind: string, screen = 'MList') => {
    closeSheet();
    push(screen, screen === 'MList' ? { kind } : {});
};
const signOut = () =>
    openSheet('ActionSheet', {
        title: 'Sign out of BoutikFlow?',
        options: [{ label: 'Sign out', value: 'out', destructive: true }],
        onSelect: () => void signOutNow(),
    });
const label = 'px-4 pt-4 pb-1 text-[14px] font-medium leading-5 text-[#0071e3]';
</script>

<template>
    <div class="pb-2">
        <h2 class="px-4 pb-2 text-[17px] leading-6 font-medium text-[#171717]">
            {{ $t('More') }}
        </h2>
        <MRow class="min-h-16" @click="go('profile')">
            <template #leading><MAvatar initials="ME" :size="40" /></template>
            <span class="block truncate font-medium">{{
                actingUser.name
            }}</span>
            <span class="block truncate text-[13px] text-[#737373]">{{
                $tr(actingUser.role)
            }}</span>
        </MRow>

        <p :class="label">{{ $t('Tenants & leases') }}</p>
        <MRow
            :icon="Users2"
            :title="$t('Tenants')"
            @click="go('', 'MTenants')"
        />
        <MRow
            :icon="FileText"
            :title="$t('Leases')"
            :value="String(state.leases.length)"
            @click="go('leases')"
        />
        <MRow
            :icon="BadgeCheck"
            :title="$t('Receipts')"
            :value="String(state.receipts.length)"
            @click="go('receipts')"
        />
        <p :class="label">{{ $t('Insights') }}</p>
        <MRow :icon="Calendar" :title="$t('Agenda')" @click="go('agenda')" />
        <MRow
            :icon="ChartColumn"
            :title="$t('Reports')"
            @click="go('reports')"
        />
        <MRow :icon="ChartPie" :title="$t('Statistics')" @click="go('stats')" />
        <MRow
            :icon="History"
            :title="$t('Activity log')"
            @click="go('activity')"
        />
        <p :class="label">{{ $t('System') }}</p>
        <MRow :icon="Users" :title="$t('Users & roles')" @click="go('users')" />
        <MRow
            :icon="Settings"
            :title="$t('General settings')"
            @click="go('settings')"
        />
        <MRow
            :icon="ShieldCheck"
            :title="$t('Security')"
            @click="go('settings')"
        />
        <div class="mx-4 my-2 h-px bg-[#e5e5e5]" />
        <MRow :icon="LogOut" :title="$t('Log out')" danger @click="signOut" />
    </div>
</template>
