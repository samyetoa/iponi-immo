import { reactive } from 'vue';

/** List state for the Invoices and Payments screens, shared with their filter sheet and the Home shortcuts. */
export type InvTab = 'All' | 'Overdue' | 'Partial' | 'Due Soon' | 'Paid';
export type RecTab = 'All' | 'Cash' | 'Mobile Money' | 'Bank Transfer';

export const invF = reactive({
    tab: 'All' as InvTab,
    tenant: '',
    shop: '',
    from: '',
    to: '',
});
export const recF = reactive({
    tab: 'All' as RecTab,
    tenant: '',
    shop: '',
    from: '',
    to: '',
});
