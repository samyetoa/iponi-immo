import { loadLanguageAsync } from 'laravel-vue-i18n';
import { ref } from 'vue';

/**
 * The language the page is shown in. Reactive, so the switcher and every date formatted with dateLocale()
 * follow a change at once (the i18n library's own getActiveLanguage() is not reactive).
 */
export const currentLocale = ref('en');

// Saves run one after another, so quick EN → FR → EN clicks end with the session on the last one clicked.
let saving: Promise<unknown> = Promise.resolve();

const xsrfToken = (): string => {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]!) : '';
};

/**
 * Switch the language: the texts change in place, and the choice is saved to the session in the background.
 * No page reload: the pages hold no server-translated text, so reloading all their data only made it slow.
 */
export async function switchLocale(next: string): Promise<void> {
    if (next === currentLocale.value) return;
    currentLocale.value = next;

    saving = saving
        .catch(() => undefined)
        .then(() =>
            fetch('/locale', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                body: JSON.stringify({ locale: next }),
            }),
        );

    // Fetch the file first and apply it only if it is still the language last clicked. Letting the library
    // load it would apply a slow file even after a later click (its abort does not stop the apply), leaving
    // French texts on screen with EN selected.
    await resolveMessages(next);
    if (currentLocale.value === next) {
        await loadLanguageAsync(next);
    }
}

const files = import.meta.glob('../../../lang/*.json');

/** The messages of one language (each file is downloaded once, then served from the module cache). */
export async function resolveMessages(
    lang: string,
): Promise<{ default: Record<string, string> }> {
    const loader = files[`../../../lang/${lang}.json`];
    return (loader ? await loader() : { default: {} }) as {
        default: Record<string, string>;
    };
}
