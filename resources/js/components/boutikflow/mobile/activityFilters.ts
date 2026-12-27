import { reactive } from 'vue';

export const activityF = reactive({
    kind: 'all' as string,
    tenant: '',
    shop: '',
    from: '',
    to: '',
});
