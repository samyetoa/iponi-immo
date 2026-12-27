import { reactive } from 'vue';

/** Tenants list state shared by the screen and its filter sheet. */
export type TenantTab = 'All' | 'Arrears' | 'Settled';
export const tenantF = reactive({
    tab: 'All' as TenantTab,
    category: '',
    shops: '' as '' | 'with' | 'none',
});
