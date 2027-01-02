import { trans } from 'laravel-vue-i18n';
import { tr } from '@/lib/locale';
import { computed } from 'vue';
import { useBoutikFlowStore } from '../useBoutikFlowStore';
import { TODAY } from '../shared';

export type AgendaKindKey =
    | 'overdue'
    | 'due'
    | 'paid'
    | 'lease_end'
    | 'lease_start';
export type AgendaEv = {
    id: string;
    date: string;
    kind: AgendaKindKey;
    title: string;
    sub: string;
    amount?: number;
    tenantId?: string;
    shopCode?: string;
    action: string;
    go: { type: 'invoice' | 'receipt' | 'shop'; id: string };
};
export const AGENDA_KINDS: {
    k: AgendaKindKey;
    label: string;
    short: string;
    color: string;
}[] = [
    { k: 'overdue', label: 'Overdue', short: 'Overdue', color: '#FF3B30' },
    { k: 'due', label: 'Rent due', short: 'Due', color: '#FF9500' },
    { k: 'paid', label: 'Payments', short: 'Paid', color: '#34C759' },
    { k: 'lease_end', label: 'Lease ends', short: 'Ends', color: '#5856D6' },
    {
        k: 'lease_start',
        label: 'Lease starts',
        short: 'Starts',
        color: '#0071E3',
    },
];
export const kindOf = (k: AgendaKindKey) =>
    AGENDA_KINDS.find((x) => x.k === k)!;

/** Every agenda event (same source data as the desktop Agenda). */
export function useAgendaEvents() {
    const { state, getTenantById } = useBoutikFlowStore();
    return computed<AgendaEv[]>(() => {
        const out: AgendaEv[] = [];
        for (const i of state.invoices) {
            const bal = i.amountDue - i.amountPaid;
            if (bal <= 0) continue;
            out.push({
                id: `i-${i.id}`,
                date: i.dueDate.slice(0, 10),
                kind: i.dueDate.slice(0, 10) < TODAY ? 'overdue' : 'due',
                title: getTenantById(i.tenantId)?.contactName ?? '',
                sub: trans('Shop :a · :b · :c', { a: String(i.shopCode), b: String(i.invoiceNumber), c: tr(i.periodLabel) }),
                amount: bal,
                tenantId: i.tenantId,
                shopCode: i.shopCode,
                action: 'Record Payment',
                go: { type: 'invoice', id: i.id },
            });
        }
        for (const r of state.receipts) {
            out.push({
                id: `r-${r.id}`,
                date: r.paidAt.slice(0, 10),
                kind: 'paid',
                title: r.tenantContactName,
                sub: trans('Shop :a · :b', { a: String(r.shopCode), b: String(r.receiptNumber) }),
                amount: r.amountPaid,
                tenantId: r.tenantId,
                shopCode: r.shopCode,
                action: 'View Receipt',
                go: { type: 'receipt', id: r.id },
            });
        }
        for (const l of state.leases) {
            const t = getTenantById(l.tenantId)?.contactName ?? '';
            out.push({
                id: `le-${l.id}`,
                date: l.endDate,
                kind: 'lease_end',
                title: t,
                sub: trans('Shop :a · lease expires', { a: String(l.shopCode) }),
                tenantId: l.tenantId,
                shopCode: l.shopCode,
                action: 'Open Shop',
                go: { type: 'shop', id: l.shopId },
            });
            if (!l.startUnknown) out.push({
                id: `ls-${l.id}`,
                date: l.startDate,
                kind: 'lease_start',
                title: t,
                sub: trans('Shop :a · lease begins', { a: String(l.shopCode) }),
                tenantId: l.tenantId,
                shopCode: l.shopCode,
                action: 'Open Shop',
                go: { type: 'shop', id: l.shopId },
            });
        }
        return out;
    });
}
