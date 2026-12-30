<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { router } from '@inertiajs/vue3';
import { CircleCheck, LoaderCircle, ShieldAlert, ShieldCheck } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import SlideOver from './SlideOver.vue';
import { btnPrimary, inputCls, labelCls } from './shared';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const props = defineProps<{ shopId: string | null }>();
const emit = defineEmits<{ close: [] }>();
const { state, pushToast } = useBoutikFlowStore();

const shop = computed(() => state.shops.find((s) => s.id === props.shopId) ?? null);
const lease = computed(() => state.leases.find((l) => l.shopId === props.shopId) ?? null);
const tenant = computed(() => state.tenants.find((t) => t.id === lease.value?.tenantId) ?? null);

const form = reactive({ condition: 'good' as 'good' | 'damaged', deduction: 0, note: '' });
const errors = ref<Record<string, string>>({});
const saving = ref(false);
watch(
    () => props.shopId,
    () => {
        Object.assign(form, { condition: 'good', deduction: 0, note: '' });
        errors.value = {};
        saving.value = false;
    },
);

const held = computed(() => lease.value?.securityDeposit ?? 0);
const deducted = computed(() => (form.condition === 'good' ? 0 : Math.min(Math.max(0, Number(form.deduction) || 0), held.value)));
const refund = computed(() => held.value - deducted.value);

const submit = () => {
    const s = shop.value;
    if (!s || saving.value) return;
    saving.value = true;
    router.post(
        `/shops/${s.code}/end-lease`,
        { condition: form.condition, deduction: deducted.value, note: form.note.trim() || null } as never,
        {
            onSuccess: () => {
                pushToast(
                    trans('Subscription of :a ended', { a: String(s.code) }),
                    refund.value > 0 ? trans('Caution of :a to return to the tenant', { a: formatFCFA(refund.value) }) : 'The caution was kept to cover the damage',
                    'emerald',
                );
                emit('close');
                router.visit('/subscriptions');
            },
            onError: (e) => {
                errors.value = e;
                pushToast('Could not end the subscription', Object.values(e)[0] ?? 'Check the highlighted fields', 'amber');
            },
            onFinish: () => (saving.value = false),
        },
    );
};
</script>

<template>
    <SlideOver
        :open="!!shopId && !!lease"
        :title="$t('End subscription & return caution')"
        :subtitle="shop && tenant ? `${$t('Shop')} ${shop.code} · ${tenant.contactName}` : ''"
        @close="emit('close')"
    >
        <form id="end-lease-form" class="space-y-5" @submit.prevent="submit">
            <div>
                <label :class="labelCls">{{ $t('Condition of the shop') }}</label>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        class="flex items-center gap-2 rounded-xl border p-3 text-left text-sm font-medium transition"
                        :class="form.condition === 'good' ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                        @click="form.condition = 'good'"
                    >
                        <ShieldCheck class="h-4 w-4" /> {{ $t('Good condition') }}
                    </button>
                    <button
                        type="button"
                        class="flex items-center gap-2 rounded-xl border p-3 text-left text-sm font-medium transition"
                        :class="form.condition === 'damaged' ? 'border-rose-300 bg-rose-50 text-rose-800' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                        @click="form.condition = 'damaged'"
                    >
                        <ShieldAlert class="h-4 w-4" /> {{ $t('Damage found') }}
                    </button>
                </div>
            </div>

            <template v-if="form.condition === 'damaged'">
                <div>
                    <label :class="labelCls">{{ $t('Amount kept for the damage') }}</label>
                    <div class="relative">
                        <input v-model.number="form.deduction" type="number" min="0" :max="held" :class="inputCls" class="tabular-nums" />
                        <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-[11px] text-slate-400">FCFA</span>
                    </div>
                    <p v-if="errors.deduction" class="mt-1 text-xs text-rose-600">{{ errors.deduction }}</p>
                </div>
                <div>
                    <label :class="labelCls">{{ $t('What was damaged?') }}</label>
                    <textarea v-model="form.note" rows="3" maxlength="1000" :class="inputCls" class="!h-auto py-2" :placeholder="$t('Broken glass door, damaged wall…')" />
                    <p v-if="errors.note" class="mt-1 text-xs text-rose-600">{{ $tr(errors.note) }}</p>
                </div>
            </template>

            <dl class="space-y-2 rounded-2xl bg-slate-50 p-4 text-sm">
                <div class="flex justify-between"><dt class="text-slate-500">{{ $t('Caution paid') }}</dt><dd class="font-medium tabular-nums">{{ formatFCFA(held) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">{{ $t('Kept for damage') }}</dt><dd class="font-medium text-rose-600 tabular-nums">− {{ formatFCFA(deducted) }}</dd></div>
                <div class="flex justify-between border-t border-slate-200 pt-2"><dt class="font-semibold">{{ $t('To return to the tenant') }}</dt><dd class="font-semibold text-emerald-700 tabular-nums">{{ formatFCFA(refund) }}</dd></div>
            </dl>
            <p v-if="errors.condition" class="rounded-xl bg-rose-50 p-3 text-sm font-medium text-rose-700">{{ errors.condition }}</p>
            <p class="rounded-xl bg-amber-50 p-3 text-[12px] text-amber-800">{{ $t('The subscription ends today and the shop becomes available again. This cannot be undone.') }}</p>
        </form>
        <template #footer>
            <button type="submit" form="end-lease-form" :disabled="saving" :class="btnPrimary" class="w-full !rounded-xl disabled:opacity-45">
                <LoaderCircle v-if="saving" class="h-4 w-4 animate-spin" />
                <CircleCheck v-else class="h-4 w-4" />
                {{ $t('End subscription') }}
            </button>
        </template>
    </SlideOver>
</template>
