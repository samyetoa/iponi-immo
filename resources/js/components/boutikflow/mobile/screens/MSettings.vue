<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import {
    BellRing,
    Building2,
    Calendar,
    Coins,
    Fingerprint,
    Globe,
    Mail,
    MessageSquare,
    Moon,
    Percent,
    Smartphone,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import type { Component } from 'vue';
import MPage from '../MPage.vue';
import { vibrate } from '../nav';
import { useAppearance } from '@/composables/useAppearance';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';
import { firstError, useServerPage } from '../serverData';

// Desktop "General settings" (company, billing, notifications) for managers; notifications and preferences for tenants.
const page = usePage<{ role: 'manager' | 'tenant' }>();
const tenant = computed(() => page.props.role === 'tenant');
const { pushToast } = useBoutikFlowStore();

// Manager settings come from, and are saved to, the same database settings as the desktop page.
type Provider = { driver: string; sender: string; enabled: boolean; monthlyLimit: number };
type Recent = { id: number; channel: string; recipient: string; subject: string | null; status: string; at: string };
type ServerSettings = {
    appSettings: {
        app: { company: string; currency: string; grace: number; penalty: number; commission: number; timezone: string; dateFormat: string };
        notifications: { emailReminders: boolean; smsReminders: boolean; remindEveryDays: number };
        pdf: { templates: Record<string, string>; paper: string; orientation: string; accent: string; showLogo: boolean; showSignature: boolean; footer: string | null; invoicePrefix: string; receiptPrefix: string };
        providers: { sms: Provider; email: Provider };
    };
    usage: { sms: { thisMonth: number; total: number }; email: { thisMonth: number; total: number }; recent: Recent[] };
};
const server = tenant.value
    ? null
    : useServerPage<ServerSettings>('/configuration/general', 'manager/Settings', ['appSettings', 'usage']);
const company = reactive({
    company: '',
    currency: 'FCFA',
    grace: 5,
    penalty: 2,
    commission: 0,
    timezone: 'UTC',
    dateFormat: 'DD/MM/YYYY',
});
const notif = reactive({ emailReminders: true, smsReminders: false, remindEveryDays: 3 });
const pdf = reactive({
    templates: { invoice: 'classic', receipt: 'classic', report: 'classic', occupancy: 'classic', collection: 'classic', subscription: 'classic' } as Record<string, string>,
    paper: 'A4',
    orientation: 'portrait',
    accent: '#0071E3',
    showLogo: true,
    showSignature: true,
    footer: '',
    invoicePrefix: 'INV',
    receiptPrefix: 'REC',
});
const prov = reactive<{ sms: Provider; email: Provider }>({
    sms: { driver: 'log', sender: '', enabled: false, monthlyLimit: 0 },
    email: { driver: 'resend', sender: '', enabled: false, monthlyLimit: 0 },
});
if (server)
    watch(
        () => server.data.value,
        (d) => {
            if (!d) return;
            Object.assign(company, d.appSettings.app);
            Object.assign(notif, d.appSettings.notifications);
            Object.assign(pdf, d.appSettings.pdf, {
                templates: { ...d.appSettings.pdf.templates },
                footer: d.appSettings.pdf.footer ?? '',
            });
            Object.assign(prov.sms, d.appSettings.providers.sms);
            Object.assign(prov.email, d.appSettings.providers.email);
        },
    );
const sw = reactive({
    push: true,
    email: true,
    remind: true,
    sms: false,
    bio: true,
});
type Sw = { k: keyof typeof sw; l: string; d: string; i: Component; c: string };
const NOTIFS = computed<Sw[]>(() => [
    {
        k: 'push',
        l: 'Push notifications',
        d: tenant.value
            ? 'New invoices, receipts and replies'
            : 'Payments, overdue rent and issues',
        i: BellRing,
        c: '#ef4444',
    },
    {
        k: 'email',
        l: 'Email digests',
        d: 'A weekly summary in your inbox',
        i: Mail,
        c: '#0071e3',
    },
    {
        k: 'remind',
        l: tenant.value
            ? 'Rent due reminders'
            : 'Email reminders before due date',
        d: tenant.value
            ? 'A reminder a few days before rent is due'
            : 'Sent to tenants automatically',
        i: Calendar,
        c: '#f59e0b',
    },
    {
        k: 'sms',
        l: 'SMS alerts',
        d: 'Text messages for urgent items',
        i: MessageSquare,
        c: '#8b5cf6',
    },
]);
const { resolvedAppearance, updateAppearance } = useAppearance();
const isDark = computed(() => resolvedAppearance.value === 'dark');
const toggleDark = () => {
    vibrate(6);
    updateAppearance(isDark.value ? 'light' : 'dark');
};
const isOn = (k: keyof typeof sw) =>
    tenant.value
        ? sw[k]
        : k === 'remind'
          ? notif.emailReminders
          : k === 'sms'
            ? notif.smsReminders
            : sw[k];
const flip = (k: keyof typeof sw) => {
    vibrate(6);
    if (!tenant.value && k === 'remind')
        notif.emailReminders = !notif.emailReminders;
    else if (!tenant.value && k === 'sms')
        notif.smsReminders = !notif.smsReminders;
    else sw[k] = !sw[k];
};
const saving = ref(false);
const patchSection = (section: string, data: Record<string, unknown>) =>
    new Promise<boolean>((done) =>
        router.patch('/configuration/general', { section, ...data } as never, {
            preserveScroll: true,
            onError: (e) => {
                pushToast('Could not save', firstError(e), 'amber');
                done(false);
            },
            onSuccess: () => done(true),
        }),
    );
const save = async () => {
    vibrate(8);
    if (tenant.value) return pushToast('Settings saved', undefined, 'emerald');
    saving.value = true;
    const ok =
        (await patchSection('app', { ...company })) &&
        (await patchSection('notifications', { ...notif })) &&
        (await patchSection('providers', {
            sms: { ...prov.sms },
            email: { ...prov.email },
        })) &&
        (await patchSection('pdf', { ...pdf, templates: { ...pdf.templates } }));
    saving.value = false;
    if (ok) {
        pushToast('Settings saved', undefined, 'emerald');
        void server?.reload();
    }
};


const card =
    'overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
const h =
    'px-5 pb-1.5 text-[12.5px] font-semibold tracking-wide text-[#737373] uppercase';
const field =
    'h-12 w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none transition-colors focus:bg-[#e1e3e8]';
const label = 'mb-1.5 block text-[13px] font-medium text-[#44474e]';
</script>

<template>
    <MPage :title="$t('Settings')">
        <div class="flex flex-col gap-5 px-4 pb-6">
            <!-- Company & billing (manager) -->
            <section v-if="!tenant">
                <h3 :class="h">{{ $t('Company & billing') }}</h3>
                <div :class="card" class="space-y-4 p-4">
                    <div>
                        <label :class="label" for="st-co"
                            ><Building2
                                :size="14"
                                class="-mt-0.5 mr-1 inline text-[#737373]"
                            />{{ $t('Company name') }}</label
                        ><input
                            id="st-co"
                            v-model="company.company"
                            :class="field"
                        />
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label :class="label" for="st-cur"
                                ><Coins
                                    :size="14"
                                    class="-mt-0.5 mr-1 inline text-[#737373]"
                                />{{ $t('Currency') }}</label
                            ><select
                                id="st-cur"
                                v-model="company.currency"
                                :class="field"
                                class="px-3"
                            >
                                <option value="FCFA">FCFA</option>
                                <option value="USD">USD</option>
                                <option value="EUR">EUR</option>
                            </select>
                        </div>
                        <div>
                            <label :class="label" for="st-gr">{{
                                $t('Grace days')
                            }}</label
                            ><input
                                id="st-gr"
                                v-model.number="company.grace"
                                type="number"
                                inputmode="numeric"
                                min="0"
                                :class="field"
                                class="px-3"
                            />
                        </div>
                        <div>
                            <label :class="label" for="st-pe"
                                ><Percent
                                    :size="14"
                                    class="-mt-0.5 mr-1 inline text-[#737373]"
                                />{{ $t('Late fee') }}</label
                            ><input
                                id="st-pe"
                                v-model.number="company.penalty"
                                type="number"
                                inputmode="decimal"
                                min="0"
                                :class="field"
                                class="px-3"
                            />
                        </div>
                    </div>
                </div>
            </section>

            <!-- Reminder cadence & commission (manager) -->
            <section v-if="!tenant">
                <h3 :class="h">{{ $t('Reminders & commission') }}</h3>
                <div :class="card" class="grid grid-cols-2 gap-3 p-4">
                    <div>
                        <label :class="label" for="st-ev">{{ $t('Remind every (days)') }}</label>
                        <input id="st-ev" v-model.number="notif.remindEveryDays" type="number" inputmode="numeric" min="1" max="90" :class="field" class="px-3" />
                    </div>
                    <div>
                        <label :class="label" for="st-cm">{{ $t('Commission %') }}</label>
                        <input id="st-cm" v-model.number="company.commission" type="number" inputmode="decimal" min="0" max="100" :class="field" class="px-3" />
                    </div>
                </div>
            </section>

            <!-- Messaging providers (manager) -->
            <section v-if="!tenant">
                <h3 :class="h">{{ $t('Messaging providers') }}</h3>
                <div :class="card" class="space-y-5 p-4">
                    <div v-for="c in ([['sms', 'SMS', 'Sender ID'], ['email', 'Email', 'From address']] as const)" :key="c[0]" class="space-y-3">
                        <div class="flex items-center justify-between">
                            <p class="text-[15px] font-semibold">{{ c[1] }}</p>
                            <button class="text-[13px] font-medium" :class="prov[c[0]].enabled ? 'text-[#16a34a]' : 'text-[#737373]'" @click="prov[c[0]].enabled = !prov[c[0]].enabled">
                                {{ prov[c[0]].enabled ? $t('Enabled') : $t('Disabled') }}
                            </button>
                        </div>
                        <select v-model="prov[c[0]].driver" :class="field" class="px-3">
                            <template v-if="c[0] === 'sms'">
                                <option value="log">Log only</option>
                                <option value="twilio">Twilio</option>
                                <option value="orange">Orange SMS</option>
                                <option value="mtn">MTN SMS</option>
                                <option value="africastalking">Africa's Talking</option>
                            </template>
                            <option v-else value="resend">Resend</option>
                        </select>
                        <input v-model="prov[c[0]].sender" :placeholder="$t(c[2])" :class="field" class="px-3" />
                        <div>
                            <label :class="label">{{ $t('Monthly limit') }}</label>
                            <input v-model.number="prov[c[0]].monthlyLimit" type="number" inputmode="numeric" min="0" :class="field" class="px-3" />
                        </div>
                        <p v-if="server?.data.value" class="text-[12.5px] text-[#737373]">
                            {{ server.data.value.usage[c[0]].thisMonth }} {{ $t('sent this month') }} · {{ server.data.value.usage[c[0]].total }} {{ $t('total') }}
                        </p>
                    </div>
                </div>
            </section>

            <!-- PDF documents (manager) -->
            <section v-if="!tenant">
                <h3 :class="h">{{ $t('PDF documents') }}</h3>
                <div :class="card" class="space-y-3 p-4">
                    <div v-for="d in (['invoice', 'receipt', 'subscription', 'collection', 'occupancy', 'report'] as const)" :key="d" class="flex items-center gap-3">
                        <span class="flex-1 text-[15px] capitalize">{{ $t(d) }}</span>
                        <select v-model="pdf.templates[d]" :class="field" class="!w-36 px-3">
                            <option value="classic">Classic</option>
                            <option value="modern">Modern</option>
                            <option value="minimal">Minimal</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <select v-model="pdf.paper" :class="field" class="px-3"><option>A4</option><option>A5</option><option>Letter</option></select>
                        <select v-model="pdf.orientation" :class="field" class="px-3"><option value="portrait">{{ $t('Portrait') }}</option><option value="landscape">{{ $t('Landscape') }}</option></select>
                        <input v-model="pdf.invoicePrefix" :class="field" class="px-3" :placeholder="$t('Invoice prefix')" />
                        <input v-model="pdf.receiptPrefix" :class="field" class="px-3" :placeholder="$t('Receipt prefix')" />
                    </div>
                    <input v-model="pdf.accent" type="color" class="h-12 w-full rounded-xl bg-[#e9eaee] p-1" />
                    <input v-model="pdf.footer" maxlength="200" :class="field" class="px-3" :placeholder="$t('Footer text')" />
                    <label class="flex items-center gap-3 text-[15px]"><input v-model="pdf.showLogo" type="checkbox" class="size-5" />{{ $t('Show logo') }}</label>
                    <label class="flex items-center gap-3 text-[15px]"><input v-model="pdf.showSignature" type="checkbox" class="size-5" />{{ $t('Show signature') }}</label>
                </div>
            </section>

            <!-- Message log (manager) -->
            <section v-if="!tenant && server?.data.value?.usage.recent.length">
                <h3 :class="h">{{ $t('Message log') }}</h3>
                <div :class="card" class="divide-y divide-[#f0f0f2]">
                    <div v-for="m in server.data.value.usage.recent.slice(0, 10)" :key="m.id" class="px-4 py-2.5">
                        <p class="truncate text-[14.5px] font-medium">{{ m.recipient }}</p>
                        <p class="truncate text-[12.5px] text-[#737373]">{{ m.channel }} · {{ m.status }} · {{ m.subject ?? '' }}</p>
                    </div>
                </div>
            </section>

            <!-- Notifications -->
            <section>
                <h3 :class="h">{{ $t('Notifications') }}</h3>
                <div :class="card">
                    <button
                        v-for="(s, i) in NOTIFS"
                        :key="s.k"
                        class="m-ripple relative flex min-h-16 w-full items-center gap-3.5 px-4 py-2.5 text-left active:bg-black/[.03]"
                        role="switch"
                        :aria-checked="isOn(s.k)"
                        @click="flip(s.k)"
                    >
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl"
                            :style="{ background: s.c + '1f', color: s.c }"
                            ><component :is="s.i" :size="21"
                        /></span>
                        <span class="min-w-0 flex-1"
                            ><span class="block text-[15.5px] font-medium">{{
                                $t(s.l)
                            }}</span
                            ><span
                                class="block text-[12.5px] leading-4 text-[#737373]"
                                >{{ $t(s.d) }}</span
                            ></span
                        >
                        <span
                            class="relative h-8 w-[52px] shrink-0 rounded-full border-2 transition-colors duration-200"
                            :class="
                                isOn(s.k)
                                    ? 'border-[#0071e3] bg-[#0071e3]'
                                    : 'border-[#737373] bg-[#f5f5f5]'
                            "
                        >
                            <i
                                class="absolute top-1/2 -translate-y-1/2 rounded-full transition-all duration-200"
                                :class="
                                    isOn(s.k)
                                        ? 'left-[22px] size-6 bg-white'
                                        : 'left-1 size-4 bg-[#737373]'
                                "
                            />
                        </span>
                        <i
                            v-if="i < NOTIFS.length - 1"
                            class="absolute right-0 bottom-0 left-[70px] h-px bg-[#f0f0f2]"
                        />
                    </button>
                </div>
            </section>

            <!-- Security -->
            <section>
                <h3 :class="h">{{ $t('Security') }}</h3>
                <div :class="card">
                    <button
                        class="m-ripple flex min-h-16 w-full items-center gap-3.5 px-4 py-2.5 text-left active:bg-black/[.03]"
                        role="switch"
                        :aria-checked="sw.bio"
                        @click="flip('bio')"
                    >
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl bg-[#16a34a]/12 text-[#16a34a]"
                            ><Fingerprint :size="21"
                        /></span>
                        <span class="min-w-0 flex-1"
                            ><span class="block text-[15.5px] font-medium">{{
                                $t('Face ID / fingerprint')
                            }}</span
                            ><span
                                class="block text-[12.5px] leading-4 text-[#737373]"
                                >{{
                                    $t(
                                        'Unlock the app without typing your password',
                                    )
                                }}</span
                            ></span
                        >
                        <span
                            class="relative h-8 w-[52px] shrink-0 rounded-full border-2 transition-colors duration-200"
                            :class="
                                sw.bio
                                    ? 'border-[#0071e3] bg-[#0071e3]'
                                    : 'border-[#737373] bg-[#f5f5f5]'
                            "
                        >
                            <i
                                class="absolute top-1/2 -translate-y-1/2 rounded-full transition-all duration-200"
                                :class="
                                    sw.bio
                                        ? 'left-[22px] size-6 bg-white'
                                        : 'left-1 size-4 bg-[#737373]'
                                "
                            />
                        </span>
                    </button>
                </div>
            </section>

            <!-- Preferences -->
            <section>
                <h3 :class="h">{{ $t('Preferences') }}</h3>
                <div :class="card" class="divide-y divide-[#f0f0f2]">
                    <button
                        class="m-ripple flex min-h-14 w-full items-center gap-3.5 px-4 text-left"
                        role="switch"
                        :aria-checked="isDark"
                        @click="toggleDark"
                    >
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl bg-[#6366f1]/12 text-[#6366f1]"
                            ><Moon :size="21"
                        /></span>
                        <span class="flex-1 text-[15.5px] font-medium">{{
                            $t('Dark mode')
                        }}</span>
                        <span
                            class="relative h-8 w-[52px] shrink-0 rounded-full border-2 transition-colors duration-200"
                            :class="
                                isDark
                                    ? 'border-[#0071e3] bg-[#0071e3]'
                                    : 'border-[#737373] bg-[#f5f5f5]'
                            "
                        >
                            <i
                                class="absolute top-1/2 -translate-y-1/2 rounded-full transition-all duration-200"
                                :class="
                                    isDark
                                        ? 'left-[22px] size-6 bg-white'
                                        : 'left-1 size-4 bg-[#737373]'
                                "
                            />
                        </span>
                    </button>
                    <div class="flex min-h-14 items-center gap-3.5 px-4">
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl bg-[#0071e3]/10 text-[#0071e3]"
                            ><Globe :size="21" /></span
                        ><span class="flex-1 text-[15.5px] font-medium">{{
                            $t('Language')
                        }}</span
                        ><span class="text-[14px] text-[#737373]">{{
                            $t('English')
                        }}</span>
                    </div>
                    <div class="flex min-h-14 items-center gap-3.5 px-4">
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl bg-[#f59e0b]/12 text-[#f59e0b]"
                            ><Coins :size="21" /></span
                        ><span class="flex-1 text-[15.5px] font-medium">{{
                            $t('Currency')
                        }}</span
                        ><span class="text-[14px] text-[#737373]">{{
                            company.currency
                        }}</span>
                    </div>
                    <div class="flex min-h-14 items-center gap-3.5 px-4">
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl bg-[#737373]/12 text-[#737373]"
                            ><Smartphone :size="21" /></span
                        ><span class="flex-1 text-[15.5px] font-medium">{{
                            $t('App version')
                        }}</span
                        ><span class="text-[14px] text-[#737373]"
                            >BoutikFlow 1.0</span
                        >
                    </div>
                </div>
            </section>

            <button
                class="m-ripple h-12 w-full rounded-2xl bg-[#0071e3] text-[15px] font-semibold text-white active:bg-[#0062c4]"
                :disabled="saving"
                @click="save"
            >
                {{ saving ? $t('Saving…') : $t('Save settings') }}
            </button>
        </div>
    </MPage>
</template>
