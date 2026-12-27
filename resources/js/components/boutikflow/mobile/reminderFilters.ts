import { reactive } from 'vue';
import type { Level } from '../reminders';

// Shared between the Reminders page and its filter sheet.
export const remF = reactive({
    level: '' as '' | Level,
    reminded: '' as '' | 'never' | 'sent',
});
