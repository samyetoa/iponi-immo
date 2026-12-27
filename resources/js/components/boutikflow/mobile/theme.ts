import { ref, watchEffect } from 'vue';

/** True while <html> carries the `dark` class (kept in sync with the appearance setting). */
export const isDark = ref(false);

/**
 * Screen-specific browser chrome colour (e.g. the blue Home hero, the login canvas).
 * `null` falls back to the theme default, so the bar always follows light / dark.
 */
export const chromeOverride = ref<string | null>(null);

const DEFAULT = { light: '#f5f5f7', dark: '#1d1d30' };

if (typeof document !== 'undefined') {
    const root = document.documentElement;
    const sync = () => (isDark.value = root.classList.contains('dark'));
    sync();
    new MutationObserver(sync).observe(root, {
        attributes: true,
        attributeFilter: ['class'],
    });

    // One place owns <meta name="theme-color">: re-runs on theme toggle, OS change, or screen override.
    watchEffect(() => {
        const color =
            chromeOverride.value ??
            (isDark.value ? DEFAULT.dark : DEFAULT.light);
        // Replace the tag (not just its content): iOS Safari / some Android browsers only re-read a fresh element.
        document
            .querySelectorAll('meta[name="theme-color"]')
            .forEach((m) => m.remove());
        const m = document.createElement('meta');
        m.name = 'theme-color';
        m.content = color;
        document.head.appendChild(m);
        // Overscroll / notch area: only pin it while a screen asks for a colour; otherwise let app.css decide.
        root.style.backgroundColor = chromeOverride.value ?? '';
    });
}
