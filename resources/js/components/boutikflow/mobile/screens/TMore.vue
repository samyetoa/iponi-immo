<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import {
    ChevronRight,
    FileText,
    LogOut,
    Settings,
    TriangleAlert,
    UserRound,
} from '@lucide/vue';
import { computed } from 'vue';
import type { Component } from 'vue';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import MPage from '../MPage.vue';
import { openSheet, push, selectTab, vibrate, signOutNow } from '../nav';
import { reports } from '../../shopLogs';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';

const {
    currentTenant: t,
    tenantShops,
    tenantLeases,
    pushToast,
} = useBoutikFlowStore();
const signOut = () =>
    openSheet('ActionSheet', {
        title: 'Sign out of BoutikFlow?',
        options: [{ label: 'Sign out', value: 'out', destructive: true }],
        onSelect: () => void signOutNow(),
    });
const openIssues = computed(
    () =>
        reports.filter(
            (r) =>
                tenantShops.value.some((x) => x.id === r.shopId) &&
                r.status !== 'Resolved',
        ).length,
);

type Item = {
    icon: Component;
    title: string;
    value?: string;
    alert?: boolean;
    run: () => void;
    danger?: boolean;
};
const groups = computed<{ h: string; items: Item[] }[]>(() => [
    {
        h: 'My rentals',
        items: [
            {
                icon: FileText,
                title: 'My subscriptions',
                value: String(tenantLeases.value.length),
                run: () => push('TSubscriptions'),
            },
            {
                icon: TriangleAlert,
                title: 'Shop issues',
                value: openIssues.value
                    ? trans(':a open', { a: String(openIssues.value) })
                    : undefined,
                alert: openIssues.value > 0,
                run: () => push('TIssues'),
            },
        ],
    },
    {
        h: 'Settings',
        items: [
            {
                icon: UserRound,
                title: 'My profile',
                run: () => push('TProfile'),
            },
            { icon: Settings, title: 'Settings', run: () => push('MSettings') },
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
            <button
                class="m-ripple -mx-1 mb-4 flex w-[calc(100%+8px)] items-center gap-4 rounded-2xl px-1 py-2 text-left active:bg-black/[.04]"
                @click="tap(() => push('TProfile'))"
            >
                <AvatarInitialsComponent
                    :name="t.contactName"
                    size="xl"
                    class="shrink-0"
                />
                <span class="min-w-0 flex-1">
                    <span
                        class="block truncate text-[19px] leading-6 font-bold tracking-tight"
                        >{{ t.contactName }}</span
                    >
                    <span class="block truncate text-[13px] text-[#737373]"
                        >{{ $t('Tenant') }} · {{ t.phone }}</span
                    >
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
                            class="flex-1 text-[16px]"
                            :class="it.danger ? 'text-[#ef4444]' : ''"
                            >{{ $t(it.title) }}</span
                        >
                        <span
                            v-if="it.value"
                            class="text-[14px]"
                            :class="
                                it.alert
                                    ? 'font-semibold text-[#ef4444]'
                                    : 'text-[#737373]'
                            "
                            >{{ $tr(it.value) }}</span
                        >
                        <ChevronRight
                            v-if="!it.danger"
                            :size="18"
                            class="shrink-0 text-[#c4c4c4]"
                        />
                        <i
                            v-if="i < g.items.length - 1"
                            class="absolute right-0 bottom-0 left-[58px] h-px bg-[#f0f0f2]"
                        />
                    </button>
                </div>
            </section>
        </div>
    </MPage>
</template>
