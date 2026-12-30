<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    Bell, Building2, Calendar, Check, ChevronRight, Clock, Coins, FileText, Gauge, Globe, Hash, KeyRound, Mail,
    MessageSquare, Palette, Percent, Plug, Repeat, Save, Send, Type,
} from '@lucide/vue';
import type { ApexOptions } from 'apexcharts';
import { computed, reactive, ref } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import PaginationComponent from './PaginationComponent.vue';
import PdfPreview from './PdfPreview.vue';
import { Checkbox } from '@/components/ui/checkbox';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import { C, baseOptions, compact, monthLabel } from './chartTheme';
import { btnGhost, btnPrimary, card, inputCls } from './shared';
import { useBoutikFlowStore } from './useBoutikFlowStore';

type Provider = { driver: string; sender: string; enabled: boolean; monthlyLimit: number };
type Recent = { id: number; channel: string; recipient: string; subject: string | null; status: 'sent' | 'failed' | 'blocked'; error: string | null; at: string };
type Channel = { series: number[]; failed: number[]; blocked: number[]; thisMonth: number; total: number; totalFailed: number };
const props = defineProps<{
    appSettings: {
        app: { company: string; currency: string; grace: number; penalty: number; commission: number; timezone: string; dateFormat: string };
        notifications: { emailReminders: boolean; smsReminders: boolean; remindEveryDays: number };
        pdf: { templates: { invoice: string; receipt: string; report: string; occupancy: string; collection: string; subscription: string; commission: string }; paper: string; orientation: string; accent: string; showLogo: boolean; showSignature: boolean; footer: string | null; invoicePrefix: string; receiptPrefix: string };
        providers: { sms: Provider; email: Provider };
    };
    usage: { months: string[]; sms: Channel; email: Channel; recent: Recent[] };
    samples: Record<string, any>;
}>();

const { pushToast } = useBoutikFlowStore();

const sections = [
    { id: 'general', label: 'General', icon: Building2 },
    { id: 'providers', label: 'Providers', icon: Plug },
    { id: 'notifications', label: 'Notifications', icon: Bell },
    { id: 'messages', label: 'Message log', icon: Send },
    { id: 'pdf', label: 'PDF templates', icon: FileText },
    { id: 'appearance', label: 'Appearance & language', icon: Palette },
] as const;
const active = ref<(typeof sections)[number]['id']>('general');

// Message log: filters and pages are client-side over the latest messages the server sends.
const logChannel = ref('');
const logStatus = ref('');
const logPage = ref(1);
const LOG_PER_PAGE = 8;
const logRows = computed(() => props.usage.recent.filter((m) => (!logChannel.value || m.channel === logChannel.value) && (!logStatus.value || m.status === logStatus.value)));
const logPages = computed(() => Math.max(1, Math.ceil(logRows.value.length / LOG_PER_PAGE)));
const logShown = computed(() => logRows.value.slice((logPage.value - 1) * LOG_PER_PAGE, logPage.value * LOG_PER_PAGE));
const statusCls = (st: string) => (st === 'sent' ? 'bg-emerald-50 text-emerald-700' : st === 'blocked' ? 'bg-amber-50 text-amber-700' : 'bg-rose-50 text-rose-700');

// Local, editable copies of each saved section
const app = reactive({ ...props.appSettings.app });
const notif = reactive({ ...props.appSettings.notifications });
const pdf = reactive({
    ...props.appSettings.pdf,
    templates: { ...props.appSettings.pdf.templates },
    footer: props.appSettings.pdf.footer ?? '',
});
const DOCS = [
    { id: 'invoice', label: 'Invoices', hint: 'Sent to tenants when rent is billed', prefix: () => pdf.invoicePrefix },
    { id: 'receipt', label: 'Payment receipts', hint: 'Issued when a payment is recorded', prefix: () => pdf.receiptPrefix },
    { id: 'subscription', label: 'Subscription terms', hint: 'Terms the tenant signs when renting a shop', prefix: () => '' },
    { id: 'commission', label: 'Commission invoices', hint: 'Issued to the beneficiary when a commission is paid', prefix: () => 'COM' },
    { id: 'collection', label: 'Collections', hint: 'Money collected by each collector, per period', prefix: () => '' },
    { id: 'occupancy', label: 'Shop occupancy', hint: 'Shops let and available in each zone', prefix: () => '' },
    { id: 'report', label: 'Reports', hint: 'Collection, ageing and statements', prefix: () => '' },
] as const;
// Which "Page & branding" fields apply to each document
const DOC_FIELDS: Record<string, { prefix?: 'invoicePrefix' | 'receiptPrefix'; signature: boolean }> = {
    invoice: { prefix: 'invoicePrefix', signature: false },
    receipt: { prefix: 'receiptPrefix', signature: false },
    subscription: { signature: true },
    commission: { signature: true },
    occupancy: { signature: true },
    collection: { signature: true },
    report: { signature: false },
};
const TEMPLATES = [
    { id: 'classic', label: 'Classic', hint: 'Ruled header, traditional layout' },
    { id: 'modern', label: 'Modern', hint: 'Coloured banner, striped rows' },
    { id: 'minimal', label: 'Minimal', hint: 'Clean lines, lots of space' },
] as const;
const docTab = ref<(typeof DOCS)[number]['id']>('invoice');
const prov = reactive({
    sms: { ...props.appSettings.providers.sms },
    email: { ...props.appSettings.providers.email },
});

const saving = ref(false);
const save = (section: string, data: Record<string, unknown>) => {
    saving.value = true;
    router.patch('/configuration/general', { section, ...data } as never, {
        preserveScroll: true,
        onSuccess: () => {
            pushToast('Settings saved', undefined, 'emerald');
        },
        onError: (e) => pushToast('Could not save', Object.values(e)[0] ?? 'Check the highlighted fields', 'amber'),
        onFinish: () => (saving.value = false),
    });
};

const SMS_DRIVERS = [['log', 'Log only (development)'], ['telnyx', 'Telnyx'], ['twilio', 'Twilio'], ['orange', 'Orange SMS'], ['mtn', 'MTN SMS'], ['africastalking', "Africa's Talking"]];
const EMAIL_DRIVERS = [['resend', 'Resend']];

const channels = computed(() => [
    { key: 'sms' as const, title: 'SMS', icon: MessageSquare, color: C.accent, drivers: SMS_DRIVERS, senderLabel: 'Sender ID', usage: props.usage.sms, p: prov.sms },
    { key: 'email' as const, title: 'Email', icon: Mail, color: C.indigo, drivers: EMAIL_DRIVERS, senderLabel: 'From address', usage: props.usage.email, p: prov.email },
]);
const usedPct = (used: number, limit: number) => (limit ? Math.min(100, Math.round((used / limit) * 100)) : 0);

const sparkOptions = (color: string): ApexOptions =>
    baseOptions({
        chart: { type: 'bar', height: 130, stacked: true, sparkline: { enabled: false } },
        colors: [color, C.red, C.orange],
        plotOptions: { bar: { borderRadius: 3, columnWidth: '55%', borderRadiusApplication: 'end' } },
        legend: { show: false },
        grid: { show: false, padding: { left: 4, right: 4, top: 0, bottom: 0 } },
        xaxis: { categories: props.usage.months.map(monthLabel), axisBorder: { show: false }, axisTicks: { show: false }, labels: { style: { fontSize: '10px' } } },
        yaxis: { show: false },
        tooltip: { shared: true, intersect: false, y: { formatter: (v: number) => String(v) } },
    });

const lbl = 'mb-1 block text-[12px] font-medium text-slate-600';
const ico = 'pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400';
const railH = 'text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase';

// Reset a section back to what is saved on the server
const reset = () => {
    if (active.value === 'general') Object.assign(app, props.appSettings.app);
    else if (active.value === 'notifications') Object.assign(notif, props.appSettings.notifications);
    else if (active.value === 'pdf') Object.assign(pdf, props.appSettings.pdf, { templates: { ...props.appSettings.pdf.templates }, footer: props.appSettings.pdf.footer ?? '' });
    else if (active.value === 'providers')
        (['sms', 'email'] as const).forEach((k) => Object.assign(prov[k], props.appSettings.providers[k]));
};
const saveActive = () => {
    if (active.value === 'general') save('app', app);
    else if (active.value === 'notifications') save('notifications', notif);
    else if (active.value === 'pdf') save('pdf', pdf);
    else if (active.value === 'providers') save('providers', { sms: prov.sms, email: prov.email });
};
const hasFooter = computed(() => active.value !== 'appearance');
const docMeta = computed(() => DOCS.find((d) => d.id === docTab.value)!);
</script>

<template>
    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav :aria-label="$t('Breadcrumb')" class="flex min-w-0 items-center gap-2 text-[15px]">
                <span class="text-slate-500">{{ $t('Configuration') }}</span>
                <ChevronRight class="h-4 w-4 shrink-0 text-slate-300" />
                <span class="font-semibold text-slate-900">{{ $t('Settings') }}</span>
            </nav>
            <div v-if="hasFooter" class="flex flex-wrap items-center gap-2">
                <button type="button" :class="btnGhost" class="!rounded-xl" @click="reset">{{ $t('Reset') }}</button>
                <button type="button" :class="btnPrimary" class="!rounded-xl" :disabled="saving" @click="saveActive"><Save class="h-4 w-4" />{{ $t('Save changes') }}</button>
            </div>
        </div>

        <!-- Identity hero -->
        <section class="flex flex-wrap items-center gap-5 pt-1">
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-[24px] leading-tight font-semibold tracking-[-0.02em] text-slate-900">{{ app.company }}</h1>
                    <span class="inline-flex h-6 items-center gap-1.5 rounded-full bg-slate-100 px-2.5 text-[12px] font-medium text-slate-700"><i class="h-1.5 w-1.5 rounded-full bg-bf-accent" />{{ app.currency }}</span>
                    <span class="inline-flex h-6 items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 text-[12px] font-medium text-emerald-700"><i class="h-1.5 w-1.5 rounded-full bg-emerald-500" />{{ $t('Workspace') }}</span>
                </div>
                <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-slate-500">
                    <span class="font-medium text-slate-700">{{ app.timezone }}</span>
                    <span>{{ app.dateFormat }}</span>
                    <span>{{ $t('Late fee :a% after :b days', { a: String(app.penalty), b: String(app.grace) }) }}</span>
                </p>
            </div>
        </section>

        <!-- Key facts strip -->
        <dl class="grid grid-cols-2 border-y border-slate-200/70 lg:grid-cols-4">
            <div class="py-4 pr-6">
                <dt class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase">{{ $t('SMS · this month') }}</dt>
                <dd class="mt-1.5 text-[22px] leading-none font-semibold text-bf-accent tabular-nums">{{ usage.sms.thisMonth }}<span class="ml-1.5 text-[12px] font-normal text-slate-400">/ {{ compact(prov.sms.monthlyLimit) }}</span></dd>
            </div>
            <div class="border-l border-slate-200/70 px-6 py-4">
                <dt class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase">{{ $t('Emails · this month') }}</dt>
                <dd class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums">{{ usage.email.thisMonth }}<span class="ml-1.5 text-[12px] font-normal text-slate-400">/ {{ compact(prov.email.monthlyLimit) }}</span></dd>
            </div>
            <div class="border-t border-slate-200/70 py-4 pr-6 lg:border-t-0 lg:border-l lg:px-6">
                <dt class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase">{{ $t('Reminder every') }}</dt>
                <dd class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums">{{ notif.remindEveryDays }}<span class="ml-1.5 text-[12px] font-normal text-slate-400">{{ $t('days') }}</span></dd>
            </div>
            <div class="border-t border-l border-slate-200/70 px-6 py-4 lg:border-t-0">
                <dt class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase">{{ $t('Documents') }}</dt>
                <dd class="mt-1.5 text-[15px] leading-[22px] font-semibold text-slate-900">{{ pdf.paper }} · {{ $t(pdf.orientation) }}</dd>
            </div>
        </dl>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_310px]">
            <!-- LEFT: tabbed card -->
            <section :class="card" class="min-w-0 self-start overflow-hidden">
                <div role="tablist" class="flex items-center gap-1 overflow-x-auto border-b border-slate-100 px-3.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    <button v-for="s in sections" :key="s.id" role="tab" class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition" :class="active === s.id ? 'text-slate-900' : 'text-slate-500 hover:text-slate-800'" @click="active = s.id">
                        {{ $t(s.label) }}
                        <span v-if="active === s.id" class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent" />
                    </button>
                </div>

                <!-- General -->
                <form v-if="active === 'general'" class="p-6" @submit.prevent="saveActive">
                    <div class="mb-5"><h2 class="text-[15px] font-semibold text-slate-900">{{ $t('Company & billing') }}</h2><p class="mt-0.5 text-[12.5px] text-slate-500">{{ $t('Company details and billing rules.') }}</p></div>
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <div class="sm:col-span-2"><label :class="lbl">{{ $t('Company name') }}</label><div class="relative"><Building2 :class="ico" /><input v-model="app.company" required :class="inputCls" class="!pl-9" /></div></div>
                        <div><label :class="lbl">{{ $t('Currency') }}</label><div class="relative"><Coins :class="ico" /><select v-model="app.currency" :class="inputCls" class="!pl-9"><option>FCFA</option><option>USD</option><option>EUR</option></select></div></div>
                        <div><label :class="lbl">{{ $t('Time zone') }}</label><div class="relative"><Globe :class="ico" /><input v-model="app.timezone" :class="inputCls" class="!pl-9" placeholder="Africa/Douala" /></div></div>
                        <div><label :class="lbl">{{ $t('Grace days') }}</label><div class="relative"><Clock :class="ico" /><input v-model.number="app.grace" type="number" min="0" max="60" :class="inputCls" class="!pl-9" /></div></div>
                        <div><label :class="lbl">{{ $t('Late fee %') }}</label><div class="relative"><Percent :class="ico" /><input v-model.number="app.penalty" type="number" min="0" max="100" step="0.1" :class="inputCls" class="!pl-9" /></div></div>
                        <div class="sm:col-span-2"><label :class="lbl">{{ $t('Date format') }}</label><div class="relative"><Calendar :class="ico" /><select v-model="app.dateFormat" :class="inputCls" class="!pl-9"><option>DD/MM/YYYY</option><option>MM/DD/YYYY</option><option>YYYY-MM-DD</option></select></div></div>
                    </div>
                </form>

                <!-- Providers -->
                <div v-else-if="active === 'providers'" class="divide-y divide-slate-100">
                    <form v-for="c in channels" :key="c.key" class="p-6" @submit.prevent="saveActive">
                        <div class="mb-5 flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <span class="grid h-9 w-9 place-items-center rounded-full" :style="{ background: c.color + '1a', color: c.color }"><component :is="c.icon" class="h-4 w-4" /></span>
                                <div><h2 class="text-[15px] font-semibold text-slate-900">{{ c.title }} {{ $t('provider') }}</h2><p class="mt-0.5 text-[12.5px] text-slate-500">{{ c.p.driver === 'log' ? $t('Messages are only written to the log.') : $t('Messages are sent through :a.', { a: c.p.driver }) }}</p></div>
                            </div>
                            <div class="inline-flex items-center gap-2"><Checkbox :id="`provider-enabled-${c.key}`" v-model="c.p.enabled" class="data-[state=checked]:border-bf-accent data-[state=checked]:bg-bf-accent" /><label :for="`provider-enabled-${c.key}`" class="cursor-pointer text-[12.5px] font-medium text-slate-600 select-none">{{ $t('Enabled') }}</label></div>
                        </div>
                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            <div><label :class="lbl">{{ $t('Provider') }}</label><div class="relative"><Plug :class="ico" /><select v-model="c.p.driver" :class="inputCls" class="!pl-9"><option v-for="d in c.drivers" :key="d[0]" :value="d[0]">{{ d[1] }}</option></select></div></div>
                            <div><label :class="lbl">{{ $t(c.senderLabel) }}</label><div class="relative"><Send :class="ico" /><input v-model="c.p.sender" required :class="inputCls" class="!pl-9" /></div></div>
                            <div><label :class="lbl">{{ $t('API key') }}</label><div class="relative"><KeyRound :class="ico" /><input type="password" value="••••••••••••••••••••" disabled readonly tabindex="-1" aria-hidden="true" :class="inputCls" class="!pl-9 cursor-not-allowed opacity-60" /></div></div>
                            <div><label :class="lbl">{{ $t('Monthly limit') }}</label><div class="relative"><Gauge :class="ico" /><input v-model.number="c.p.monthlyLimit" type="number" min="0" :class="inputCls" class="!pl-9 tabular-nums" /></div></div>
                        </div>
                    </form>
                </div>

                <!-- Notifications -->
                <div v-else-if="active === 'messages'" class="p-6">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <p class="text-[12.5px] text-slate-500">{{ $t('The latest messages sent by the app, newest first.') }}</p>
                        <div class="flex gap-2">
                            <select v-model="logChannel" :class="inputCls" class="!w-auto" @change="logPage = 1"><option value="">{{ $t('All channels') }}</option><option value="sms">SMS</option><option value="email">{{ $t('Email') }}</option></select>
                            <select v-model="logStatus" :class="inputCls" class="!w-auto" @change="logPage = 1"><option value="">{{ $t('All statuses') }}</option><option value="sent">{{ $t('sent') }}</option><option value="failed">{{ $t('failed') }}</option><option value="blocked">{{ $t('blocked') }}</option></select>
                        </div>
                    </div>
                    <p v-if="!logRows.length" class="py-8 text-center text-[13px] text-slate-400">{{ $t('Nothing sent yet.') }}</p>
                    <ul v-else class="divide-y divide-slate-100">
                        <li v-for="m in logShown" :key="m.id" class="flex items-start justify-between gap-3 py-2.5 text-[13px]">
                            <div class="min-w-0">
                                <p class="truncate font-medium text-slate-800">{{ m.recipient }}</p>
                                <p class="truncate text-[12px] text-slate-500">{{ m.subject }}</p>
                                <p class="text-[11.5px] text-slate-400">{{ m.channel.toUpperCase() }} · {{ new Date(m.at).toLocaleString() }}<template v-if="m.error"> · {{ m.error }}</template></p>
                            </div>
                            <span class="shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold" :class="statusCls(m.status)">{{ $t(m.status) }}</span>
                        </li>
                    </ul>
                    <div class="-mx-6 -mb-6 mt-4">
                        <PaginationComponent :current-page="logPage" :total-pages="logPages" :total-items="logRows.length" :items-per-page="LOG_PER_PAGE" @change-page="logPage = $event" />
                    </div>
                </div>

                <form v-else-if="active === 'notifications'" class="p-6" @submit.prevent="saveActive">
                    <div class="mb-5"><h2 class="text-[15px] font-semibold text-slate-900">{{ $t('Tenant reminders') }}</h2><p class="mt-0.5 text-[12.5px] text-slate-500">{{ $t('How tenants are told about what they owe.') }}</p></div>
                    <div class="divide-y divide-slate-100 rounded-xl border border-slate-200">
                        <label class="flex items-center justify-between gap-4 p-4"><span class="flex items-center gap-3"><Mail class="h-4 w-4 text-slate-400" /><span><span class="block text-[13px] font-medium text-slate-900">{{ $t('Email reminders before due date') }}</span><span class="text-[12px] text-slate-500">{{ $t('Sent from the email provider.') }}</span></span></span><input v-model="notif.emailReminders" type="checkbox" class="h-4 w-4 accent-bf-accent" /></label>
                        <label class="flex items-center justify-between gap-4 p-4"><span class="flex items-center gap-3"><MessageSquare class="h-4 w-4 text-slate-400" /><span><span class="block text-[13px] font-medium text-slate-900">{{ $t('SMS reminders to tenants') }}</span><span class="text-[12px] text-slate-500">{{ $t('Sent from the SMS provider.') }}</span></span></span><input v-model="notif.smsReminders" type="checkbox" class="h-4 w-4 accent-bf-accent" /></label>
                    </div>
                    <div class="mt-5 max-w-xs"><label :class="lbl">{{ $t('Repeat reminder every (days)') }}</label><div class="relative"><Repeat :class="ico" /><input v-model.number="notif.remindEveryDays" type="number" min="1" max="90" :class="inputCls" class="!pl-9" /></div></div>
                </form>

                <!-- PDF templates -->
                <form v-else-if="active === 'pdf'" class="divide-y divide-slate-100" @submit.prevent="saveActive">
                    <div class="p-6">
                        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div><h2 class="text-[15px] font-semibold text-slate-900">{{ $t('Document templates') }}</h2><p class="mt-0.5 text-[12.5px] text-slate-500">{{ $t(docMeta.hint) }}</p></div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <button v-for="d in DOCS" :key="d.id" type="button" class="inline-flex h-7 items-center rounded-full px-2.5 text-[12px] font-medium transition" :class="docTab === d.id ? 'bg-bf-accent/10 text-bf-accent' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-800'" @click="docTab = d.id">{{ $t(d.label) }}</button>
                            </div>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-3">
                            <button v-for="t in TEMPLATES" :key="t.id" type="button" class="rounded-xl border p-3 text-left transition" :class="pdf.templates[docTab] === t.id ? 'border-bf-accent ring-2 ring-bf-accent/20' : 'border-slate-200 hover:border-slate-300'" @click="pdf.templates[docTab] = t.id">
                                <PdfPreview :doc="docTab" :template="t.id" :accent="pdf.accent" :logo="pdf.showLogo" :prefix="docMeta.prefix()" :company="app.company" :currency="app.currency" :sample="samples?.[docTab]" />
                                <p class="mt-3 flex items-center justify-between text-[13px] font-semibold text-slate-900">{{ $t(t.label) }}<Check v-if="pdf.templates[docTab] === t.id" class="h-4 w-4 text-bf-accent" /></p>
                                <p class="text-[11.5px] text-slate-500">{{ $t(t.hint) }}</p>
                            </button>
                        </div>
                    </div>
                    <div class="p-6">
                        <div class="mb-5"><h2 class="text-[15px] font-semibold text-slate-900">{{ $t('Page & branding') }}</h2><p class="mt-0.5 text-[12.5px] text-slate-500">{{ $t('Page and branding options for :a. Paper, orientation, colour and logo are shared by all documents.', { a: $t(docMeta.label).toLowerCase() }) }}</p></div>
                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            <div><label :class="lbl">{{ $t('Paper size') }}</label><div class="relative"><FileText :class="ico" /><select v-model="pdf.paper" :class="inputCls" class="!pl-9"><option>A4</option><option>A5</option><option>Letter</option></select></div></div>
                            <div><label :class="lbl">{{ $t('Orientation') }}</label><div class="relative"><FileText :class="ico" /><select v-model="pdf.orientation" :class="inputCls" class="!pl-9"><option value="portrait">{{ $t('Portrait') }}</option><option value="landscape">{{ $t('Landscape') }}</option></select></div></div>
                            <div v-if="DOC_FIELDS[docTab].prefix"><label :class="lbl">{{ $t(DOC_FIELDS[docTab].prefix === 'invoicePrefix' ? 'Invoice prefix' : 'Receipt prefix') }}</label><div class="relative"><Hash :class="ico" /><input v-model="pdf[DOC_FIELDS[docTab].prefix!]" required maxlength="8" :class="inputCls" class="!pl-9 uppercase" /></div></div>
                            <div><label :class="lbl">{{ $t('Accent colour') }}</label><div class="flex items-center gap-2"><input v-model="pdf.accent" type="color" class="h-10 w-12 shrink-0 cursor-pointer rounded-xl border border-slate-200 bg-white p-1" /><input v-model="pdf.accent" :class="inputCls" class="font-mono" maxlength="7" /></div></div>
                            <div><label :class="lbl">{{ $t('Footer text') }}</label><div class="relative"><Type :class="ico" /><input v-model="pdf.footer" maxlength="200" :class="inputCls" class="!pl-9" /></div></div>
                        </div>
                        <div class="mt-5 flex flex-wrap gap-6 text-[13px] text-slate-700">
                            <label class="inline-flex items-center gap-2"><input v-model="pdf.showLogo" type="checkbox" class="accent-bf-accent" />{{ $t('Show company logo') }}</label>
                            <label v-if="DOC_FIELDS[docTab].signature" class="inline-flex items-center gap-2"><input v-model="pdf.showSignature" type="checkbox" class="accent-bf-accent" />{{ $t('Show signature line') }}</label>
                        </div>
                    </div>
                </form>

                <!-- Appearance & language -->
                <div v-else class="p-6">
                    <div class="mb-5"><h2 class="text-[15px] font-semibold text-slate-900">{{ $t('Appearance & language') }}</h2><p class="mt-0.5 text-[12.5px] text-slate-500">{{ $t('Applied on this device straight away.') }}</p></div>
                    <div class="divide-y divide-slate-100 rounded-xl border border-slate-200">
                        <div class="flex flex-wrap items-center justify-between gap-4 p-4"><div><p class="text-[13px] font-medium text-slate-900">{{ $t('Appearance mode') }}</p><p class="mt-0.5 text-[12px] text-slate-500">{{ $t('Light, dark or follow the system.') }}</p></div><AppearanceTabs /></div>
                        <div class="flex flex-wrap items-center justify-between gap-4 p-4"><div><p class="text-[13px] font-medium text-slate-900">{{ $t('Language') }}</p><p class="mt-0.5 text-[12px] text-slate-500">{{ $t('English or French.') }}</p></div><LanguageSwitcher /></div>
                    </div>
                </div>

                <div v-if="hasFooter" class="flex items-center justify-between gap-3 border-t border-slate-100 px-6 py-4">
                    <p class="text-[12px] text-slate-400">{{ $t('Changes apply to the whole workspace once saved.') }}</p>
                    <div class="flex items-center gap-2">
                        <button type="button" class="h-9 rounded-xl border border-slate-200 bg-white px-4 text-[12.5px] font-medium text-slate-700 transition hover:border-slate-300" @click="reset">{{ $t('Reset') }}</button>
                        <button type="button" :class="btnPrimary" class="!rounded-xl" :disabled="saving" @click="saveActive">{{ $t('Save changes') }}</button>
                    </div>
                </div>
            </section>

            <!-- RIGHT: rail -->
            <aside class="min-w-0 divide-y divide-slate-200/70 lg:sticky lg:top-0 lg:self-start">
                <section v-if="active === 'pdf'" class="pb-5">
                    <div class="mb-3 flex items-baseline justify-between gap-2"><h2 :class="railH">{{ $t('Preview') }}</h2><span class="text-[12.5px] font-semibold text-bf-accent">{{ $t(docMeta.label) }}</span></div>
                    <PdfPreview :doc="docTab" :template="pdf.templates[docTab] as 'classic' | 'modern' | 'minimal'" :accent="pdf.accent" :landscape="pdf.orientation === 'landscape'" :logo="pdf.showLogo" :signature="pdf.showSignature && DOC_FIELDS[docTab].signature" :footer="pdf.footer" :paper="pdf.paper" :prefix="docMeta.prefix()" :company="app.company" :currency="app.currency" :sample="samples?.[docTab]" />
                </section>

                <section v-for="c in channels" :key="c.key" class="py-5 first:pt-0">
                    <div class="mb-2 flex items-baseline justify-between gap-2">
                        <div><h2 :class="railH">{{ c.title }} {{ $t('usage') }}</h2><p class="mt-0.5 text-[11.5px] text-slate-500">{{ $t('Last 6 months') }}</p></div>
                        <span class="text-[12.5px] font-semibold tabular-nums" :style="{ color: c.color }">{{ $t(':a sent', { a: String(c.usage.total) }) }}<template v-if="c.usage.totalFailed"> · <span class="text-rose-600">{{ $t(':a not sent', { a: String(c.usage.totalFailed) }) }}</span></template></span>
                    </div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-slate-200"><div class="h-full rounded-full" :class="usedPct(c.usage.thisMonth, c.p.monthlyLimit) >= 90 ? 'bg-rose-500' : usedPct(c.usage.thisMonth, c.p.monthlyLimit) >= 70 ? 'bg-amber-500' : 'bg-bf-accent'" :style="{ width: usedPct(c.usage.thisMonth, c.p.monthlyLimit) + '%' }" /></div>
                    <p class="mt-1 text-[11.5px] text-slate-500 tabular-nums">{{ c.usage.thisMonth }} / {{ compact(c.p.monthlyLimit) }} · {{ usedPct(c.usage.thisMonth, c.p.monthlyLimit) }}%</p>
                    <VueApexCharts type="bar" height="130" :options="sparkOptions(c.color)" :series="[{ name: $t('Sent'), data: c.usage.series }, { name: $t('Failed'), data: c.usage.failed }, { name: $t('Blocked'), data: c.usage.blocked }]" />
                </section>

                <section class="pt-5">
                    <h2 :class="railH" class="mb-3">{{ $t('Provider status') }}</h2>
                    <ul class="space-y-2">
                        <li v-for="c in channels" :key="c.key" class="flex items-center justify-between gap-2 text-[12.5px]">
                            <span class="flex items-center gap-2" :class="c.p.enabled ? 'text-slate-800' : 'text-slate-300'"><span class="grid h-4 w-4 place-items-center rounded-full" :class="c.p.enabled ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100'"><Check v-if="c.p.enabled" class="h-3 w-3" /></span>{{ c.title }}</span>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-700">{{ c.p.driver }}</span>
                        </li>
                    </ul>
                </section>
            </aside>
        </div>
    </div>
</template>
