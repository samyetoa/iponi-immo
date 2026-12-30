import { router } from '@inertiajs/vue3';
import { ownTemplates, reminderSettings } from './reminders';
import type { Level } from './reminders';
import { billingSettings, useBoutikFlowStore } from './useBoutikFlowStore';

/** Automatic invoicing and automatic reminders: stored on the server, changed by administrators only. */
export type AutomationProps = {
    billing: { auto: boolean; dueInDays: number };
    reminders: {
        auto: boolean;
        friendlyAfter: number;
        firmAfter: number;
        finalAfter: number;
        templates: Partial<Record<Level, string>>;
    };
};

export const hydrateAutomation = (a: AutomationProps | null | undefined) => {
    if (!a) return;
    Object.assign(billingSettings, a.billing);
    const { templates, ...rest } = a.reminders;
    Object.assign(reminderSettings, rest);
    for (const k of Object.keys(ownTemplates) as Level[]) delete ownTemplates[k];
    Object.assign(ownTemplates, templates);
};

const save = (section: string, data: Record<string, unknown>) => {
    const { pushToast } = useBoutikFlowStore();
    router.patch('/configuration/automation', { section, ...data } as never, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => pushToast('Settings saved', undefined, 'emerald'),
        onError: (e) => {
            pushToast('Could not save', Object.values(e)[0] ?? 'Something went wrong', 'amber');
            // Put the stored values back on screen.
            router.reload({ only: ['automation'] });
        },
    });
};

export const saveBillingSettings = () => save('billing', { ...billingSettings });
export const saveReminderSettings = () =>
    save('reminders', { ...reminderSettings, templates: { ...ownTemplates } });
