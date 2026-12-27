import { reactive } from 'vue';

/** Shops list state shared by the screen and its filter sheet. */
export type ShopTab = 'All' | 'Available' | 'Occupied' | 'Overdue';
export const shopF = reactive({
    tab: 'All' as ShopTab,
    complex: '',
    floor: '',
    min: '',
    max: '',
});
