<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    BatteryFull,
    Building2,
    FileText,
    House,
    LayoutGrid,
    Receipt,
    ShieldCheck,
    Signal,
    Store,
    Users2,
    Wallet,
    Wifi,
} from '@lucide/vue';
import {
    computed,
    onBeforeUnmount,
    reactive,
    ref,
    watch,
    watchEffect,
} from 'vue';
import type { Component } from 'vue';
import { useBoutikFlowStore } from '../useBoutikFlowStore';
import { chromeOverride, isDark } from './theme';
import {
    activeTab,
    closeSheet,
    depth,
    heroScrolled,
    initTabs,
    navMode,
    openSheet,
    pop,
    push,
    selectTab,
    sheet,
    stackOf,
} from './nav';
import ScreenHost from './ScreenHost.vue';
import { SHEETS } from './screens';

defineProps<{ frame?: boolean }>();

type Tab = {
    key: string;
    label: string;
    root: string;
    icon: Component;
    badge?: () => number;
    fab?: boolean;
    sheet?: string;
};

const page = usePage<{ role: 'manager' | 'tenant'; tab: string }>();
const { debtorBadgeCount, tenantInvoices, toasts } = useBoutikFlowStore();

const MANAGER: Tab[] = [
    { key: 'home', label: 'Home', root: 'MHome', icon: House },
    {
        key: 'subscriptions',
        label: 'Subscriptions',
        root: 'MSubscriptions',
        icon: FileText,
    },
    {
        key: 'payments',
        label: 'Payments',
        root: 'MPayments',
        icon: Wallet,
        badge: () => debtorBadgeCount.value,
    },
    { key: 'tenants', label: 'Tenants', root: 'MTenants', icon: Users2 },
    { key: 'more', label: 'More', root: 'MMore', icon: LayoutGrid },
];
const TENANT: Tab[] = [
    { key: 'home', label: 'Home', root: 'THome', icon: House },
    { key: 'shops', label: 'My shops', root: 'TShops', icon: Store },
    {
        key: 'invoices',
        label: 'Invoices',
        root: 'TInvoices',
        icon: Receipt,
        badge: () =>
            tenantInvoices.value.filter((i) => i.amountDue > i.amountPaid)
                .length,
    },
    {
        key: 'receipts',
        label: 'Receipts',
        root: 'TReceipts',
        icon: ShieldCheck,
    },
    { key: 'more', label: 'More', root: 'TMore', icon: LayoutGrid },
];

const navItems = computed(() =>
    page.props.role === 'tenant' ? TENANT : MANAGER,
);
// Sheet destinations and the + button are not screens: no navigation stack for them.
const tabs = computed(() => navItems.value.filter((t) => !t.sheet));
const tapTab = (t: Tab) => (t.sheet ? openSheet(t.sheet) : selectTab(t.key));

const INITIAL: Record<'manager' | 'tenant', Record<string, string>> = {
    manager: {
        shops: 'more',
        billing: 'payments',
        receipts: 'payments',
        leases: 'subscriptions',
        tenants: 'tenants',
        overview: 'home',
    },
    tenant: {
        'my-shops': 'shops',
        invoices: 'invoices',
        receipts: 'receipts',
        dashboard: 'home',
    },
};
watch(
    () => page.props.role,
    () => {
        initTabs(tabs.value);
        const want = INITIAL[page.props.role]?.[page.props.tab];
        if (want && tabs.value.some((t) => t.key === want))
            activeTab.value = want;
        // Shops now lives in More: opening /shops lands on More › Shops
        if (page.props.role === 'manager' && page.props.tab === 'shops')
            push('MShops');
    },
    { immediate: true },
);

// Browser / PWA status-bar colour follows the screen: brand blue over the Home hero, the canvas colour elsewhere.
watchEffect(() => {
    // Dark mode: the bar always matches the app canvas for a seamless, immersive look.
    if (isDark.value) chromeOverride.value = '#1d1d30';
    else
        chromeOverride.value =
            activeTab.value === 'home' &&
            depth.value === 1 &&
            !heroScrolled.value
                ? '#0071e3'
                : '#f5f5f7';
});
onBeforeUnmount(() => (chromeOverride.value = null));

// ── Edge swipe-back (iOS interactive pop) ──
const stage = ref<HTMLElement | null>(null);
const drag = reactive({ active: false, committing: false, x: 0 });
let startX = 0,
    startY = 0,
    tracking = false,
    decided = false;

function ts(e: TouchEvent) {
    if (depth.value <= 1 || !stage.value) return;
    const t = e.touches[0];
    if (t.clientX - stage.value.getBoundingClientRect().left > 26) return;
    tracking = true;
    decided = false;
    startX = t.clientX;
    startY = t.clientY;
}
function tm(e: TouchEvent) {
    if (!tracking) return;
    const t = e.touches[0];
    const dx = t.clientX - startX,
        dy = t.clientY - startY;
    if (!decided) {
        if (Math.abs(dy) > Math.abs(dx) && Math.abs(dy) > 8) {
            tracking = false;
            return;
        }
        if (Math.abs(dx) > 6) {
            decided = true;
            drag.active = true;
        }
    }
    if (decided) drag.x = Math.max(0, dx);
}
function te() {
    tracking = false;
    if (!drag.active) return;
    const w = stage.value?.clientWidth ?? 390;
    if (drag.x > w * 0.33) {
        drag.committing = true;
        drag.x = w;
        setTimeout(() => {
            pop('swipe');
            drag.active = false;
            drag.committing = false;
            drag.x = 0;
        }, 380);
    } else {
        drag.active = false;
        drag.x = 0;
    }
}

function layerStyle(tab: string, i: number) {
    const n = stackOf(tab).length;
    if (tab !== activeTab.value || n <= 1) return {};
    const w = stage.value?.clientWidth ?? 390;
    if (i === n - 1) {
        return drag.active || drag.committing
            ? {
                  transform: `translateX(${drag.x}px)`,
                  transition: drag.committing ? undefined : 'none',
              }
            : {};
    }
    return {};
}

// Ink ripple (InkWell): a wave spreads from the touch point on every button.
function ripple(e: PointerEvent) {
    const el = (e.target as HTMLElement).closest(
        'button',
    ) as HTMLElement | null;
    if (
        !el ||
        (el as HTMLButtonElement).disabled ||
        el.hasAttribute('data-no-ripple')
    )
        return; // opt-out for icon-only buttons that must not be touched on press
    const r = el.getBoundingClientRect();
    const d = Math.max(r.width, r.height) * 2;
    const wave = document.createElement('span');
    wave.className = 'm-ripple-wave';
    wave.style.cssText = `width:${d}px;height:${d}px;left:${e.clientX - r.left - d / 2}px;top:${e.clientY - r.top - d / 2}px`;
    el.classList.add('m-ripple-host');
    el.appendChild(wave);
    setTimeout(() => wave.remove(), 650);
}

const transitionName = computed(() =>
    navMode.value === 'swipe' ? 'm-none' : 'm-slide',
);
const bannerToasts = computed(() => toasts.value.slice(-2));

// ── Sheet swipe-to-dismiss ──
// Sheets that fill the whole phone like a page (no drag handle, no dimmed gap above)
const FULL_SHEETS = new Set([
    'RentSheet',
    'RecordPaymentSheet',
    'AddZoneSheet',
    'NewWorkOrderSheet',
    'RecordIssueSheet',
    'ReportProblemSheet',
]);
const fullSheet = computed(
    () => !!sheet.value && FULL_SHEETS.has(sheet.value.name),
);
const sheetY = ref(0);
let sy = 0,
    sdrag = false;
const sts = (e: TouchEvent) => {
    sy = e.touches[0].clientY;
    sdrag = true;
};
const stm = (e: TouchEvent) => {
    if (sdrag) sheetY.value = Math.max(0, e.touches[0].clientY - sy);
};
const ste = () => {
    sdrag = false;
    if (sheetY.value > 110) closeSheet();
    sheetY.value = 0;
};
</script>

<template>
    <div
        :class="
            frame
                ? 'grid min-h-screen place-items-center bg-[#d2d2d7] py-8 dark:bg-[#0c0c16]'
                : 'm-root fixed inset-0 bg-[#f5f5f7]'
        "
    >
        <div
            class="m-app relative overflow-hidden bg-[#f5f5f7] text-[#171717] select-none"
            @pointerdown="ripple"
            :class="
                frame
                    ? 'h-[844px] w-[390px] rounded-[40px] border-[10px] border-black shadow-[0_30px_80px_-20px_rgba(0,0,0,.5)]'
                    : 'size-full'
            "
            :style="{
                '--safe-top': frame ? '50px' : 'env(safe-area-inset-top, 0px)',
                '--safe-bottom': frame
                    ? '22px'
                    : 'env(safe-area-inset-bottom, 0px)',
                fontFamily: `'OPPO Sans', 'OPPO Sans 4.0', 'Manrope', system-ui, -apple-system, 'Segoe UI', sans-serif`,
                letterSpacing: '-0.005em',
            }"
        >
            <!-- Faux status bar (phone-frame preview only) -->
            <div
                v-if="frame"
                class="pointer-events-none absolute inset-x-0 top-0 z-[60] flex h-[50px] items-end justify-between px-9 pb-1.5 text-[15px] font-semibold"
            >
                <span>9:41</span>
                <div
                    class="absolute top-2.5 left-1/2 h-[30px] w-[100px] -translate-x-1/2 rounded-full bg-black"
                />
                <span class="flex items-center gap-1"
                    ><Signal :size="15" /><Wifi :size="15" /><BatteryFull
                        :size="19"
                /></span>
            </div>

            <!-- Stage: one navigation stack per tab -->
            <div
                ref="stage"
                class="absolute inset-x-0 top-0 overflow-hidden"
                style="bottom: calc(64px + var(--safe-bottom))"
                @touchstart.passive="ts"
                @touchmove.passive="tm"
                @touchend="te"
                @touchcancel="te"
            >
                <div
                    v-for="t in tabs"
                    v-show="t.key === activeTab"
                    :key="page.props.role + t.key"
                    class="absolute inset-0"
                >
                    <TransitionGroup
                        :name="transitionName"
                        tag="div"
                        class="absolute inset-0 overflow-hidden"
                    >
                        <div
                            v-for="(s, i) in stackOf(t.key)"
                            :key="s.id"
                            class="m-layer absolute inset-0"
                            :class="[
                                'bg-[#f5f5f7]',
                                i < stackOf(t.key).length - 1 &&
                                !(drag.active || drag.committing)
                                    ? 'm-under'
                                    : '',
                            ]"
                            :style="layerStyle(t.key, i)"
                        >
                            <ScreenHost :screen="s" :tab="t.key" />
                        </div>
                    </TransitionGroup>
                </div>
            </div>

            <!-- Material 3 navigation bar: 80dp, 64×32 indicator pill behind the icon -->
            <nav
                class="m-tabbar absolute inset-x-0 bottom-0 z-30 flex items-start border-t border-black/5 bg-white"
                style="
                    height: calc(64px + var(--safe-bottom));
                    padding-bottom: var(--safe-bottom);
                "
            >
                <button
                    v-for="t in navItems"
                    :key="t.key"
                    class="group relative flex h-14 min-w-0 flex-1 flex-col items-center justify-start gap-0.5 pt-2"
                    :style="t.fab ? 'padding-top:0' : ''"
                    :class="
                        activeTab === t.key && !t.sheet && !t.fab
                            ? 'text-[#0071e3]'
                            : 'text-[#525252]'
                    "
                    :aria-current="activeTab === t.key ? 'page' : undefined"
                    @click="tapTab(t)"
                >
                    <span
                        v-if="t.fab"
                        class="grid size-14 -translate-y-2 place-items-center rounded-full bg-[#0071e3] text-white shadow-[0_1px_3px_rgba(0,0,0,.3),0_4px_8px_3px_rgba(0,0,0,.15)]"
                        ><component
                            :is="t.icon"
                            :size="28"
                            :stroke-width="2"
                        /><span class="sr-only">{{ $tr(t.label) }}</span></span
                    >
                    <span
                        v-else
                        class="relative grid h-7 w-14 place-items-center rounded-full"
                    >
                        <component
                            :is="t.icon"
                            :size="21"
                            :stroke-width="activeTab === t.key ? 2.3 : 1.8"
                        />
                        <span
                            v-if="t.badge?.()"
                            class="absolute top-0 left-1/2 ml-1.5 grid h-4 min-w-4 place-items-center rounded-full bg-[#0071e3] px-1 text-[10px] leading-none font-bold text-white ring-2 ring-white"
                            >{{ t.badge() }}</span
                        >
                    </span>
                    <span
                        v-if="!t.fab"
                        class="text-[11px] leading-4 tracking-[0.02em]"
                        :class="
                            activeTab === t.key ? 'font-bold' : 'font-medium'
                        "
                        >{{ $tr(t.label) }}</span
                    >
                </button>
            </nav>

            <!-- Home indicator -->
            <div
                v-if="frame"
                class="pointer-events-none absolute bottom-2 left-1/2 z-[60] h-[5px] w-[134px] -translate-x-1/2 rounded-full bg-black"
            />

            <!-- Notification banners (store toasts) -->
            <TransitionGroup
                name="m-toast"
                tag="div"
                class="pointer-events-none absolute inset-x-0 z-[70] flex flex-col gap-2 px-3"
                style="top: calc(var(--safe-top) + 4px)"
            >
                <div
                    v-for="tt in bannerToasts"
                    :key="tt.id"
                    class="m-toast rounded-xl bg-[#171717] px-4 py-3 text-white shadow-[0_8px_30px_rgba(0,0,0,.3)]"
                >
                    <p class="text-[14px] font-semibold">{{ tt.title }}</p>
                    <p v-if="tt.description" class="text-[13px] text-white/70">
                        {{ $tr(tt.description) }}
                    </p>
                </div>
            </TransitionGroup>

            <!-- Bottom sheet -->
            <Transition name="m-fade">
                <div
                    v-if="sheet"
                    class="absolute inset-0 z-40 bg-black/50"
                    :style="{
                        opacity: sdrag
                            ? Math.max(0.25, 1 - sheetY / 420)
                            : undefined,
                        transition: sdrag ? 'none' : undefined,
                    }"
                    @click="closeSheet"
                />
            </Transition>
            <Transition name="m-sheet">
                <div
                    v-if="sheet"
                    :key="sheet.name"
                    class="absolute inset-x-0 bottom-0 z-50 flex flex-col"
                    :class="
                        fullSheet
                            ? 'm-sheet-full top-0 bg-[#f5f5f7]'
                            : 'm-sheet max-h-[90%] rounded-t-[28px] bg-[#f5f5f5] shadow-[0_1px_3px_rgba(0,0,0,.3),0_4px_8px_3px_rgba(0,0,0,.15)]'
                    "
                    :style="{
                        transform: fullSheet
                            ? undefined
                            : `translateY(${sheetY}px)`,
                        transition: sdrag ? 'none' : undefined,
                        paddingTop: fullSheet ? 'var(--safe-top)' : undefined,
                        paddingBottom: 'var(--safe-bottom)',
                    }"
                >
                    <div
                        v-if="!fullSheet"
                        class="flex h-9 shrink-0 cursor-grab justify-center pt-[22px]"
                        @touchstart.passive="sts"
                        @touchmove.passive="stm"
                        @touchend="ste"
                    >
                        <i
                            class="m-grabber h-1 w-8 rounded-full bg-[#525252]/40"
                        />
                    </div>
                    <div
                        class="m-sheet-body min-h-0 flex-1 overflow-y-auto overscroll-contain"
                    >
                        <component
                            :is="SHEETS[sheet.name]"
                            v-bind="sheet.props"
                        />
                    </div>
                </div>
            </Transition>
        </div>
    </div>
</template>

<style>
.m-layer {
    transition: transform 0.25s cubic-bezier(0.2, 0, 0, 1);
    will-change: transform;
}
/* Screens buried under the top one are hidden once the push animation ends, so nothing from them (e.g. a FAB) can show through */
.m-layer.m-under {
    visibility: hidden;
    transition:
        transform 0.25s cubic-bezier(0.2, 0, 0, 1),
        visibility 0s linear 0.3s;
}
.m-slide-enter-from {
    opacity: 0;
    transform: scale(0.85);
}
.m-slide-leave-to {
    opacity: 0;
    transform: scale(1.05);
}
.m-slide-enter-active,
.m-slide-leave-active {
    transition:
        transform 0.25s cubic-bezier(0.2, 0, 0, 1),
        opacity 0.2s linear;
}
.m-none-enter-active,
.m-none-leave-active {
    transition: none;
}
.m-fade-enter-active,
.m-fade-leave-active {
    transition: opacity 0.3s;
}
.m-fade-enter-from,
.m-fade-leave-to {
    opacity: 0;
}
.m-sheet-enter-active,
.m-sheet-leave-active {
    transition: transform 0.42s cubic-bezier(0.32, 0.72, 0, 1);
}
.m-sheet-enter-from,
.m-sheet-leave-to {
    transform: translateY(100%) !important;
}
/* Sheet content rises in, one block after another, once the sheet is sliding up */
.m-sheet-body > * > * {
    animation: m-sheet-item 0.42s cubic-bezier(0.2, 0, 0, 1) both;
}
.m-sheet-body > * > *:nth-child(1) {
    animation-delay: 0.04s;
}
.m-sheet-body > * > *:nth-child(2) {
    animation-delay: 0.08s;
}
.m-sheet-body > * > *:nth-child(3) {
    animation-delay: 0.12s;
}
.m-sheet-body > * > *:nth-child(4) {
    animation-delay: 0.16s;
}
.m-sheet-body > * > *:nth-child(5) {
    animation-delay: 0.2s;
}
.m-sheet-body > * > *:nth-child(n + 6) {
    animation-delay: 0.24s;
}
@keyframes m-sheet-item {
    from {
        opacity: 0;
        transform: translateY(14px);
    }
}
@media (prefers-reduced-motion: reduce) {
    .m-sheet-body > * > * {
        animation: none;
    }
}
.m-toast-enter-active,
.m-toast-leave-active {
    transition: all 0.45s cubic-bezier(0.32, 0.72, 0, 1);
}
.m-toast-enter-from,
.m-toast-leave-to {
    opacity: 0;
    transform: translateY(-120%);
}
.m-app button {
    -webkit-tap-highlight-color: transparent;
}
.m-app .m-card {
    background: var(--m-surface) !important;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
}
.m-ripple-host {
    position: relative;
    overflow: hidden;
    isolation: isolate;
}
.m-ripple-wave {
    position: absolute;
    border-radius: 9999px;
    background: currentColor;
    opacity: 0.12;
    transform: scale(0);
    pointer-events: none;
    animation: m-ripple 450ms cubic-bezier(0.2, 0, 0, 1) forwards;
}
@keyframes m-ripple {
    to {
        transform: scale(1);
    }
}
/* Material press state layer (no iOS opacity flash) */
.m-ripple {
    transition: background-color 0.15s;
}
.m-ripple:active {
    background-color: transparent;
}
/* Material FilledButton: 48dp stadium, Rausch */
.m-app button.h-12[class~='bg-[#0071e3]']:not([role='switch']) {
    border-radius: 0.75rem; /* rounded-xl */
    font-weight: 500;
    letter-spacing: 0.01em;
}
.m-app ::-webkit-scrollbar {
    display: none;
}
.m-app * {
    scrollbar-width: none;
}

/* ════════════════════════════════════════════════════════════════════════
   BoutikFlow mobile · colour system
   Light tokens mirror the original palette; dark is a layered, iOS-style
   "midnight indigo" built on the login background (#1d1d30).
   Elevation = lighter surface + a hairline top highlight, never shadows.
   ════════════════════════════════════════════════════════════════════════ */
.m-app {
    --m-bg: #f5f5f7;
    --m-bar: #f5f5f7;
    --m-surface: #ffffff;
    --m-label: #171717;
    --m-press: rgba(0, 0, 0, 0.08);
    --m-over-btn: #ffffff;
    --m-pill-ink: 100%;
    --m-pill-tint: 12%;
    --m-pill-base: #ffffff;
}
.m-tag-ok {
    color: #3f6212;
    background: #ecfccb;
}
.m-tag-warn {
    color: #c2410c;
    background: #fff1e6;
}

.dark .m-app {
    /* Backgrounds — base, grouped surface, elevated (sheets/popovers) */
    --m-bg: #1d1d30;
    --m-bg-deep: #161626;
    --m-surface: #26263e;
    --m-surface-2: #2e2e49;
    --m-elevated: #2a2a44;
    /* Fills (inputs, tracks, chips) — translucent so they tint with what's under them */
    --m-fill: rgba(130, 130, 180, 0.16);
    --m-fill-2: rgba(130, 130, 180, 0.24);
    --m-fill-3: rgba(130, 130, 180, 0.32);
    /* Separators & highlights */
    --m-sep: rgba(255, 255, 255, 0.07);
    --m-sep-strong: rgba(255, 255, 255, 0.12);
    --m-highlight: inset 0 0.5px 0 rgba(255, 255, 255, 0.07);
    /* Labels — iOS hierarchy (primary / secondary / tertiary) */
    --m-label: #f4f4f9;
    --m-label-2: rgba(235, 235, 245, 0.64);
    --m-label-3: rgba(235, 235, 245, 0.36);
    --m-label-4: rgba(235, 235, 245, 0.2);
    /* System colours, dark variants */
    --m-accent: #0a84ff;
    --m-accent-ink: #4aa3ff;
    --m-accent-press: #0071e0;
    --m-green: #30d158;
    --m-red: #ff453a;
    --m-orange: #ff9f0a;
    --m-indigo: #7d7aff;
    /* Materials */
    --m-bar: rgba(29, 29, 48, 0.74);
    --m-press: rgba(255, 255, 255, 0.08);
    --m-over-btn: rgba(38, 38, 62, 0.82);
    --m-pill-ink: 62%;
    --m-pill-tint: 22%;
    --m-pill-base: #1d1d30;

    color: var(--m-label);
    color-scheme: dark;
    caret-color: var(--m-accent);
    -webkit-font-smoothing: antialiased;
    background-color: var(--m-bg);
}
.dark .m-root {
    background-color: #1d1d30;
}
.dark .m-app ::selection {
    background: rgba(10, 132, 255, 0.42);
    color: #fff;
}

/* ── Chrome: translucent top bar & tab bar ─────────────────────────────── */
.dark .m-app .m-bar-scrolled {
    -webkit-backdrop-filter: saturate(180%) blur(22px);
    backdrop-filter: saturate(180%) blur(22px);
    box-shadow: 0 0.5px 0 var(--m-sep-strong);
}
.dark .m-app nav.m-tabbar {
    background: rgba(22, 22, 38, 0.92);
    -webkit-backdrop-filter: saturate(180%) blur(24px);
    backdrop-filter: saturate(180%) blur(24px);
    border-top-color: var(--m-sep-strong);
}
.dark .m-app .m-tabbar [class~='text-[#525252]'] {
    color: var(--m-label-3);
}
.dark .m-app .m-tabbar [class~='text-[#0071e3]'] {
    color: var(--m-accent-ink);
}
.dark .m-app .m-tabbar [class~='ring-white'] {
    --tw-ring-color: #161626;
}

/* ── Sheets, scrims & banners ──────────────────────────────────────────────
   Chrome selectors are element-qualified (div./nav.) so they outrank the
   utility remaps below — e.g. the sheet's bg-[#f5f5f5] is also the switch-track
   colour, which would otherwise turn the sheet translucent. */
.dark .m-app div.m-sheet {
    background: var(--m-elevated);
    box-shadow:
        0 -0.5px 0 rgba(255, 255, 255, 0.1),
        0 -12px 40px rgba(0, 0, 0, 0.45);
}
.dark .m-app div.m-sheet-full {
    background: var(--m-bg);
}
.dark .m-app .m-sheet [class~='bg-white'] {
    background-color: var(--m-surface-2);
}
.dark .m-app .m-grabber {
    background: rgba(255, 255, 255, 0.26);
}
.dark .m-app [class~='bg-black/50'] {
    background-color: rgba(4, 4, 12, 0.62);
}
.dark .m-app div.m-toast {
    background: rgba(52, 52, 82, 0.82);
    -webkit-backdrop-filter: saturate(180%) blur(24px);
    backdrop-filter: saturate(180%) blur(24px);
    box-shadow:
        inset 0 0 0 0.5px rgba(255, 255, 255, 0.12),
        0 12px 32px rgba(0, 0, 0, 0.5);
}

/* ── Home hero: deep-blue aurora fading into the canvas ────────────────── */
.dark .m-app .m-hero {
    background:
        radial-gradient(
            90% 55% at 80% 38%,
            rgba(94, 92, 230, 0.3) 0%,
            transparent 70%
        ),
        radial-gradient(
            110% 60% at 15% 45%,
            rgba(10, 132, 255, 0.32) 0%,
            transparent 70%
        ),
        #1d1d30;
}
.dark .m-app .m-hero [class~='bg-white'] {
    background-color: rgba(38, 38, 62, 0.78);
    -webkit-backdrop-filter: blur(20px);
    backdrop-filter: blur(20px);
    box-shadow: inset 0 0 0 0.5px rgba(255, 255, 255, 0.1);
}

/* ── Surfaces ──────────────────────────────────────────────────────────── */
.dark .m-app [class~='bg-[#f5f5f7]'] {
    background-color: var(--m-bg);
}
.dark .m-app [class~='bg-white'],
.dark .m-app [class~='bg-[#fafafb]'] {
    background-color: var(--m-surface);
}
.dark .m-app [class*='shadow-[0_1px_2px'],
.dark .m-app .m-card {
    box-shadow: var(--m-highlight) !important;
}
/* Outlined stat tiles become filled tiles — flatter, more native */
.dark .m-app [class~='rounded-2xl'][class~='border-black/10'] {
    background-color: var(--m-surface);
    border-color: transparent;
    box-shadow: var(--m-highlight);
}

/* ── Fills: inputs, chips, tracks ──────────────────────────────────────── */
.dark .m-app [class~='bg-[#f0f0f2]'],
.dark .m-app [class~='bg-[#f1f2f4]'],
.dark .m-app [class~='bg-[#e9eaee]'] {
    background-color: var(--m-fill);
}
.dark .m-app [class~='bg-[#e5e5e5]'],
.dark .m-app [class~='bg-[#e1e3e8]'] {
    background-color: var(--m-fill-2);
}
.dark .m-app [class~='focus:bg-[#e1e3e8]']:focus,
.dark .m-app [class~='focus-within:bg-[#e1e3e8]']:focus-within {
    background-color: var(--m-fill-2);
    box-shadow:
        0 0 0 1.5px rgba(10, 132, 255, 0.65),
        0 0 0 5px rgba(10, 132, 255, 0.14);
}
.dark .m-app [class~='bg-[#44474e]/20'] {
    background-color: var(--m-fill-3);
}

/* Switches (off state) */
.dark .m-app [class~='bg-[#f5f5f5]'] {
    background-color: var(--m-fill);
}
.dark .m-app [class~='border-[#737373]'] {
    border-color: rgba(235, 235, 245, 0.28);
}
.dark .m-app [class~='bg-[#737373]'] {
    background-color: rgba(235, 235, 245, 0.55);
}

/* ── Labels ────────────────────────────────────────────────────────────── */
.dark .m-app [class~='text-[#171717]'] {
    color: var(--m-label);
}
.dark .m-app [class~='text-[#44474e]'],
.dark .m-app [class~='text-[#525252]'] {
    color: rgba(235, 235, 245, 0.8);
}
.dark .m-app [class~='text-[#737373]'],
.dark .m-app [class~='text-[#8a8a8e]'] {
    color: var(--m-label-2);
}
.dark .m-app [class~='text-[#a3a3a3]'] {
    color: var(--m-label-3);
}
.dark .m-app [class~='text-[#c4c4c4]'] {
    color: var(--m-label-4);
}
.dark .m-app [class~='placeholder:text-[#5c5f66]']::placeholder {
    color: var(--m-label-3);
}

/* ── Separators & outlines ─────────────────────────────────────────────── */
.dark .m-app [class~='border-[#f0f0f2]'],
.dark .m-app [class~='border-[#e5e5e5]'],
.dark .m-app [class~='border-[#ececef]'] {
    border-color: var(--m-sep);
}
.dark .m-app [class~='divide-[#f0f0f2]'] > :not(:last-child),
.dark .m-app [class~='divide-[#ececef]'] > :not(:last-child) {
    border-color: var(--m-sep);
}
.dark .m-app [class*='border-black/'] {
    border-color: var(--m-sep-strong);
}
.dark .m-app [class*='ring-black/'] {
    --tw-ring-color: var(--m-sep-strong);
}
.dark .m-app [class~='ring-white'],
.dark .m-app [class~='ring-[#f5f5f7]'] {
    --tw-ring-color: var(--m-bg);
}
.dark .m-app [class~='border-[#f5f5f7]'] {
    border-color: var(--m-bg);
}

/* ── Press states ──────────────────────────────────────────────────────── */
.dark .m-app [class*='active:bg-black/']:active {
    background-color: var(--m-press);
}
.dark .m-app [class~='bg-black/5'],
.dark .m-app [class~='bg-black/[.03]'],
.dark .m-app [class~='bg-black/[.04]'] {
    background-color: rgba(255, 255, 255, 0.05);
}
.dark .m-app .m-ripple-wave {
    opacity: 0.16;
}

/* ── Accent (systemBlue, dark) ─────────────────────────────────────────── */
.dark .m-app [class~='text-[#0071e3]'] {
    color: var(--m-accent-ink);
}
.dark .m-app [class~='bg-[#0071e3]'] {
    background-color: var(--m-accent);
}
.dark .m-app [class~='active:bg-[#0062c4]']:active,
.dark .m-app [class~='bg-[#0062c4]'] {
    background-color: var(--m-accent-press);
}
.dark .m-app [class~='border-[#0071e3]'] {
    border-color: var(--m-accent);
}
.dark .m-app [class~='bg-[#0071e3]/10'],
.dark .m-app [class~='bg-[#0071e3]/15'] {
    background-color: rgba(10, 132, 255, 0.18);
}

/* ── Status colours (system dark variants, tints at ~16%) ──────────────── */
.dark .m-app [class~='text-emerald-600'],
.dark .m-app [class~='text-emerald-700'],
.dark .m-app [class~='text-[#16a34a]'],
.dark .m-app [class~='text-[#65a30d]'] {
    color: var(--m-green);
}
.dark .m-app [class~='text-rose-600'],
.dark .m-app [class~='text-rose-700'],
.dark .m-app [class~='text-red-600'],
.dark .m-app [class~='text-[#ef4444]'],
.dark .m-app [class~='text-[#e11d48]'] {
    color: #ff6961;
}
.dark .m-app [class~='text-amber-600'],
.dark .m-app [class~='text-amber-700'],
.dark .m-app [class~='text-[#c2410c]'] {
    color: var(--m-orange);
}
.dark .m-app [class~='text-indigo-600'] {
    color: var(--m-indigo);
}
.dark .m-app [class~='bg-emerald-50'] {
    background-color: rgba(48, 209, 88, 0.16);
}
.dark .m-app [class~='bg-rose-50'],
.dark .m-app [class~='bg-red-50'],
.dark .m-app [class~='active:bg-rose-50']:active {
    background-color: rgba(255, 69, 58, 0.16);
}
.dark .m-app [class~='bg-amber-50'] {
    background-color: rgba(255, 159, 10, 0.16);
}
.dark .m-app [class~='bg-indigo-50'] {
    background-color: rgba(125, 122, 255, 0.2);
}
.dark .m-app [class~='border-rose-200'] {
    border-color: rgba(255, 69, 58, 0.38);
}
.dark .m-app .m-tag-ok {
    color: var(--m-green);
    background: rgba(48, 209, 88, 0.16);
}
.dark .m-app .m-tag-warn {
    color: var(--m-orange);
    background: rgba(255, 159, 10, 0.16);
}

/* Native controls (select popups, date pickers, scrollbars) render dark too */
.dark .m-app select option {
    background: var(--m-elevated);
    color: var(--m-label);
}
</style>
