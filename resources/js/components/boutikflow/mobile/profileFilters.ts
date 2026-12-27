import { reactive } from 'vue';

/** Shared filter state for the Profile activity list and its filter sheet. */
export const profF = reactive({
    kind: 'all' as 'all' | 'payments' | 'invoices' | 'leases' | 'shops' | 'issues',
});
