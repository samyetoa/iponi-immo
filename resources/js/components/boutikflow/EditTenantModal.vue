<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { router } from '@inertiajs/vue3';
import { Building2, Languages, LoaderCircle, Mail, Phone, Tag, UserRound } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import SlideOver from './SlideOver.vue';
import { btnPrimary, inputCls, labelCls } from './shared';
import { useBoutikFlowStore } from './useBoutikFlowStore';

const props = defineProps<{ tenantId: string | null }>();
const emit = defineEmits<{ close: [] }>();
const { state, pushToast } = useBoutikFlowStore();

const tenant = computed(() => state.tenants.find((x) => x.id === props.tenantId) ?? null);
const categories = computed(() => [...new Set(state.tenants.map((t) => t.category).filter(Boolean))].sort());
const shopCount = computed(() => state.leases.filter((l) => l.tenantId === props.tenantId).length);

const form = reactive({ businessName: '', contactName: '', phone: '', email: '', category: '', language: 'en' as 'en' | 'fr' });
const errors = ref<Record<string, string>>({});
const saving = ref(false);
watch(
    tenant,
    (t) => {
        errors.value = {};
        if (t) Object.assign(form, { businessName: t.businessName, contactName: t.contactName, phone: t.phone, email: t.email, category: t.category, language: t.language });
    },
    { immediate: true },
);

const submit = () => {
    const t = tenant.value;
    if (!t || saving.value) return;
    saving.value = true;
    const body = { ...form, businessName: form.businessName.trim(), email: form.email.trim() || null };
    router.patch(`/tenants/${t.id}`, body as never, {
        preserveScroll: true,
        onSuccess: () => {
            Object.assign(t, { ...form, businessName: body.businessName });
            pushToast(trans(':a updated', { a: String(t.contactName) }), 'Tenant details saved', 'emerald');
            emit('close');
        },
        onError: (e) => {
            errors.value = e;
            pushToast('Could not save', Object.values(e)[0] ?? 'Check the highlighted fields', 'amber');
        },
        onFinish: () => (saving.value = false),
    });
};

const ico = 'pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400';
</script>

<template>
    <SlideOver :open="!!tenantId" :title="$t('Edit tenant')" :subtitle="tenant ? `${tenant.contactName} · ${$t(':a shops', { a: String(shopCount) })}` : $t('Update tenant details.')" @close="emit('close')">
        <form id="tenant-form" class="space-y-5" @submit.prevent="submit">
            <div>
                <label :class="labelCls">{{ $t('Tenant name') }}</label>
                <div class="relative"><UserRound :class="ico" /><input v-model="form.contactName" required :class="inputCls" class="!pl-9" :placeholder="$t('Tenant name')" /></div>
                <p v-if="errors.contactName" class="mt-1 text-xs text-rose-600">{{ errors.contactName }}</p>
            </div>
            <div>
                <label :class="labelCls">{{ $t('Category') }}</label>
                <div class="relative"><Tag :class="ico" /><input v-model="form.category" required list="tenant-categories" :class="inputCls" class="!pl-9" :placeholder="$t('Retail')" /></div>
                <datalist id="tenant-categories"><option v-for="c in categories" :key="c" :value="c" /></datalist>
                <p v-if="errors.category" class="mt-1 text-xs text-rose-600">{{ $tr(errors.category) }}</p>
            </div>
            <div>
                <label :class="labelCls">{{ $t('Company (optional)') }}</label>
                <div class="relative"><Building2 :class="ico" /><input v-model="form.businessName" :class="inputCls" class="!pl-9" :placeholder="$t('Company (optional)')" /></div>
                <p v-if="errors.businessName" class="mt-1 text-xs text-rose-600">{{ errors.businessName }}</p>
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label :class="labelCls">{{ $t('Phone') }}</label>
                    <div class="relative"><Phone :class="ico" /><input v-model="form.phone" required type="tel" :class="inputCls" class="!pl-9" :placeholder="$t('Phone')" /></div>
                    <p v-if="errors.phone" class="mt-1 text-xs text-rose-600">{{ errors.phone }}</p>
                </div>
                <div>
                    <label :class="labelCls">{{ $t('Email') }}</label>
                    <div class="relative"><Mail :class="ico" /><input v-model="form.email" type="email" :class="inputCls" class="!pl-9" :placeholder="$t('Email')" /></div>
                    <p v-if="errors.email" class="mt-1 text-xs text-rose-600">{{ errors.email }}</p>
                </div>
            </div>
            <div>
                <label :class="labelCls">{{ $t('Notification language') }}</label>
                <div class="relative">
                    <Languages :class="ico" />
                    <select v-model="form.language" required :class="inputCls" class="!pl-9">
                        <option value="en">{{ $t('English') }}</option>
                        <option value="fr">{{ $t('French') }}</option>
                    </select>
                </div>
                <p v-if="errors.language" class="mt-1 text-xs text-rose-600">{{ errors.language }}</p>
            </div>
            <p class="rounded-xl bg-slate-50 p-3 text-[12px] text-slate-500">{{ $t('The contact person, phone and email are also used by the tenant to sign in to the portal.') }}</p>
        </form>
        <template #footer>
            <button type="submit" form="tenant-form" :disabled="saving" :class="btnPrimary" class="w-full !rounded-xl disabled:opacity-45">
                <LoaderCircle v-if="saving" class="h-4 w-4 animate-spin" />
                {{ $t('Save changes') }}
            </button>
        </template>
    </SlideOver>
</template>
