import { reactive } from 'vue';

// Shared between the Shop operations page and its filter sheet (like shopFilters.ts).
export const opF = reactive({ type: '', priority: '', zone: '' });
