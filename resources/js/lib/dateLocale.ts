import { getActiveLanguage } from 'laravel-vue-i18n';

export const dateLocale = (): string =>
    getActiveLanguage() === 'fr' ? 'fr-FR' : 'en-GB';
