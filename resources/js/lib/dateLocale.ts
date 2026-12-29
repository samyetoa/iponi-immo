import { currentLocale } from '@/lib/locale';

// Reads the reactive language, so computed dates re-format when the language is switched.
export const dateLocale = (): string =>
    currentLocale.value === 'fr' ? 'fr-FR' : 'en-GB';
