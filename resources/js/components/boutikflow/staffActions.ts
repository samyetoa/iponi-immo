import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { useBoutikFlowStore } from './useBoutikFlowStore';

/** Email or text the tenant what they were billed, paid and still owe; the layout says whether it went out. */
export const sendStatement = (tenantId: string) =>
    router.post(`/tenants/${encodeURIComponent(tenantId)}/statement`, {}, { preserveScroll: true, preserveState: true });

/** Sign a user out of every device. */
export const revokeSessions = (userId: string, name: string) => {
    if (!window.confirm(trans('Sign :name out of every device?', { name }))) return;
    const { pushToast } = useBoutikFlowStore();
    router.post(`/configuration/users/${userId}/revoke-sessions`, {}, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => pushToast('Signed out of every device', name, 'emerald'),
        onError: (e) => pushToast('Could not save', Object.values(e)[0] ?? 'Something went wrong', 'amber'),
    });
};
