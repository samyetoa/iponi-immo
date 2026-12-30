import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { compressPhoto, MAX_PHOTOS } from './issuePhotos';
import type { Category, Severity } from './shopLogs';
import { useBoutikFlowStore } from './useBoutikFlowStore';

/** The tenant's "Report a problem" form (desktop panel and phone sheet). */
export function useReportProblem(onSent: () => void) {
    const { tenantShops, pushToast } = useBoutikFlowStore();
    const blank = () => ({
        shopId: tenantShops.value[0]?.id ?? '',
        title: '',
        detail: '',
        category: 'Plumbing' as Category,
        severity: 'Medium' as Severity,
        photos: [] as string[],
    });
    const form = reactive(blank());
    const sending = ref(false);
    const canSend = computed(
        () => !!form.shopId && !!form.title.trim() && !sending.value,
    );
    const addPhotos = async (e: Event) => {
        const input = e.target as HTMLInputElement;
        const files = [...(input.files ?? [])]
            .filter((f) => f.type.startsWith('image/'))
            .slice(0, MAX_PHOTOS - form.photos.length);
        for (const f of files) {
            try {
                form.photos.push(await compressPhoto(f));
            } catch {
                pushToast(trans('Could not read a photo'), f.name, 'amber');
            }
        }
        input.value = '';
    };
    const send = () => {
        if (!canSend.value) return;
        sending.value = true;
        router.post(
            '/tenant/issues',
            { ...form, title: form.title.trim(), detail: form.detail.trim() },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    pushToast(
                        trans('Problem reported'),
                        trans('The administration has been notified.'),
                        'emerald',
                    );
                    Object.assign(form, blank());
                    onSent();
                },
                // Kept open with what was typed, so it can be corrected and sent again.
                onError: (e) =>
                    pushToast(
                        Object.values(e)[0] ?? trans('Something went wrong'),
                        undefined,
                        'amber',
                    ),
                onFinish: () => (sending.value = false),
            },
        );
    };
    return { form, tenantShops, sending, canSend, addPhotos, send, reset: () => Object.assign(form, blank()) };
}
