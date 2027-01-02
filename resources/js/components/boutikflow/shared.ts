import { trans } from 'laravel-vue-i18n';
import { dateLocale } from '@/lib/dateLocale';
import type { InvoiceStatus, Lease, ShopStatus } from './types';

/** Today (local date, YYYY-MM-DD). */
export const TODAY = (() => {
    const d = new Date();
    const p = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
})();

export const shopStatusStyle: Record<
    ShopStatus,
    { label: string; badge: string; dot: string }
> = {
    paid: {
        label: 'Paid',
        badge: 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-600/15',
        dot: 'bg-emerald-500',
    },
    due_soon: {
        label: 'Partial / Due',
        badge: 'bg-amber-50 text-amber-800 ring-1 ring-amber-600/20',
        dot: 'bg-[#FF9500]',
    },
    overdue: {
        label: 'Overdue',
        badge: 'bg-rose-50 text-rose-700 ring-1 ring-rose-600/20',
        dot: 'bg-[#FF3B30]',
    },
    available: {
        label: 'Available',
        badge: 'bg-slate-100 text-slate-600 ring-1 ring-slate-300/70',
        dot: 'bg-slate-400',
    },
};

export const invoiceBadge: Record<InvoiceStatus, string> = {
    Paid: 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-600/15',
    Partial: 'bg-amber-50 text-amber-800 ring-1 ring-amber-600/20',
    'Due Soon': 'bg-sky-50 text-sky-700 ring-1 ring-sky-600/20',
    Overdue: 'bg-rose-50 text-rose-700 ring-1 ring-rose-600/20',
};

export const formatDate = (iso: string): string =>
    new Date(iso.slice(0, 10) + 'T00:00:00').toLocaleDateString(dateLocale(), {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });

export const daysBetween = (a: string, b: string): number =>
    Math.round(
        (new Date(b.slice(0, 10)).getTime() -
            new Date(a.slice(0, 10)).getTime()) /
            86_400_000,
    );

export const leaseProgress = (lease: Lease): number => {
    const total = daysBetween(lease.startDate, lease.endDate);
    const done = daysBetween(lease.startDate, TODAY);
    return total > 0
        ? Math.max(2, Math.min(100, Math.round((done / total) * 100)))
        : 0;
};

export const card =
    'rounded-[20px] border border-slate-200 bg-bf-surface shadow-[0_1px_2px_rgba(0,0,0,0.04),0_10px_30px_-14px_rgba(0,0,0,0.12)]';
export const inputCls =
    'w-full rounded-[10px] border border-transparent bg-slate-100 px-3 py-2 text-sm text-slate-900 outline-none transition placeholder:text-slate-500 focus:border-bf-accent focus:bg-bf-surface focus:ring-4 focus:ring-bf-accent/20';
export const labelCls =
    'mb-1 block text-[11px] font-semibold tracking-wider text-slate-500 uppercase';
export const btnPrimary =
    'inline-flex items-center justify-center gap-2 rounded-full bg-bf-accent px-4 py-2 text-sm font-semibold text-white transition active:scale-[0.97] hover:bg-bf-accent-hover';
export const btnGhost =
    'inline-flex items-center justify-center gap-2 rounded-full bg-slate-100 px-3.5 py-2 text-sm font-semibold text-slate-900 transition active:scale-[0.97] hover:bg-slate-300/50';

/** A start date, or "Before Iponi Immo" when nobody typed one (a tenant from before the app). */
export const formatStart = (date: string, unknown?: boolean): string => (unknown ? trans('Before Iponi Immo') : formatDate(date));
