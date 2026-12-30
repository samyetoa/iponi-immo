import { ref, watch } from 'vue';

const KEY = 'bf-sidebar-folded';

/** Desktop sidebar folded to an icon column; remembered in this browser. */
export const sidebarFolded = ref(
    typeof window !== 'undefined' && (() => {
        try {
            return localStorage.getItem(KEY) === '1';
        } catch {
            return false;
        }
    })(),
);

watch(sidebarFolded, (v) => {
    try {
        localStorage.setItem(KEY, v ? '1' : '0');
    } catch {
        /* storage unavailable */
    }
});

export const toggleSidebar = () => (sidebarFolded.value = !sidebarFolded.value);
