import { router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, reactive } from 'vue';
import { daysBetween, TODAY } from '../shared';
import { formatFCFA, useBoutikFlowStore } from '../useBoutikFlowStore';

export type MNotif = {
    id: string;
    serverId?: string;
    serverRead?: boolean;
    title: string;
    detail: string;
    at: string;
    tone: 'red' | 'orange' | 'green';
    screen: string;
    props: Record<string, unknown>;
};

const read = reactive(new Set<string>());

/** Phone notifications, derived from invoices & receipts (same rules as the desktop bell). */
export function useNotifications() {
    const { state, role, currentTenant, getTenantById } = useBoutikFlowStore();
    const page = usePage<{ dbNotifications?: { items: { id: string; kind: string; title: string; detail: string; tone: string; read: boolean; at: string }[] } | null }>();
    const notifs = computed<MNotif[]>(() => {
        const mine = (tid: string) =>
            role.value === 'manager' || tid === currentTenant.value.id;
        const out: MNotif[] = [];
        for (const i of state.invoices) {
            if (!mine(i.tenantId) || i.amountDue <= i.amountPaid) continue;
            if (i.status !== 'Overdue' && daysBetween(TODAY, i.dueDate) > 7)
                continue;
            out.push({
                id: `inv-${i.id}`,
                title:
                    i.status === 'Overdue'
                        ? trans(':a is :b days overdue', { a: i.invoiceNumber, b: String(i.daysLate) })
                        : trans(':a due soon', { a: i.invoiceNumber }),
                detail: `${role.value === 'manager' ? getTenantById(i.tenantId)?.businessName + ' · ' : ''}${trans('Shop :a', { a: i.shopCode })} · ${formatFCFA(i.amountDue - i.amountPaid)}`,
                at: i.dueDate,
                tone: i.status === 'Overdue' ? 'red' : 'orange',
                screen: 'MInvoiceDetail',
                props: { id: i.id, tenantView: role.value === 'tenant' },
            });
        }
        for (const r of state.receipts
            .filter((x) => mine(x.tenantId))
            .slice(0, 3)) {
            out.push({
                id: `rec-${r.id}`,
                title: trans('Payment received · :receipt', { receipt: r.receiptNumber }),
                detail: `${r.tenantBusinessName} · ${formatFCFA(r.amountPaid)}`,
                at: r.paidAt,
                tone: 'green',
                screen: 'MReceiptDetail',
                props: { id: r.id },
            });
        }
        // The same in-app notifications the desktop bell shows (stored in the database).
        for (const n of page.props.dbNotifications?.items ?? [])
            out.push({
                id: `db-${n.id}`,
                serverId: n.id,
                serverRead: n.read,
                title: n.title,
                detail: n.detail,
                at: n.at.slice(0, 10),
                tone: (['red', 'orange', 'green'].includes(n.tone)
                    ? n.tone
                    : 'green') as MNotif['tone'],
                screen:
                    n.kind === 'payment'
                        ? 'MPayments'
                        : n.kind === 'issue'
                          ? role.value === 'tenant'
                              ? 'TIssues'
                              : 'MIssues'
                          : 'MInvoices',
                props: {},
            });
        return out.sort((a, b) => (a.at < b.at ? 1 : -1));
    });
    const isRead = (n: MNotif) => read.has(n.id) || !!n.serverRead;
    const unread = computed(
        () => notifs.value.filter((n) => !isRead(n)).length,
    );
    return {
        notifs,
        unread,
        isRead,
        markRead: (n: MNotif) => {
            read.add(n.id);
            if (n.serverId && !n.serverRead)
                router.post(
                    `/notifications/${n.serverId}/read`,
                    {},
                    { preserveScroll: true, preserveState: true },
                );
        },
        markAll: () => {
            notifs.value.forEach((n) => read.add(n.id));
            if (notifs.value.some((n) => n.serverId && !n.serverRead))
                router.post(
                    '/notifications/read-all',
                    {},
                    { preserveScroll: true, preserveState: true },
                );
        },
    };
}
