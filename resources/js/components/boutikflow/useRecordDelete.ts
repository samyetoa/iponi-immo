import { router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import { isAdmin } from './access';
import { useBoutikFlowStore } from './useBoutikFlowStore';

/** The lists whose rows an administrator can delete (see Manager\DeleteController for the rules). */
export type DeletableType =
    | 'zone'
    | 'shop'
    | 'tenant'
    | 'lease'
    | 'invoice'
    | 'workOrder'
    | 'issue'
    | 'reminder'
    | 'user';

const NOUNS: Record<DeletableType, [string, string]> = {
    zone: ['zone', 'zones'],
    shop: ['shop', 'shops'],
    tenant: ['tenant', 'tenants'],
    lease: ['subscription', 'subscriptions'],
    invoice: ['invoice', 'invoices'],
    workOrder: ['work order', 'work orders'],
    issue: ['issue', 'issues'],
    reminder: ['reminder', 'reminders'],
    user: ['user', 'users'],
};

type DeletionResult = {
    deleted: number;
    refused: { label: string; reason: string }[];
};

const deleting = ref(false);

/** Administrators of the manager portal only: the tenant portal never shows delete. */
export const canDeleteRecords = computed(
    () =>
        isAdmin.value &&
        (usePage().props as { auth?: { portal?: string | null } }).auth
            ?.portal === 'manager',
);

/**
 * Delete one row (`remove('shop', [id], 'A-002')`) or the selected rows of a list. Administrators only:
 * other users never see the buttons. The server refuses rows that other records depend on and says why;
 * the lists refresh by themselves from the fresh page data.
 */
export function useRecordDelete() {
    const { pushToast } = useBoutikFlowStore();

    function remove(
        type: DeletableType,
        ids: string[],
        name?: string,
        onDeleted?: (deleted: number) => void,
    ): void {
        if (!canDeleteRecords.value || !ids.length || deleting.value) return;

        const [one, many] = NOUNS[type];
        const question =
            ids.length === 1
                ? trans('Delete :name? This cannot be undone.', {
                      name: name ?? trans(`this ${one}`),
                  })
                : trans('Delete :count :things? This cannot be undone.', {
                      count: String(ids.length),
                      things: trans(many),
                  });
        if (!window.confirm(question)) return;

        deleting.value = true;
        router.post(
            '/records/delete',
            { type, ids },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    const result = (page.flash as { deletion?: DeletionResult })
                        .deletion;
                    if (!result) return;
                    const first = result.refused[0];
                    if (result.deleted && !first) {
                        pushToast(
                            trans('Deleted'),
                            result.deleted === 1
                                ? (name ?? trans(`1 ${one}`))
                                : trans(':count :things', {
                                      count: String(result.deleted),
                                      things: trans(many),
                                  }),
                            'emerald',
                        );
                    } else if (first) {
                        pushToast(
                            result.deleted
                                ? trans(':deleted deleted, :refused kept', {
                                      deleted: String(result.deleted),
                                      refused: String(result.refused.length),
                                  })
                                : trans('Could not delete'),
                            `${first.label}: ${first.reason}`,
                            'amber',
                        );
                    }
                    if (result.deleted) onDeleted?.(result.deleted);
                },
                onError: (errors) =>
                    pushToast(
                        trans('Could not delete'),
                        Object.values(errors)[0] ?? trans('Something went wrong'),
                        'amber',
                    ),
                onFinish: () => {
                    deleting.value = false;
                },
            },
        );
    }

    return { canDelete: canDeleteRecords, deleting, remove };
}
