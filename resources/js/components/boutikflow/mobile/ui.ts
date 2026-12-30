import { tr } from '@/lib/locale';
import type { InvoiceStatus, ShopStatus } from '../types';

export const COLORS = {
    accent: '#0071e3',
    green: '#65a30d',
    orange: '#f97316',
    red: '#ef4444',
    indigo: '#8b5cf6',
    grey: '#737373',
};

export const shopColor: Record<ShopStatus, string> = {
    paid: COLORS.green,
    due_soon: COLORS.orange,
    overdue: COLORS.red,
    available: COLORS.grey,
};

export const shopLabel: Record<ShopStatus, string> = {
    paid: 'Paid',
    due_soon: 'Partial / due',
    overdue: 'Overdue',
    available: 'Available',
};

export const invColor: Record<InvoiceStatus, string> = {
    Paid: COLORS.green,
    Partial: COLORS.orange,
    'Due Soon': '#0ea5e9',
    Overdue: COLORS.red,
};

/** A shop's "photo": gradient from the tenant's brand colour (grey when vacant). */
export function shopGradient(color: string | null): string {
    const c = color ?? '#8E9AAF';
    return `linear-gradient(135deg, ${c}, color-mix(in srgb, ${c} 60%, black))`;
}

export const compactFCFA = (v: number) =>
    v >= 1_000_000
        ? `${+(v / 1_000_000).toFixed(1)}M`
        : v >= 1_000
          ? `${Math.round(v / 1_000)}k`
          : String(Math.round(v));

import { TODAY } from '../shared';

/** Last 12 months of collected (receipts) and billed (invoices), oldest first. */
export function monthlySeries(state: {
    receipts: { paidAt: string; amountPaid: number }[];
    invoices: { dueDate: string; amountDue: number }[];
}) {
    const [y, m] = TODAY.split('-').map(Number);
    const months = Array.from({ length: 12 }, (_, i) => {
        const d = new Date(y, m - 1 - (11 - i), 1);
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    });
    const names = [
        'Jan',
        'Feb',
        'Mar',
        'Apr',
        'May',
        'Jun',
        'Jul',
        'Aug',
        'Sep',
        'Oct',
        'Nov',
        'Dec',
    ];
    return {
        labels: months.map((ym) => tr(names[Number(ym.slice(5, 7)) - 1])),
        collected: months.map((ym) =>
            state.receipts
                .filter((r) => r.paidAt.slice(0, 7) === ym)
                .reduce((a, r) => a + r.amountPaid, 0),
        ),
        billed: months.map((ym) =>
            state.invoices
                .filter((i) => i.dueDate.slice(0, 7) === ym)
                .reduce((a, i) => a + i.amountDue, 0),
        ),
    };
}
