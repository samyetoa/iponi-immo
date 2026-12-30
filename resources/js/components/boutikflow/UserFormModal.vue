<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { BadgeCheck, KeyRound, LoaderCircle, Mail, Phone, ShieldCheck, UserRound, Wand2 } from '@lucide/vue';
import { reactive, ref, watch } from 'vue';
import { Checkbox } from '@/components/ui/checkbox';
import SlideOver from './SlideOver.vue';
import { btnPrimary, inputCls, labelCls } from './shared';
import type { AppUser, RoleRow } from './usersData';
import { useBoutikFlowStore } from './useBoutikFlowStore';

const props = defineProps<{ open: boolean; user: AppUser | null; roles: RoleRow[]; selfId?: string; /** A tenant's account: it keeps the Tenant role. */ tenant?: boolean }>();
const emit = defineEmits<{ close: [] }>();
const { pushToast } = useBoutikFlowStore();

const blank = () => ({ name: '', title: '', email: '', phone: '', role: '', password: '', active: true, smsAlerts: true });
const form = reactive(blank());
const errors = ref<Record<string, string>>({});
const saving = ref(false);
const showPassword = ref(false);

watch(
    () => [props.open, props.user],
    () => {
        if (!props.open) return;
        errors.value = {};
        showPassword.value = false;
        Object.assign(form, props.user
            ? { name: props.user.name, title: props.user.title, email: props.user.email, phone: props.user.phone, role: props.user.role, password: '', active: props.user.active, smsAlerts: props.user.smsAlerts ?? true }
            : { ...blank(), role: props.roles[0]?.name ?? '' });
    },
    { immediate: true },
);

// Meets the server rule (production: 12+ characters, upper and lower case, a number and a symbol): 14 characters with
// at least one of each kind, in random order. No look-alike characters (0/O, 1/l/I) and only symbols that are easy to type
// on a phone, since the password is sent by SMS.
const generate = () => {
    const sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789', '@#$%&*?!+='];
    const all = sets.join('');
    const pick = (chars: string) => chars[crypto.getRandomValues(new Uint32Array(1))[0]! % chars.length]!;
    const out = [...sets.map(pick), ...Array.from({ length: 10 }, () => pick(all))];
    for (let i = out.length - 1; i > 0; i--) {
        const j = crypto.getRandomValues(new Uint32Array(1))[0]! % (i + 1);
        [out[i], out[j]] = [out[j]!, out[i]!];
    }
    form.password = out.join('');
    showPassword.value = true;
};

const submit = () => {
    saving.value = true;
    const { role, ...details } = form;
    const body = { ...details, ...(props.tenant ? {} : { role }), title: form.title || null };
    const opts = {
        preserveScroll: true,
        onSuccess: () => {
            pushToast(props.user ? 'User updated' : 'User created', form.name, 'emerald');
            emit('close');
        },
        onError: (e: Record<string, string>) => {
            errors.value = e;
            pushToast('Could not save', Object.values(e)[0] ?? 'Check the highlighted fields', 'amber');
        },
        onFinish: () => (saving.value = false),
    };
    if (props.user) router.patch(`/configuration/users/${props.user.id}`, body as never, opts);
    else router.post('/configuration/users', body as never, opts);
};

const ico = 'pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400';
</script>

<template>
    <SlideOver
        :open="open"
        :title="user ? $t('Edit user') : $t('Create user')"
        :subtitle="user ? $t('Update the details, role and access of this team member.') : $t('Add a team member and choose what they can do.')"
        @close="emit('close')"
    >
        <form id="user-form" class="space-y-5" @submit.prevent="submit">
            <div>
                <label :class="labelCls">{{ $t('Full name') }}</label>
                <div class="relative"><UserRound :class="ico" /><input v-model="form.name" :class="inputCls" class="!pl-9" required /></div>
                <p v-if="errors.name" class="mt-1 text-xs text-rose-600">{{ errors.name }}</p>
            </div>
            <div>
                <label :class="labelCls">{{ $t('Job title') }}</label>
                <div class="relative"><BadgeCheck :class="ico" /><input v-model="form.title" :class="inputCls" class="!pl-9" :placeholder="$t('Optional')" /></div>
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label :class="labelCls">{{ $t('Email') }}</label>
                    <div class="relative"><Mail :class="ico" /><input v-model="form.email" type="email" :class="inputCls" class="!pl-9" :placeholder="$t('Optional')" /></div>
                    <p v-if="errors.email" class="mt-1 text-xs text-rose-600">{{ errors.email }}</p>
                </div>
                <div>
                    <label :class="labelCls">{{ $t('Phone') }}</label>
                    <div class="relative"><Phone :class="ico" /><input v-model="form.phone" :class="inputCls" class="!pl-9" required /></div>
                    <p v-if="errors.phone" class="mt-1 text-xs text-rose-600">{{ errors.phone }}</p>
                </div>
            </div>
            <div v-if="!tenant">
                <label :class="labelCls">{{ $t('Role') }}</label>
                <div class="relative">
                    <ShieldCheck :class="ico" />
                    <select v-model="form.role" :class="inputCls" class="!pl-9" required :disabled="!!user && user.id === selfId">
                        <option v-for="r in roles" :key="r.name" :value="r.name">{{ $tr(r.name) }}</option>
                    </select>
                </div>
                <p v-if="errors.role" class="mt-1 text-xs text-rose-600">{{ $tr(errors.role) }}</p>
                <p v-else-if="roles.find((r) => r.name === form.role)?.desc" class="mt-1 text-xs text-slate-400">{{ $tr(roles.find((r) => r.name === form.role)?.desc) }}</p>
            </div>
            <div>
                <label :class="labelCls">{{ user ? $t('New password') : $t('Password') }}</label>
                <div class="flex gap-2">
                    <div class="relative flex-1"><KeyRound :class="ico" /><input v-model="form.password" :type="showPassword ? 'text' : 'password'" minlength="12" :required="!user" autocomplete="new-password" :class="inputCls" class="!pl-9" :placeholder="user ? $t('Leave empty to keep the current one') : ''" /></div>
                    <button type="button" class="inline-flex h-10 shrink-0 items-center gap-1.5 rounded-xl bg-slate-100 px-3 text-[12.5px] font-medium text-slate-700 transition hover:bg-slate-200" @click="generate"><Wand2 class="h-4 w-4" />{{ $t('Generate') }}</button>
                </div>
                <p class="mt-1 text-[11px] text-slate-400">{{ $t('At least 12 characters, with upper and lower case letters, a number and a symbol.') }}</p>
                <p v-if="user" class="mt-1 text-[11px] text-slate-400">{{ $t('A new password is sent to them by SMS, and they choose their own when they sign in.') }}</p>
                <p v-if="errors.password" class="mt-1 text-xs text-rose-600">{{ errors.password }}</p>
            </div>
            <label class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 p-3.5">
                <span><span class="block text-[13px] font-medium text-slate-900">{{ $t('Active account') }}</span><span class="block text-[12px] text-slate-500">{{ $t('Inactive users cannot sign in.') }}</span></span>
                <input v-model="form.active" type="checkbox" class="h-4 w-4 accent-bf-accent" :disabled="!!user && user.id === selfId" />
            </label>
            <p v-if="errors.active" class="text-xs text-rose-600">{{ errors.active }}</p>
            <label v-if="!tenant && form.role === 'Administrator'" class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 p-3.5">
                <span><span class="block text-[13px] font-medium text-slate-900">{{ $t('SMS alerts') }}</span><span class="block text-[12px] text-slate-500">{{ $t('Texted when a payment is received or a subscription is created.') }}</span></span>
                <Checkbox v-model="form.smsAlerts" class="data-[state=checked]:border-bf-accent data-[state=checked]:bg-bf-accent" />
            </label>
        </form>
        <template #footer>
            <button type="submit" form="user-form" :disabled="saving" :class="btnPrimary" class="w-full !rounded-xl disabled:opacity-45">
                <LoaderCircle v-if="saving" class="h-4 w-4 animate-spin" />
                {{ user ? $t('Save changes') : $t('Create user') }}
            </button>
        </template>
    </SlideOver>
</template>
