<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ChevronLeft } from '@lucide/vue';
import { reactive, ref } from 'vue';
import { TODAY } from '../../shared';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';
import { closeSheet } from '../nav';

// Add or edit who receives the management commission, at what share and over which period.
type Assignment = { id: number; userId: number; rate: number; startsOn: string; endsOn: string | null };
const props = defineProps<{
    admins: { id: number; name: string; type: string | null }[];
    assignment?: Assignment;
    onDone?: () => void;
}>();
const { pushToast } = useBoutikFlowStore();
const a = props.assignment;
const form = reactive({
    user_id: (a?.userId ?? '') as number | '',
    rate: (a?.rate ?? '') as number | '',
    starts_on: a?.startsOn ?? TODAY,
    ends_on: a?.endsOn ?? '',
});
const errors = ref<Record<string, string>>({});
const busy = ref(false);
const submit = () => {
    busy.value = true;
    const body = { ...form, ends_on: form.ends_on || null };
    const opts = {
        preserveScroll: true,
        onSuccess: () => {
            pushToast('Commission rate saved', undefined, 'emerald');
            props.onDone?.();
            closeSheet();
        },
        onError: (e: Record<string, string>) => (errors.value = e),
        onFinish: () => (busy.value = false),
    };
    if (a) router.patch(`/configuration/commission-rates/${a.id}`, body as never, opts);
    else router.post('/configuration/commission-rates', body as never, opts);
};
const field = 'h-12 w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none focus:bg-[#e1e3e8]';
const label = 'mb-1.5 block text-[13px] font-medium text-[#44474e]';
</script>

<template>
    <div class="flex min-h-full flex-col">
        <header class="sticky top-0 z-10 flex h-14 shrink-0 items-center gap-1 bg-[#f5f5f7] pl-1">
            <button :aria-label="$t('Close')" class="m-ripple grid size-12 place-items-center rounded-full" @click="closeSheet"><ChevronLeft :size="24" /></button>
            <h2 class="flex-1 text-[17px] font-semibold">{{ a ? $t('Edit rate') : $t('Add a rate') }}</h2>
        </header>
        <div class="flex-1 space-y-4 px-4 pb-4">
            <div>
                <label :class="label">{{ $t('Administrator') }}</label>
                <select v-model="form.user_id" :class="field"><option value="" disabled>—</option><option v-for="u in admins" :key="u.id" :value="u.id">{{ u.name }}</option></select>
                <p v-if="errors.user_id" class="mt-1 text-[12.5px] text-[#ef4444]">{{ errors.user_id }}</p>
            </div>
            <div>
                <label :class="label">{{ $t('Rate (%)') }}</label>
                <input v-model.number="form.rate" type="number" inputmode="decimal" step="0.01" min="0.01" max="100" :class="field" />
                <p v-if="errors.rate" class="mt-1 text-[12.5px] text-[#ef4444]">{{ errors.rate }}</p>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label :class="label">{{ $t('Starts on') }}</label><input v-model="form.starts_on" type="date" :class="field" class="px-3" /></div>
                <div><label :class="label">{{ $t('Ends on') }}</label><input v-model="form.ends_on" type="date" :class="field" class="px-3" /></div>
            </div>
            <p v-if="errors.starts_on || errors.ends_on" class="text-[12.5px] text-[#ef4444]">{{ errors.starts_on ?? errors.ends_on }}</p>
        </div>
        <div class="px-4 pb-4">
            <button class="m-ripple h-12 w-full rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white disabled:opacity-50" :disabled="busy" @click="submit">
                {{ busy ? $t('Saving…') : $t('Save') }}
            </button>
        </div>
    </div>
</template>
