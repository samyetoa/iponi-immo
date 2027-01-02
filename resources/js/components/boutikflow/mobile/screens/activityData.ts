import { computed } from 'vue';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';

export type ActKind = 'payment' | 'lease' | 'overdue' | 'due';
export type ActEv = {
    at: string;
    kind: ActKind;
    title: string;
    who: string;
    shop: string;
    amount?: number;
    ref: string;
    receiptId?: string;
};
export const ACT_KINDS: { k: ActKind; label: string; color: string }[] = [
    { k: 'payment', label: 'Payments', color: '#34C759' },
    { k: 'lease', label: 'Leases', color: '#5856D6' },
    { k: 'overdue', label: 'Overdue', color: '#FF3B30' },
    { k: 'due', label: 'Rent due', color: '#FF9500' },
];
export const actColor = (k: ActKind) => ACT_KINDS.find((x) => x.k === k)!.color;
export const actLabel = (k: ActKind) => ACT_KINDS.find((x) => x.k === k)!.label;

/** Same event feed as the desktop Activity Log. */
export function useActivityEvents() {
    const { state, getTenantById } = useBoutikFlowStore();
    return computed<ActEv[]>(() => {
        const out: ActEv[] = [];
        state.receipts.forEach((r) =>
            out.push({
                at: r.paidAt,
                kind: 'payment',
                title: 'Payment received',
                who: r.tenantContactName,
                shop: r.shopCode,
                amount: r.amountPaid,
                ref: r.receiptNumber,
                receiptId: r.id,
            }),
        );
        state.leases.filter((l) => !l.startUnknown).forEach((l) =>
            out.push({
                at: l.startDate,
                kind: 'lease',
                title: 'Lease started',
                who: getTenantById(l.tenantId)?.contactName ?? '—',
                shop: l.shopCode,
                ref: l.id,
            }),
        );
        state.invoices.forEach((i) =>
            out.push({
                at: i.dueDate,
                kind: i.status === 'Overdue' ? 'overdue' : 'due',
                title:
                    i.status === 'Overdue'
                        ? 'Invoice overdue'
                        : 'Invoice issued',
                who: getTenantById(i.tenantId)?.contactName ?? '—',
                shop: i.shopCode,
                amount: i.amountDue,
                ref: i.invoiceNumber,
            }),
        );
        return out.sort((a, b) => (a.at < b.at ? 1 : -1));
    });
}
