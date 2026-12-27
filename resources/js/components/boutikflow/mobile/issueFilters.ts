import { reactive } from 'vue';

/** Shared filter state for the Shop issues page and its filter sheet. */
export const issF = reactive({ shop: '', cat: '', sev: '' });
