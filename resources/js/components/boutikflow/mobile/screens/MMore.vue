<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import {
    Calendar,
    ChartPie,
    ChevronRight,
    FileText,
    History,
    LogOut,
    Settings,
    Store,
    Users,
    Bell,
    Map,
    Wrench,
    TriangleAlert,
    UserRound,
    Landmark,
    Gauge,
    CalendarClock,
    Wallet,
    Receipt,
    Percent,
    ChartColumn,
    HandCoins,
    FileClock,
} from '@lucide/vue';
import { computed } from 'vue';
import type { Component } from 'vue';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import MPage from '../MPage.vue';
import { openSheet, push, selectTab, vibrate, signOutNow } from '../nav';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';
import { actingUser, can, isAdmin, isZoneManager } from '../../access';

const { state } = useBoutikFlowStore();
const go = (kind: string) => push('MList', { kind });
const signOut = () =>
    openSheet('ActionSheet', {
        title: 'Sign out of BoutikFlow?',
        options: [{ label: 'Sign out', value: 'out', destructive: true }],
        onSelect: () => void signOutNow(),
    });

const unpaid = computed(
    () => state.invoices.filter((i) => i.amountDue > i.amountPaid).length,
);
const overdue = computed(
    () => state.invoices.filter((i) => i.status === 'Overdue').length,
);

type Item = {
    icon: Component;
    title: string;
    value?: string;
    alert?: boolean;
    run: () => void;
    danger?: boolean;
};
// Screens the server refuses to zone managers.
const NOT_FOR_ZONE_MANAGERS = new Set([
    'Activity log',
    'Zones',
    'Stats',
    'Shop operations',
    'Shop issues',
    'Rent collection',
    'Collections by collector',
    'Arrears ageing',
    'Tenant statements',
    'General settings',
    'Users & user roles',
]);
// Screens that need a permission of the role.
const NEEDS: Record<string, string> = {
    Stats: 'View reports',
    'Rent collection': 'View reports',
    'Collections by collector': 'View reports',
    'Arrears ageing': 'View reports',
    'Tenant statements': 'View reports',
    'Users & user roles': 'Manage users',
};
const groups = computed(() =>
    allGroups.value
        .map((g) => ({
            ...g,
            items: g.items.filter(
                (i) =>
                    !(isZoneManager.value && NOT_FOR_ZONE_MANAGERS.has(i.title)) &&
                    (!NEEDS[i.title] || can(NEEDS[i.title])),
            ),
        }))
        .filter((g) => g.items.length),
);
const allGroups = computed<{ h: string; items: Item[] }[]>(() => [
    {
        h: 'Operations',
        items: [
            {
                icon: Calendar,
                title: 'Agenda',
                value: trans(':a to collect', { a: String(unpaid.value) }),
                run: () => push('MAgenda'),
            },
            {
                icon: History,
                title: 'Activity log',
                run: () => push('MActivity'),
            },
            {
                icon: Store,
                title: 'Manage spaces',
                value: String(state.shops.length),
                run: () => push('MShops'),
            },
            { icon: Map, title: 'Zones', run: () => push('MZones') },
            { icon: ChartColumn, title: 'Stats', run: () => push('MStats') },
            {
                icon: Wrench,
                title: 'Shop operations',
                run: () => push('MOperations'),
            },
        ],
    },
    {
        h: 'Billing',
        items: [
            {
                icon: FileText,
                title: 'Invoices',
                value: overdue.value
                    ? trans(':a overdue', { a: String(overdue.value) })
                    : String(state.invoices.length),
                alert: overdue.value > 0,
                run: () => push('MInvoices'),
            },
            {
                icon: Wallet,
                title: 'Payments',
                run: () => selectTab('payments'),
            },
            { icon: Bell, title: 'Reminders', run: () => push('MReminders') },
        ],
    },
    {
        h: 'Reports',
        items: [
            {
                icon: Gauge,
                title: 'Rent collection',
                run: () => push('MReports', { kind: 'collection' }),
            },
            {
                icon: Receipt,
                title: 'Collections by collector',
                run: () => push('MCollections'),
            },
            {
                icon: CalendarClock,
                title: 'Arrears ageing',
                run: () => push('MReports', { kind: 'aging' }),
            },
            {
                icon: Landmark,
                title: 'Tenant statements',
                run: () => push('MReports', { kind: 'statement' }),
            },
        ],
    },
    ...(isAdmin.value
        ? [
              {
                  h: 'Commission',
                  items: [
                      { icon: HandCoins, title: 'Commissions', run: () => push('MCommissions') },
                      { icon: Percent, title: 'Commission rates', run: () => push('MCommissionRates') },
                      { icon: Gauge, title: 'Commission report', run: () => push('MCommissionReport') },
                  ],
              },
          ]
        : []),
    {
        h: 'Configuration',
        items: [
            {
                icon: Settings,
                title: 'General settings',
                run: () => push('MSettings'),
            },
            {
                icon: TriangleAlert,
                title: 'Shop issues',
                run: () => push('MIssues'),
            },
            {
                icon: UserRound,
                title: 'My profile',
                run: () => push('MProfile'),
            },
            {
                icon: Users,
                title: 'Users & user roles',
                run: () => push('MUsers'),
            },
            // Administrators: tenants who rented before the app, with their old debt.
            ...(isAdmin.value
                ? [{ icon: FileClock, title: 'Existing tenants', run: () => push('MExistingTenants') }]
                : []),
        ],
    },
    {
        h: 'Account',
        items: [
            { icon: LogOut, title: 'Sign out', run: signOut, danger: true },
        ],
    },
]);
const tap = (fn: () => void) => {
    vibrate(4);
    fn();
};
</script>

<template>
    <MPage :title="$t('More')">
        <div class="px-4 pb-6">
            <!-- Profile -->
            <button
                class="m-ripple -mx-1 mb-4 flex w-[calc(100%+8px)] items-center gap-4 rounded-2xl px-1 py-2 text-left active:bg-black/[.04]"
                @click="tap(() => push('MProfile'))"
            >
                <AvatarInitialsComponent
                    :name="actingUser.name"
                    size="xl"
                    class="shrink-0"
                />
                <span class="min-w-0 flex-1">
                    <span
                        class="block truncate text-[19px] leading-6 font-bold tracking-tight"
                        >{{ actingUser.name }}</span
                    >
                    <span class="block truncate text-[13px] text-[#737373]">{{
                        $tr(actingUser.title || actingUser.role)
                    }}</span>
                </span>
                <ChevronRight :size="20" class="shrink-0 text-[#a3a3a3]" />
            </button>

            <section v-for="g in groups" :key="g.h" class="mb-4">
                <h3
                    class="px-3 pb-1.5 text-[12.5px] font-semibold tracking-wide text-[#737373] uppercase"
                >
                    {{ $t(g.h) }}
                </h3>
                <div
                    class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05)]"
                >
                    <button
                        v-for="(it, i) in g.items"
                        :key="it.title"
                        class="m-ripple relative flex min-h-14 w-full items-center gap-4 px-4 py-2 text-left active:bg-black/[.03]"
                        @click="tap(it.run)"
                    >
                        <component
                            :is="it.icon"
                            :size="22"
                            :stroke-width="1.8"
                            class="shrink-0"
                            :class="
                                it.danger ? 'text-[#ef4444]' : 'text-[#44474e]'
                            "
                        />
                        <span
                            class="min-w-0 flex-1 truncate text-[15.5px]"
                            :class="
                                it.danger ? 'font-medium text-[#ef4444]' : ''
                            "
                            >{{ $t(it.title) }}</span
                        >
                        <span
                            v-if="it.value"
                            class="shrink-0 text-[13.5px] tabular-nums"
                            :class="
                                it.alert
                                    ? 'font-semibold text-[#ef4444]'
                                    : 'text-[#737373]'
                            "
                            >{{ $t(it.value) }}</span
                        >
                        <ChevronRight
                            v-if="!it.danger"
                            :size="18"
                            class="shrink-0 text-[#c4c4c4]"
                        />
                        <i
                            v-if="i"
                            class="absolute inset-x-0 top-0 ml-[54px] h-px bg-[#f0f0f2]"
                        />
                    </button>
                </div>
            </section>
        </div>
    </MPage>
</template>
