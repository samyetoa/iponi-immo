import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { reactive } from 'vue';
import { formatDate } from './shared';
import type { Invoice } from './types';

export type Channel = 'SMS' | 'Email' | 'WhatsApp';
export const LEVELS = ['Friendly', 'Firm', 'Final notice'] as const;
export type Level = (typeof LEVELS)[number];

/** Automatic reminders, as saved on the server (see automation.ts). */
export const reminderSettings = reactive({
    auto: true,
    friendlyAfter: 1,
    firmAfter: 7,
    finalAfter: 15,
});

/** Texts an administrator rewrote; the other levels keep the built-in text. */
export const ownTemplates = reactive<Partial<Record<Level, string>>>({});

/** The built-in texts, the same ones the server sends (BillingNotifier::reminderMessage). */
const BUILT_IN: Record<Level, string> = {
    Friendly:
        'Hello :tenant, a reminder from Iponi Immo: you owe :total FCFA on :count unpaid invoice(s) (shop :shops). Oldest: :invoice, due :due. Thank you!',
    Firm: 'Dear :tenant, :count invoice(s) for shop :shops are unpaid: :total FCFA in total, the oldest :days days overdue (:invoice). Please pay as soon as possible.',
    'Final notice':
        'FINAL NOTICE - :tenant: :total FCFA is unpaid on :count invoice(s) for shop :shops, the oldest :days days overdue (:invoice). Pay immediately to avoid further action on your lease.',
};
const builtIn = (level: Level) =>
    trans(BUILT_IN[level], {
        tenant: '{tenant}',
        total: '{amount}',
        count: '{count}',
        shops: '{shop}',
        invoice: '{invoice}',
        due: '{due}',
        days: '{days}',
    }).replace('{amount} FCFA', '{amount}');

export const templateOf = (level: Level) => ownTemplates[level] ?? builtIn(level);
/** Set a level's text; the built-in text (or nothing) goes back to the default. */
export const setTemplate = (level: Level, text: string) => {
    const t = text.trim();
    if (!t || t === builtIn(level)) delete ownTemplates[level];
    else ownTemplates[level] = t;
};

export interface ReminderEntry {
    id: string;
    invoiceId: string;
    invoiceNumber: string;
    tenantId: string;
    tenantName: string;
    shopCode: string;
    channel: Channel;
    level: Level;
    message: string;
    amount: number;
    sentAt: string;
    by: string;
}
/** Every reminder sent, as recorded in the database (reloaded from the server after each send). */
export const reminderLog = reactive<ReminderEntry[]>([]);

export const levelFor = (daysLate: number): Level =>
    daysLate >= reminderSettings.finalAfter
        ? 'Final notice'
        : daysLate >= reminderSettings.firmAfter
          ? 'Firm'
          : 'Friendly';

export const balanceOf = (i: Invoice) =>
    Math.max(0, i.amountDue - i.amountPaid);

export const renderMessage = (level: Level, i: Invoice, tenantName: string) =>
    templateOf(level)
        .replaceAll('{tenant}', tenantName)
        .replaceAll('{shop}', i.shopCode)
        .replaceAll('{period}', i.periodLabel)
        .replaceAll('{days}', String(i.daysLate))
        .replaceAll('{amount}', `${balanceOf(i).toLocaleString('fr-FR')} FCFA`)
        .replaceAll('{count}', '1')
        .replaceAll('{due}', formatDate(i.dueDate))
        .replaceAll('{invoice}', i.invoiceNumber);

export const lastReminder = (invoiceId: string) =>
    reminderLog.find((r) => r.invoiceId === invoiceId);
export const remindersFor = (invoiceId: string) =>
    reminderLog.filter((r) => r.invoiceId === invoiceId);

/**
 * Send a reminder for each unpaid invoice: the server emails tenants who gave an email and texts the others, and
 * records it. The layout then says how many really went out. Returns the number of invoices asked for.
 */
export const sendReminders = (
    invoices: Invoice[],
    opts: { level?: Level | 'auto'; message?: string } = {},
): number => {
    const unpaid = invoices.filter((i) => balanceOf(i) > 0);
    if (!unpaid.length) return 0;

    const auto = !opts.level || opts.level === 'auto';
    router.post(
        '/reminders',
        {
            invoices: unpaid.map((i) => i.id),
            channels: ['SMS', 'Email'],
            level: auto ? 'auto' : opts.level,
            // Each invoice's level from the day limits in the reminder settings.
            levels: auto ? Object.fromEntries(unpaid.map((i) => [i.id, levelFor(i.daysLate)])) : {},
            message: opts.message ?? null,
        },
        { preserveScroll: true, preserveState: true },
    );

    return unpaid.length;
};

/** What the scheduler would do: remind overdue invoices that have not yet received their current level. */
export const dueForAuto = (invoices: Invoice[]) =>
    invoices.filter(
        (i) =>
            i.status === 'Overdue' &&
            balanceOf(i) > 0 &&
            i.daysLate >= reminderSettings.friendlyAfter &&
            !reminderLog.some(
                (r) => r.invoiceId === i.id && r.level === levelFor(i.daysLate),
            ),
    );
