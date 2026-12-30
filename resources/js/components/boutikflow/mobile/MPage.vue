<script setup lang="ts">
import { ArrowLeft, Bell } from '@lucide/vue';
import { computed, inject, ref, useSlots, watchEffect } from 'vue';
import { usePage } from '@inertiajs/vue3';
import MAvatar from './MAvatar.vue';
import { useNotifications } from './notifications';
import { useBoutikFlowStore } from '../useBoutikFlowStore';
import { actingUser } from '../access';
import { heroScrolled, openSheet, pop, selectTab, stackOf } from './nav';
import type { Screen } from './nav';

// Material 3 top app bar (as vema-blog admin): 56px flat, tonal on scroll,, back arrow in a 48px target, 22px title, 48px trailing actions.
// `large` shows an Airbnb-style headline under the bar on tab roots.
const props = withDefaults(
    defineProps<{
        title: string;
        large?: boolean;
        bg?: string;
        bleed?: boolean;
        bell?: boolean;
    }>(),
    { large: true, bg: 'var(--m-bg)', bell: true },
);

const ctx = inject<{ screen: Screen; tab: string }>('screenCtx');
const top = ref(0);
const { unread } = useNotifications();
const page = usePage<{ role: string }>();
const { currentTenant } = useBoutikFlowStore();
// Home root shows the signed-in user's avatar instead of the title.
const isHomeRoot = computed(() => ctx?.tab === 'home' && index.value === 0);
const initials = computed(
    () =>
        (page.props.role === 'tenant'
            ? currentTenant.value?.avatarInitials
            : null) ?? (actingUser.value.name.split(' ').map((w) => w[0]).join('').slice(0, 2).toUpperCase() || 'ME'),
);
const userName = computed(
    () =>
        (page.props.role === 'tenant'
            ? currentTenant.value?.contactName
            : null) ?? actingUser.value.name,
);
const openAccount = () =>
    selectTab(page.props.role === 'tenant' ? 'more' : 'more');
// Read on every render: a screen can show its bottom bar later (e.g. the "Select" bar).
const slots = useSlots();
const bottomPad = () => (slots.bottom ? '88px' : '0px');

watchEffect(() => {
    if (ctx) ctx.screen.title = props.title;
});

const index = computed(() =>
    ctx ? stackOf(ctx.tab).findIndex((s) => s.id === ctx.screen.id) : 0,
);
const scrolled = computed(() => top.value > (props.bleed ? 220 : 4));
const overImage = computed(() => props.bleed && !scrolled.value);
const showTitle = computed(() => (props.bleed ? scrolled.value : true));
// Declared after `index` / `scrolled` so the immediate run doesn't hit them before initialisation.
watchEffect(() => {
    if (props.bleed && isHomeRoot.value) heroScrolled.value = scrolled.value;
});
</script>

<template>
    <div class="absolute inset-0 overflow-hidden" :style="{ background: bg }">
        <header
            class="m-bar absolute inset-x-0 top-0 z-20 flex items-center gap-1 pr-1 pl-1 transition-[background,box-shadow] duration-200"
            :class="scrolled ? 'm-bar-scrolled' : ''"
            :style="{
                paddingTop: 'var(--safe-top)',
                height: 'calc(var(--safe-top) + 56px)',
                background: scrolled ? 'var(--m-bar)' : 'transparent',
            }"
        >
            <button
                v-if="index > 0"
                :aria-label="$t('Back')"
                class="m-ripple grid size-12 shrink-0 place-items-center rounded-full"
                @click="pop()"
            >
                <span
                    class="grid size-10 place-items-center rounded-full transition"
                    :class="
                        overImage
                            ? 'bg-white text-[#171717] shadow-[0_2px_8px_rgba(0,0,0,.25)]'
                            : 'text-[#171717]'
                    "
                    ><ArrowLeft :size="24" :stroke-width="2"
                /></span>
            </button>
            <button
                v-if="isHomeRoot"
                :aria-label="$t('Account')"
                class="m-ripple ml-2 flex h-12 min-w-0 flex-1 items-center gap-3 rounded-full pr-3 text-left"
                @click="openAccount"
            >
                <span
                    class="rounded-full transition-shadow duration-200"
                    :class="
                        overImage
                            ? 'shadow-[0_0_0_2px_rgba(255,255,255,.55)]'
                            : ''
                    "
                    ><MAvatar :initials="initials" :size="36"
                /></span>
                <span
                    class="min-w-0 truncate text-[16px] leading-5 font-semibold transition-colors"
                    :class="overImage ? 'text-white' : 'text-[#171717]'"
                    >{{ $tr(userName) }}</span
                >
            </button>
            <h2
                v-else
                class="min-w-0 flex-1 truncate text-[17px] leading-6 font-semibold text-[#171717] transition-opacity duration-200"
                :class="index > 0 ? 'pl-1' : 'pl-3'"
                :style="{ opacity: showTitle ? 1 : 0 }"
            >
                {{ $tr(title) }}
            </h2>
            <div
                class="m-trailing flex items-center"
                :class="overImage ? 'm-over' : ''"
            >
                <slot name="trailing" />
            </div>
            <button
                v-if="bell"
                :aria-label="$t('Notifications')"
                class="m-ripple relative mr-2 grid size-10 shrink-0 place-items-center rounded-full transition-colors duration-200"
                :class="
                    overImage
                        ? isHomeRoot
                            ? 'bg-white/20 text-white ring-1 ring-white/30 backdrop-blur-md active:bg-white/30'
                            : 'bg-white text-[#171717] shadow-[0_2px_8px_rgba(0,0,0,.25)]'
                        : ''
                "
                @click="openSheet('NotificationsSheet')"
            >
                <Bell :size="20" :stroke-width="2" />
                <span
                    v-if="unread"
                    class="absolute top-0 right-0 grid h-[15px] min-w-[15px] place-items-center rounded-full bg-[#ef4444] px-[3px] text-[9px] leading-none font-bold text-white ring-2 transition-colors"
                    :class="
                        overImage && isHomeRoot
                            ? 'ring-[#1a7fe9]'
                            : 'ring-[#f5f5f7]'
                    "
                    >{{ unread > 9 ? '9+' : unread }}</span
                >
            </button>
        </header>

        <div
            class="m-scroll absolute inset-0 overflow-y-auto overscroll-y-contain"
            :style="{
                paddingTop: bleed ? '0px' : 'calc(var(--safe-top) + 56px)',
                paddingBottom: bottomPad(),
            }"
            @scroll.passive="top = ($event.target as HTMLElement).scrollTop"
        >
            <div v-if="!bleed" class="h-1" />
            <slot />
            <div class="h-8" />
        </div>

        <div v-if="$slots.bottom" class="absolute inset-x-0 bottom-0 z-20">
            <slot name="bottom" />
        </div>
    </div>
</template>

<style scoped>
/* Every trailing action becomes a 48×48 Material icon button, whatever the screen passed in. */
.m-trailing :deep(button) {
    display: grid;
    place-items: center;
    width: 48px;
    height: 48px;
    padding: 0;
    border-radius: 9999px;
    color: var(--m-label);
    position: relative;
}
.m-trailing :deep(button:active) {
    background: var(--m-press);
}
.m-over :deep(button) {
    width: 40px;
    height: 40px;
    margin: 4px;
    background: var(--m-over-btn);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.25);
}
</style>
