import { loadLanguageAsync, trans } from 'laravel-vue-i18n';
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

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const MONTH_BEFORE_YEAR = new RegExp(`\\b(${MONTHS.map((m) => `${m}|${m.slice(0, 3)}`).join('|')})(?= \\d{4}\\b| – )`, 'g');

/** "December 2026" → "décembre 2026", "Oct – Dec 2026" → "oct. – déc. 2026", "Q1 2026" → "T1 2026". */
const localPeriod = (text: string): string =>
    text
        .replace(MONTH_BEFORE_YEAR, (m) =>
            new Date(2000, MONTHS.findIndex((x) => x.startsWith(m.slice(0, 3))), 1).toLocaleDateString('fr-FR', {
                month: m === 'May' || m.length > 3 ? 'long' : 'short',
            }),
        )
        .replace(/\bQ([1-4]) (?=\d{4})/, 'T$1 ');

/** Invoice periods and lines are stored in English; these are the shapes the app writes. */
const STORED: [RegExp, (...m: string[]) => string][] = [
    [/^(.*\d{4}) Rent(?: \((Initial|Upfront)\))?$/, (_, p, kind) => 'Loyer ' + localPeriod(p) + (kind ? ' (' + trans(kind) + ')' : '')],
    [/^Base Rent — Shop (\S+) \((\d+) months? upfront\)$/, (_, shop, n) => 'Loyer de base — Boutique ' + shop + ' (' + n + " mois d'avance)"],
    [/^Base Rent — Shop (\S+) \((.*)\)$/, (_, shop, p) => 'Loyer de base — Boutique ' + shop + ' (' + tr(p) + ')'],
    [/^Caution deposit — Shop (\S+) \(refundable\)$/, (_, shop) => 'Caution — Boutique ' + shop + ' (remboursable)'],
    [/^Opening balance — Shop (\S+) \(before Iponi Immo\)(.*)$/, (_, shop, note) => "Solde d'ouverture — Boutique " + shop + ' (avant Iponi Immo)' + note],
    [/^(?:\w+ – )?\w+ \d{4}(?: – \w+ \d{4})?$/, (p) => localPeriod(p)],
];

/** Sentences of the activity log, stored in English. */
const LOGGED: [RegExp, string][] = [
    [/^Signed (.+) out of every device$/, '$1 déconnecté de tous les appareils'],
    [/^Automatically issued invoice (\S+) for shop (.+)$/, 'Facture $1 émise automatiquement pour la boutique $2'],
    [/^Issued invoice (\S+) for shop (.+)$/, 'Facture $1 émise pour la boutique $2'],
    [/^Recorded payment of (.+) FCFA on invoice (\S+)$/, 'Paiement de $1 FCFA enregistré sur la facture $2'],
    [/^Issued receipt (\S+)$/, 'Reçu $1 émis'],
    [/^Texted sign-in details to (.+)$/, 'Identifiants envoyés par SMS à $1'],
    [/^Sent a statement to (.+)$/, 'Relevé envoyé à $1'],
    [/^Recorded issue "(.+)" for shop (.+)$/, 'Problème « $1 » enregistré pour la boutique $2'],
    [/^Updated issue "(.+)"$/, 'Problème « $1 » mis à jour'],
    [/^(?:Tenant commented|Commented) on issue "(.+)"$/, 'Commentaire sur le problème « $1 »'],
    [/^Tenant (.+) reported "(.+)" for shop (.+)$/, '$1 a signalé « $2 » pour la boutique $3'],
    [/^Rented shop (\S+) to (.+)$/, 'Boutique $1 louée à $2'],
    [/^Ended the subscription of shop (\S+): caution (.+) returned$/, 'Abonnement de la boutique $1 terminé : caution de $2 rendue'],
    [/^Created work order "(.+)" for shop (.+)$/, 'Intervention « $1 » créée pour la boutique $2'],
    [/^Updated work order "(.+)"$/, 'Intervention « $1 » mise à jour'],
    [/^Added shop (.+)$/, 'Boutique $1 ajoutée'],
    [/^Updated shop (.+)$/, 'Boutique $1 mise à jour'],
    [/^Updated tenant (.+)$/, 'Locataire $1 mis à jour'],
    [/^Added zone (.+)$/, 'Zone $1 ajoutée'],
    [/^Updated zone (.+)$/, 'Zone $1 mise à jour'],
    [/^Entered existing tenant (.+) in shop (.+)$/, 'Locataire existant $1 saisi dans la boutique $2'],
];

/**
 * Translate a label that is held in a variable: `{{ $tr(item.label) }}`. Anything without a translation,
 * and anything that is not text, comes back unchanged.
 */
export const tr = <T>(value: T): T => {
    if (typeof value !== 'string' || !value.trim()) return value;
    const text = trans(value) as string;
    if (text !== value || currentLocale.value !== 'fr') return text as T;
    for (const [shape, to] of STORED) {
        const m = value.match(shape);
        if (m) return to(...m) as T;
    }

    for (const [shape, to] of LOGGED) if (shape.test(value)) return value.replace(shape, to) as T;

    return value;
};
