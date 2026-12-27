import { router } from '@inertiajs/vue3';
import { exportReceiptsPdf } from '@/lib/pdf/exports';

/** What a tenant can do in the portal: keep their account up to date and download their receipts as PDF. */

const firstError = (e: Record<string, string>) =>
    Object.values(e)[0] ?? 'Something went wrong';

export const saveTenantProfile = (
    data: { contactName: string; email: string; phone: string },
    onDone: () => void,
    onError: (m: string) => void,
) =>
    router.patch('/tenant/profile', data, {
        preserveScroll: true,
        onSuccess: onDone,
        onError: (e) => onError(firstError(e)),
    });

export const saveTenantPassword = (
    data: { current: string; next: string; confirm: string },
    onDone: () => void,
    onError: (m: string) => void,
) =>
    router.put(
        '/tenant/profile/password',
        {
            current_password: data.current,
            password: data.next,
            password_confirmation: data.confirm,
        },
        {
            preserveScroll: true,
            onSuccess: onDone,
            onError: (e) => onError(firstError(e)),
        },
    );

const idOf = (id: string) => id.replace(/^rec-/, '');

/** Download one receipt, or several (by id), or all of them as a PDF. */
export const downloadReceiptsPdf = (ids?: string[]) => {
    // Drawn in the browser, with the receipt template chosen in Settings.
    void exportReceiptsPdf(ids);
};
