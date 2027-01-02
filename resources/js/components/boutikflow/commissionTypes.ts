import { dateLocale } from '@/lib/dateLocale';
export type CommissionBeneficiaryShare = {
    ref: number;
    startsOn: string;
    endsOn: string | null;
    id: number;
    name: string;
    type: string | null;
    rate: number;
    amount: number;
    paid: number;
};

export type CommissionMonth = {
    month: string; // YYYY-MM
    leases: number;
    rentTotal: number;
    commission: number;
    rate: number;
    paid: number;
    balance: number;
    status: 'Paid' | 'Partial' | 'Unpaid';
    paidAt: string | null;
    closed: boolean;
    beneficiaries: CommissionBeneficiaryShare[];
};

export type CommissionLease = {
    id: number;
    shop: string;
    zone: string;
    zoneOverride: boolean;
    tenant: string;
    startUnknown?: boolean;
    rent: number;
    rate: number;
    commission: number;
    start: string;
    end: string;
    until: string;
    status: string;
};

export type CommissionZone = {
    zone: string;
    leases: number;
    rent: number;
    rate: number;
    commission: number;
};

export const monthLabel = (k: string): string =>
    new Date(`${k}-01T00:00:00`).toLocaleDateString(dateLocale(), {
        month: 'long',
        year: 'numeric',
    });

export const STATUS_LABEL: Record<CommissionMonth['status'], string> = {
    Paid: 'Paid',
    Partial: 'Partially paid',
    Unpaid: 'Not paid',
};
export const STATUS_PILL: Record<CommissionMonth['status'], string> = {
    Paid: 'bg-emerald-50 text-emerald-700',
    Partial: 'bg-amber-50 text-amber-800',
    Unpaid: 'bg-rose-50 text-rose-700',
};
export const STATUS_DOT: Record<CommissionMonth['status'], string> = {
    Paid: 'bg-emerald-500',
    Partial: 'bg-[#FF9500]',
    Unpaid: 'bg-rose-500',
};

export type CommissionPaymentRow = {
    id: number;
    reference?: string | null;
    amount: number;
    paidAt: string;
    by: string | null;
};

export type UserCommission = {
    rates: { id: number; rate: number; startsOn: string; endsOn: string | null }[];
    months: {
        month: string;
        rate: number;
        amount: number;
        paid: number;
        balance: number;
        status: CommissionMonth['status'];
        paidAt: string | null;
    }[];
};
