import { createInertiaApp } from '@inertiajs/vue3';
import { i18nVue } from 'laravel-vue-i18n';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import BoutikFlowLayout from '@/layouts/BoutikFlowLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
// Keeps <meta name="theme-color"> in step with light / dark on every page.
import '@/components/boutikflow/mobile/theme';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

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
        app.use(i18nVue, {
            lang: initialLocale,
            fallbackLang: 'en',
            resolve: async (lang: string) => {
                const langs = import.meta.glob('../../lang/*.json');
                const loader = langs[`../../lang/${lang}.json`];
                return (loader ? await loader() : { default: {} }) as {
                    default: Record<string, string>;
                };
            },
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
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
