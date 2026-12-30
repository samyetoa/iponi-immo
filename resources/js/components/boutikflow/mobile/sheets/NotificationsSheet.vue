<script setup lang="ts">
import { Bell, CircleAlert, Clock, Wallet } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { closeSheet, push, vibrate } from '../nav';
import { daysBetween, TODAY } from '../../shared';
import { useNotifications } from '../notifications';

const { notifs, unread, isRead, markRead, markAll } = useNotifications();
const TONE = {
    red: ['#ef4444', CircleAlert],
    orange: ['#f97316', Clock],
    green: ['#65a30d', Wallet],
} as const;
const ago = (iso: string) => {
    const d = daysBetween(iso, TODAY);
    return d <= 0 ? trans('today') : d === 1 ? trans('yesterday') : trans(':a days ago', { a: String(d) });
};
const open = (n: (typeof notifs.value)[number]) => {
    vibrate(6);
    markRead(n);
    closeSheet();
    push(n.screen, n.props);
};
</script>

<template>
    <div class="pb-2">
        <div class="flex items-center justify-between px-4 pb-2">
            <h2 class="text-[17px] leading-6 font-medium">
                {{ $t('Notifications') }}
            </h2>
            <button
                v-if="unread"
                class="h-9 rounded-full px-3 text-[14px] font-medium text-[#0071e3] active:bg-black/10"
                @click="markAll"
            >
                {{ $t('Mark all read') }}
            </button>
        </div>
        <div
            v-if="!notifs.length"
            class="grid place-items-center gap-2 px-8 py-12 text-center text-[#737373]"
        >
            <Bell :size="32" />
            <p>{{ $t("You're all caught up") }}</p>
        </div>
        <button
            v-for="n in notifs"
            :key="n.id"
            class="m-ripple flex w-full items-start gap-4 px-4 py-3 text-left"
            @click="open(n)"
        >
            <span
                class="grid size-10 shrink-0 place-items-center rounded-full"
                :style="{
                    background: TONE[n.tone][0] + '1f',
                    color: TONE[n.tone][0],
                }"
                ><component :is="TONE[n.tone][1]" :size="20"
            /></span>
            <span class="min-w-0 flex-1">
                <span
                    class="block text-[15px] leading-5"
                    :class="
                        isRead(n)
                            ? 'text-[#525252]'
                            : 'font-semibold text-[#171717]'
                    "
                    >{{ $tr(n.title) }}</span
                >
                <span class="block truncate text-[13.5px] text-[#737373]">{{
                    $tr(n.detail)
                }}</span>
                <span class="block text-[12px] text-[#737373]">{{
                    $tr(ago(n.at))
                }}</span>
            </span>
            <i
                v-if="!isRead(n)"
                class="mt-2 size-2.5 shrink-0 rounded-full bg-[#0071e3]"
            />
        </button>
    </div>
</template>
