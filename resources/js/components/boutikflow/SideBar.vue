<script setup lang="ts">
import {
    Activity,
    FileChartColumn,
    Building2,
    CalendarDays,
    ChevronDown,
    PanelLeftClose,
    PanelLeftOpen,
    FileText,
    KeyRound,
    LayoutDashboard,
    Percent,
    Power,
    Receipt,
    Settings,
    Store,
    UserRound,
    Wallet,
    AlertTriangle,
} from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import type { Component } from 'vue';
import type { ManagerTab, TenantTab } from './types';
import { signOut } from './signOut';
import { urlFor } from './routing';
import { sidebarFolded as folded, toggleSidebar } from './sidebarState';
import { useBoutikFlowStore } from './useBoutikFlowStore';

const {
    role,
    managerTab,
    tenantTab,
    navFilter,
    tenantBalanceOwed,
    currentTenant,
    isAddShopModalOpen,
    openRentShopModal,
} = useBoutikFlowStore();

type Tag = { text: string; color: string };
type NavLink = {
    label: string;
    tab?: string;
    filter?: string;
    action?: () => void;
    icon?: Component;
    badge?: number;
    tag?: Tag;
};
type NavGroup = { label: string; icon: Component; children: NavLink[] };
type NavSection = { title?: string; links: (NavLink | NavGroup)[] };

const isGroup = (l: NavLink | NavGroup): l is NavGroup => 'children' in l;

// Flat links shown above the sections (like Dashboard / Messages / Calendar)
const topLinks = computed<NavLink[]>(() =>
    role.value === 'manager'
        ? [
              { label: 'Dashboard', tab: 'overview', icon: LayoutDashboard },
              { label: 'Agenda', tab: 'agenda', icon: CalendarDays },
              ...(isZoneManager.value
                  ? []
                  : [{ label: 'Activity Log', tab: 'activity', icon: Activity }]),
          ]
        : [{ label: 'My Dashboard', tab: 'dashboard', icon: LayoutDashboard }],
);

import { actingUser, can, initialsOf, isAdmin, isZoneManager } from './access';
const sections = computed<NavSection[]>(() =>
    role.value === 'manager'
        ? [
              {
                  title: 'Operations',
                  links: [
                      {
                          label: 'Spaces',
                          icon: Store,
                          children: [
                              {
                                  label: 'Manage Spaces',
                                  tab: 'shops',
                                  filter: 'All',
                              },
                              ...(isZoneManager.value
                                  ? []
                                  : [
                                        {
                                            label: 'Create Space',
                                            action: () =>
                                                (isAddShopModalOpen.value = true),
                                            tag: { text: 'New', color: 'bg-bf-accent' },
                                        },
                                    ]),
                              {
                                  label: 'Tenants',
                                  tab: 'tenants',
                                  filter: 'All',
                              },
                              ...(isZoneManager.value
                                  ? []
                                  : [
                                        { label: 'Zones', tab: 'zones' },
                                        { label: 'Shop Operations', tab: 'operations' },
                                        { label: 'Shop Issues', tab: 'issues' },
                                    ]),
                          ],
                      },
                      {
                          label: 'Subscriptions',
                          icon: KeyRound,
                          children: [
                              { label: 'Manage Subscriptions', tab: 'leases' },
                              {
                                  label: 'Rent a Shop',
                                  action: () => openRentShopModal(),
                                  tag: { text: 'Lease', color: 'bg-[#5856D6]' },
                              },
                          ],
                      },
                      {
                          label: 'Billing',
                          icon: Wallet,
                          children: [
                              {
                                  label: 'Invoices',
                                  tab: 'billing',
                                  filter: 'All',
                              },
                              { label: 'Payments', tab: 'receipts' },
                              { label: 'Reminders', tab: 'reminders' },
                          ],
                      },
                      ...(isAdmin.value
                          ? [
                                {
                                    label: 'Commissions',
                                    icon: Percent,
                                    tab: 'commissions' as const,
                                },
                            ]
                          : []),
                  ],
              },
              {
                  title: isZoneManager.value ? 'Settings' : 'Reports & Settings',
                  links: [
                      ...(isZoneManager.value || !can('View reports') ? [] : [{
                          label: 'Reports',
                          icon: FileChartColumn,
                          children: [
                              {
                                  label: 'Rent Collection',
                                  tab: 'rep-collection',
                              },
                              {
                                  label: 'Collections by Collector',
                                  tab: 'collections',
                              },
                              { label: 'Arrears Ageing', tab: 'rep-aging' },
                              {
                                  label: 'Tenant Statements',
                                  tab: 'rep-statement',
                              },
                              ...(isAdmin.value
                                  ? [
                                        {
                                            label: 'Commission Report',
                                            tab: 'rep-commission',
                                        },
                                    ]
                                  : []),
                              { label: 'Stats', tab: 'stats' },
                          ],
                      }]),
                      {
                          label: 'Configuration',
                          icon: Settings,
                          children: [
                              ...(isZoneManager.value
                                  ? []
                                  : [{ label: 'General Settings', tab: 'settings' }]),
                              { label: 'My Profile', tab: 'profile' },
                              ...(can('Manage users') && !isZoneManager.value
                                  ? [{ label: 'Users & User Roles', tab: 'roles' }]
                                  : []),
                              ...(isAdmin.value
                                  ? [
                                        {
                                            label: 'Commission Rates',
                                            tab: 'commission-rates',
                                        },
                                        {
                                            label: 'Existing Tenants',
                                            tab: 'existing-tenants',
                                        },
                                    ]
                                  : []),
                          ],
                      },
                  ],
              },
          ]
        : [
              {
                  title: 'My Space',
                  links: [
                      {
                          label: 'My Subscribed Shops',
                          icon: Store,
                          children: [
                              { label: 'Shop Cards & Leases', tab: 'my-shops' },
                              {
                                  label: 'My Subscriptions',
                                  tab: 'subscriptions',
                              },
                          ],
                      },
                      {
                          label: 'Issues',
                          icon: AlertTriangle,
                          children: [
                              { label: 'Issues on my shops', tab: 'issues' },
                          ],
                      },
                      {
                          label: 'Billing',
                          icon: FileText,
                          children: [
                              {
                                  label: 'Invoices & Bills',
                                  tab: 'invoices',
                                  badge: tenantBalanceOwed.value > 0 ? 1 : 0,
                              },
                              { label: 'Payment Receipts', tab: 'receipts' },
                          ],
                      },
                  ],
              },
              {
                  title: 'Account',
                  links: [
                      {
                          label: 'My Profile',
                          icon: UserRound,
                          children: [
                              { label: 'My details', tab: 'profile' },
                          ],
                      },
                  ],
              },
          ],
);

const currentTab = computed(() =>
    role.value === 'manager' ? managerTab.value : tenantTab.value,
);

const isActive = (l: NavLink) => {
    if (l.action || !l.tab || currentTab.value !== l.tab) return false;
    if (!l.filter) return true;
    const f = navFilter.value?.tab === l.tab ? navFilter.value.value : null;
    return f ? f === l.filter : l.filter === 'All' || l.filter === 'collection';
};

const go = (l: NavLink) => {
    if (l.action) return l.action();
    if (!l.tab) return;
    if (role.value === 'manager') managerTab.value = l.tab as ManagerTab;
    else tenantTab.value = l.tab as TenantTab;
    navFilter.value = l.filter
        ? { tab: l.tab, value: l.filter, n: Date.now() }
        : null;
};

// Every page item is a real link (its URL shows on hover, and Ctrl/middle-click opens it in a new tab);
// a plain click still switches page inside the app.
const hrefOf = (l: NavLink) =>
    l.action || !l.tab ? undefined : urlFor(role.value, l.tab, l.filter);
const nav = (e: MouseEvent, l: NavLink) => {
    if (hrefOf(l) && (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button !== 0)) return;
    e.preventDefault();
    go(l);
};

const openGroups = reactive<Record<string, boolean>>({});
const isOpen = (g: NavGroup) =>
    openGroups[g.label] ?? g.children.some(isActive);
// Folded: a group icon opens its pages in a small menu beside it; the sidebar stays folded.
const flyout = ref<{ group: NavGroup; top: number } | null>(null);
const toggle = (g: NavGroup, e?: MouseEvent) => {
    if (folded.value) {
        if (flyout.value?.group === g) return (flyout.value = null);
        const r = (e?.currentTarget as HTMLElement | undefined)?.getBoundingClientRect();
        const room = window.innerHeight - 48 * (g.children.length + 1) - 16;
        flyout.value = { group: g, top: Math.max(8, Math.min(r?.top ?? 80, room)) };
        return;
    }
    openGroups[g.label] = !isOpen(g);
};
const pickFromFlyout = (e: MouseEvent, c: NavLink) => {
    nav(e, c);
    flyout.value = null;
};
watch([folded, currentTab], () => (flyout.value = null));
const onKey = (e: KeyboardEvent) => {
    if (e.key === 'Escape') flyout.value = null;
};
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
const groupActive = (g: NavGroup) => g.children.some(isActive);

const linkBase =
    'flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-sm font-medium transition-colors';
const on = 'bg-blue-50 text-bf-accent shadow-sm';
const off = 'text-slate-600 hover:bg-slate-100 hover:text-slate-900';
</script>

<template>
    <aside
        class="fixed inset-y-0 left-0 z-30 flex flex-col overflow-hidden border-r border-slate-200 bg-bf-surface/70 backdrop-blur-2xl backdrop-saturate-150 transition-[width] duration-200"
        :class="folded ? 'w-16' : 'w-64'"
        :data-folded="folded || undefined"
    >
        <!-- Brand -->
        <div
            class="flex shrink-0 gap-2.5 pt-4 pb-4"
            :class="folded ? 'flex-col items-center px-2' : 'items-center px-4'"
        >
            <div
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-bf-accent text-white shadow-md shadow-blue-900/20"
            >
                <Building2 class="h-5 w-5" />
            </div>
            <div v-if="!folded" class="flex min-w-0 flex-col leading-tight">
                <span
                    class="text-base font-bold tracking-tight text-slate-900"
                    >{{ $t('BoutikFlow') }}</span
                >
                <span class="truncate text-xs font-medium text-slate-500">{{
                    trans('Property Management')
                }}</span>
            </div>
            <button
                type="button"
                class="grid h-8 w-8 shrink-0 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                :class="!folded && 'ml-auto'"
                :title="folded ? $t('Unfold the menu') : $t('Fold the menu')"
                :aria-label="folded ? $t('Unfold the menu') : $t('Fold the menu')"
                :aria-expanded="!folded"
                data-test="sidebar-toggle"
                @click="toggleSidebar"
            >
                <PanelLeftOpen v-if="folded" class="h-[18px] w-[18px]" />
                <PanelLeftClose v-else class="h-[18px] w-[18px]" />
            </button>
        </div>

        <!-- Nav -->
        <nav class="bf-scroll flex-1 overflow-y-auto px-2.5">
            <component
                :is="hrefOf(l) ? 'a' : 'button'"
                v-for="l in topLinks"
                :key="l.label"
                :href="hrefOf(l)"
                :type="hrefOf(l) ? undefined : 'button'"
                :class="[linkBase, 'mb-1', isActive(l) ? on : off, folded && 'justify-center']"
                :title="folded ? trans(l.label) : undefined"
                @click="nav($event, l)"
            >
                <component :is="l.icon" class="h-5 w-5 shrink-0" />
                <span v-if="!folded" class="flex-1 truncate text-left">{{
                    trans(l.label)
                }}</span>
            </component>

            <section
                v-for="(s, i) in sections"
                :key="s.title ?? i"
                class="mt-4 mb-4"
            >
                <div
                    v-if="folded && i > 0"
                    class="mx-2 mb-2 border-t border-slate-200"
                />
                <p
                    v-if="s.title && !folded"
                    class="px-2 pt-1 pb-1 text-[11px] font-bold tracking-wider text-slate-400 uppercase"
                >
                    {{ trans(s.title) }}
                </p>
                <div class="flex flex-col gap-px">
                    <template v-for="l in s.links" :key="l.label">
                        <div v-if="isGroup(l)">
                            <button
                                type="button"
                                :class="[
                                    linkBase,
                                    folded
                                        ? ['justify-center', groupActive(l) ? on : off]
                                        : isOpen(l)
                                          ? 'text-slate-900'
                                          : off,
                                ]"
                                :title="folded ? trans(l.label) : undefined"
                                :aria-expanded="folded ? flyout?.group === l : isOpen(l)"
                                @click="toggle(l, $event)"
                            >
                                <component
                                    :is="l.icon"
                                    class="h-5 w-5 shrink-0"
                                />
                                <span v-if="!folded" class="flex-1 truncate text-left">{{
                                    trans(l.label)
                                }}</span>
                                <ChevronDown
                                    v-if="!folded"
                                    class="h-4 w-4 shrink-0 transition-transform"
                                    :class="isOpen(l) && 'rotate-180'"
                                />
                            </button>
                            <div
                                v-show="isOpen(l) && !folded"
                                class="ml-3.5 flex flex-col gap-y-1.5 border-l border-slate-200 py-1.5 pl-2.5"
                            >
                                <component
                                    :is="hrefOf(c) ? 'a' : 'button'"
                                    v-for="c in l.children"
                                    :key="c.label"
                                    :href="hrefOf(c)"
                                    :type="hrefOf(c) ? undefined : 'button'"
                                    class="flex items-center rounded-lg px-2.5 py-1.5 text-sm font-medium transition-colors"
                                    :class="isActive(c) ? on : off"
                                    @click="nav($event, c)"
                                >
                                    <span class="flex-1 truncate text-left">{{
                                        trans(c.label)
                                    }}</span>
                                    <span
                                        v-if="c.badge"
                                        class="flex h-4 min-w-4 shrink-0 items-center justify-center rounded-full bg-[#FF3B30] px-1 text-[10px] leading-none font-semibold text-white tabular-nums"
                                        >{{ $tr(c.badge) }}</span
                                    >
                                    <span
                                        v-if="c.tag"
                                        class="shrink-0 rounded-full px-1.5 py-0.5 text-[9px] leading-none font-black text-white"
                                        :class="c.tag.color"
                                        >{{ trans(c.tag.text) }}</span
                                    >
                                </component>
                            </div>
                        </div>
                        <component
                            :is="hrefOf(l) ? 'a' : 'button'"
                            v-else
                            :href="hrefOf(l)"
                            :type="hrefOf(l) ? undefined : 'button'"
                            :class="[linkBase, isActive(l) ? on : off, folded && 'justify-center']"
                            :title="folded ? trans(l.label) : undefined"
                            @click="nav($event, l)"
                        >
                            <component
                                :is="l.icon"
                                v-if="l.icon"
                                class="h-5 w-5 shrink-0"
                            />
                            <span
                                v-else-if="folded"
                                class="grid h-5 w-5 shrink-0 place-items-center text-xs font-bold"
                                >{{ trans(l.label).charAt(0) }}</span
                            >
                            <span v-if="!folded" class="flex-1 truncate text-left">{{
                                trans(l.label)
                            }}</span>
                        </component>
                    </template>
                </div>
            </section>
        </nav>

        <!-- Footer: profile -->
        <div class="shrink-0 border-t border-slate-200 px-2.5 pt-2 pb-3">
            <div class="flex items-center gap-2">
                <div
                    class="flex min-w-0 flex-1 items-center rounded-xl border border-slate-200 bg-slate-50"
                    :class="folded ? 'flex-col gap-1.5 px-0 py-1.5' : 'gap-2.5 px-2.5 py-2'"
                >
                    <div
                        :title="folded ? (role === 'manager' ? actingUser.name : currentTenant.contactName) : undefined"
                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-bf-accent to-[#5856D6] text-xs font-bold text-white"
                    >
                        {{
                            role === 'manager'
                                ? initialsOf(actingUser.name)
                                : currentTenant.avatarInitials
                        }}
                    </div>
                    <div v-if="!folded" class="flex min-w-0 flex-col leading-tight">
                        <span
                            class="truncate text-sm font-medium text-slate-900"
                            >{{
                                role === 'manager'
                                    ? actingUser.name
                                    : currentTenant.contactName
                            }}</span
                        >
                        <span class="truncate text-xs text-slate-500">{{
                            role === 'manager'
                                ? $tr(actingUser.role)
                                : $t('Tenant')
                        }}</span>
                    </div>
                    <button
                        type="button"
                        :title="$t('Sign out')"
                        :aria-label="$t('Sign out')"
                        data-test="logout-button"
                        class="grid h-7 w-7 shrink-0 place-items-center rounded-lg text-slate-400"
                        :class="[!folded && 'ml-auto', 'transition hover:bg-rose-50 hover:text-rose-600']"
                        @click="signOut"
                    >
                        <Power class="h-4 w-4" />
                    </button>
                </div>
            </div>
        </div>
    </aside>

    <!-- Folded sidebar: the pages of a group, beside its icon -->
    <Teleport to="body">
        <div
            v-if="folded && flyout"
            class="fixed inset-0 z-40"
            @click="flyout = null"
        />
        <div
            v-if="folded && flyout"
            class="fixed left-[68px] z-50 w-60 rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl"
            :style="{ top: `${flyout.top}px` }"
            role="menu"
        >
            <p
                class="px-2.5 pt-1.5 pb-1 text-[11px] font-bold tracking-wider text-slate-400 uppercase"
            >
                {{ trans(flyout.group.label) }}
            </p>
            <component
                :is="hrefOf(c) ? 'a' : 'button'"
                v-for="c in flyout.group.children"
                :key="c.label"
                :href="hrefOf(c)"
                :type="hrefOf(c) ? undefined : 'button'"
                role="menuitem"
                class="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-sm font-medium transition-colors"
                :class="isActive(c) ? on : off"
                @click="pickFromFlyout($event, c)"
            >
                <span class="flex-1 truncate text-left">{{ trans(c.label) }}</span>
                <span
                    v-if="c.badge"
                    class="flex h-4 min-w-4 shrink-0 items-center justify-center rounded-full bg-[#FF3B30] px-1 text-[10px] leading-none font-semibold text-white tabular-nums"
                    >{{ $tr(c.badge) }}</span
                >
                <span
                    v-if="c.tag"
                    class="shrink-0 rounded-full px-1.5 py-0.5 text-[9px] leading-none font-black text-white"
                    :class="c.tag.color"
                    >{{ trans(c.tag.text) }}</span
                >
            </component>
        </div>
    </Teleport>
</template>
