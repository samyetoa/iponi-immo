import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import type { Invoice, Tenant } from './types';

export const CHANNELS = ['SMS', 'Email', 'WhatsApp'] as const;
export type Channel = (typeof CHANNELS)[number];
export const LEVELS = ['Friendly', 'Firm', 'Final notice'] as const;
export type Level = (typeof LEVELS)[number];

export const reminderSettings = reactive({
    auto: false,
    friendlyAfter: 1,
    firmAfter: 7,
    finalAfter: 15,
    channels: ['SMS', 'Email'] as Channel[],
    templates: {
        Friendly:
            'Hello {tenant}, a gentle reminder that rent for shop {shop} ({period}) is {days} day(s) overdue. Balance: {amount}. Thank you!',
        Firm: 'Dear {tenant}, rent for shop {shop} ({period}) is now {days} days overdue. Please settle {amount} (invoice {invoice}) as soon as possible.',
        'Final notice':
            'FINAL NOTICE – {tenant}: invoice {invoice} for shop {shop} is {days} days overdue ({amount}). Pay immediately to avoid further action on your lease.',
    } as Record<Level, string>,
});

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
    reminderSettings.templates[level]
        .replaceAll('{tenant}', tenantName)
        .replaceAll('{shop}', i.shopCode)
        .replaceAll('{period}', i.periodLabel)
        .replaceAll('{days}', String(i.daysLate))
        .replaceAll('{amount}', `${balanceOf(i).toLocaleString('fr-FR')} FCFA`)
        .replaceAll('{invoice}', i.invoiceNumber);

export const lastReminder = (invoiceId: string) =>
    reminderLog.find((r) => r.invoiceId === invoiceId);
export const remindersFor = (invoiceId: string) =>
    reminderLog.filter((r) => r.invoiceId === invoiceId);

type TenantLookup = (id: string | null) => Tenant | null | undefined;

/**
 * Send a reminder for each unpaid invoice: the server texts and/or emails the tenant (in their language) and
 * records it; the page then reloads the reminders log from the database. WhatsApp is not connected and is
 * skipped by the server. Returns the number of invoices sent for.
 */
export const sendReminders = (
    invoices: Invoice[],
    // Kept for the callers' signature; the server looks the tenant up itself.
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    getTenant: TenantLookup,
    opts: {
        channels?: Channel[];
        level?: Level | 'auto';
        message?: string;
        by?: string;
    } = {},
): number => {
    const channels = opts.channels?.length
        ? opts.channels
        : reminderSettings.channels;
    const unpaid = invoices.filter((i) => balanceOf(i) > 0);
    if (!unpaid.length) return 0;

    const auto = !opts.level || opts.level === 'auto';
    router.post(
        '/reminders',
        {
            invoices: unpaid.map((i) => i.id),
            channels,
            level: auto ? 'auto' : opts.level,
            // Each invoice's level from the thresholds set on this page.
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
