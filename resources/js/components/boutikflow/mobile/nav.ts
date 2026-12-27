import { router } from '@inertiajs/vue3';
import { logout } from '@/routes';
import { computed, reactive, ref } from 'vue';

export type Screen = {
    id: number;
    name: string;
    props: Record<string, unknown>;
    title: string;
};
export type Sheet = { name: string; props: Record<string, unknown> } | null;

export type TabDef = { key: string; label: string; root: string };

let seq = 1;
const stacks = reactive<Record<string, Screen[]>>({});

export const activeTab = ref('');
// True once the Home hero has scrolled away (the status-bar colour goes back to grey).
export const heroScrolled = ref(false);
/** 'push' | 'pop' | 'swipe' (swipe-back already animated, so no CSS transition). */
export const navMode = ref<'push' | 'pop' | 'swipe'>('push');
export const sheet = ref<Sheet>(null);

export function initTabs(tabs: TabDef[]) {
    for (const k of Object.keys(stacks)) delete stacks[k];
    for (const t of tabs)
        stacks[t.key] = [
            { id: seq++, name: t.root, props: {}, title: t.label },
        ];
    activeTab.value = tabs[0].key;
    sheet.value = null;
}

export const stackOf = (tab: string): Screen[] => stacks[tab] ?? [];
export const depth = computed(() => stackOf(activeTab.value).length);

export function push(name: string, props: Record<string, unknown> = {}) {
    navMode.value = 'push';
    vibrate(6);
    stacks[activeTab.value].push({ id: seq++, name, props, title: '' });
}

export function pop(mode: 'pop' | 'swipe' = 'pop') {
    const s = stacks[activeTab.value];
    if (s.length <= 1) return;
    navMode.value = mode;
    s.pop();
}

export function selectTab(key: string) {
    vibrate(8);
    if (key === activeTab.value) {
        const s = stacks[key];
        if (s.length > 1) {
            navMode.value = 'pop';
            s.splice(1);
        }
        return;
    }
    activeTab.value = key;
}

export function openSheet(name: string, props: Record<string, unknown> = {}) {
    vibrate(6);
    sheet.value = { name, props };
}
export function closeSheet() {
    sheet.value = null;
}

export function vibrate(ms = 8) {
    if (typeof navigator !== 'undefined' && 'vibrate' in navigator)
        navigator.vibrate(ms);
}

/** Sign out exactly like the desktop user menu: Inertia visit to the logout route. */
export function signOutNow() {
    router.flushAll();
    router.visit(logout());
}
