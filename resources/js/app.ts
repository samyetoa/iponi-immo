import { createInertiaApp } from '@inertiajs/vue3';
import { i18nVue } from 'laravel-vue-i18n';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import BoutikFlowLayout from '@/layouts/BoutikFlowLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { currentLocale, resolveMessages } from '@/lib/locale';
import { initializeSessionExpiry } from '@/lib/sessionExpiry';
// Keeps <meta name="theme-color"> in step with light / dark on every page.
import '@/components/boutikflow/mobile/theme';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

// Registered before the app starts so it sees the first page: sends the user to sign in once the session expires.
initializeSessionExpiry();

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('manager/'):
            case name.startsWith('tenant/'):
                return BoutikFlowLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app, { page }) => {
        const initialLocale =
            (page.props as { locale?: string }).locale ?? 'en';
        currentLocale.value = initialLocale;
        app.use(i18nVue, {
            lang: initialLocale,
            fallbackLang: 'en',
            resolve: resolveMessages,
        });
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        // Bright and early: on a slow line people must see that the page they clicked is loading.
        color: '#007AFF',
        delay: 100,
        showSpinner: true,
    },
});

// Scrolling the page with the mouse over a focused number field silently changes its value by 1 per wheel
// notch (a rent of 20 000 became 19 997). Let the wheel scroll the page and leave the amount alone.
document.addEventListener(
    'wheel',
    (event) => {
        const el = event.target;
        if (
            el instanceof HTMLInputElement &&
            el.type === 'number' &&
            el === document.activeElement
        ) {
            el.blur();
        }
    },
    { passive: true },
);

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
