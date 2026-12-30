<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { tr } from '@/lib/locale';
import {
    AlertTriangle,
    ArrowRight,
    Banknote,
    Briefcase,
    ChevronRight,
    Download,
    Eye,
    FileText,
    KeyRound,
    Lock,
    LogOut,
    Mail,
    Pencil,
    Phone,
    Send,
    ShieldCheck,
    Store,
    User as UserIcon,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import PaginationComponent from './PaginationComponent.vue';
import TenantIssues from './TenantIssues.vue';
import InvoicePaymentsChart from './InvoicePaymentsChart.vue';
import TenantShops from './TenantShops.vue';
import TenantSubscriptions from './TenantSubscriptions.vue';
import TenantInvoices from './TenantInvoices.vue';
import TenantReceipts from './TenantReceipts.vue';
import {
    TODAY,
    btnGhost,
    btnPrimary,
    card,
    daysBetween,
    inputCls,
    labelCls,
    formatDate,
    invoiceBadge,
    leaseProgress,
    shopStatusStyle,
} from './shared';
import StatStrip from './StatStrip.vue';
import {
    reports,
    saveTenantComment,
    type ReportStatus,
} from './shopLogs';
import { tenantAccount } from './hydrateCatalog';
import { saveTenantPassword, saveTenantProfile } from './tenantActions';
import { signOut } from './signOut';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const {
    tenantTab,
    currentTenant,
    tenantShops,
    tenantLeases,
    tenantInvoices,
    tenantReceipts,
    tenantBalanceOwed,
    tenantNextUnpaidInvoice: nextInv,
    openReceiptModal,
    pushToast,
} = useBoutikFlowStore();

// ── Issues the admin opened on my shops ──
const myIssues = computed(() =>
    reports
        .filter((r) => tenantShops.value.some((x) => x.id === r.shopId))
        .sort((a, b) => b.at.localeCompare(a.at)),
);
const issueId = ref<string | null>(null);
const issue = computed(
    () => myIssues.value.find((r) => r.id === issueId.value) ?? null,
);
const STATUS_CLS: Record<ReportStatus, string> = {
    Open: 'bg-rose-50 text-rose-700',
    'In progress': 'bg-amber-50 text-amber-800',
    Resolved: 'bg-emerald-50 text-emerald-700',
};
const shopCode = (id: string) =>
    tenantShops.value.find((x) => x.id === id)?.code ?? '';
const reply = ref('');
// ── Profile ──
const pTab = ref<'activity' | 'account' | 'security'>('activity');
const P_TABS = [
    ['activity', 'Activity'],
    ['account', 'Account'],
    ['security', 'Security'],
] as const;
const pFilter = ref<'all' | 'payment' | 'invoice' | 'issue'>('all');
const pf = reactive({
    contactName: currentTenant.value.contactName,
    phone: currentTenant.value.phone,
    email: currentTenant.value.email,
});
const resetPf = () =>
    Object.assign(pf, {
        contactName: currentTenant.value.contactName,
        phone: currentTenant.value.phone,
        email: currentTenant.value.email,
    });
// Keep the form in step with the stored details (after a save, or fresh data from the server).
watch(
    () => [
        currentTenant.value.contactName,
        currentTenant.value.phone,
        currentTenant.value.email,
    ],
    resetPf,
);
const lastSeenText = computed(() =>
    tenantAccount.lastSeen ? formatDate(tenantAccount.lastSeen) : '—',
);
const saveProfile = () =>
    saveTenantProfile(
        {
            contactName: pf.contactName.trim(),
            phone: pf.phone.trim(),
            email: pf.email.trim(),
        },
        () =>
            pushToast(
                'Profile updated',
                currentTenant.value.contactName,
                'emerald',
            ),
        (m) => pushToast(m, undefined, 'amber'),
    );
const pw = reactive({ current: '', next: '', confirm: '' });
const pwError = ref('');
const savePw = () => {
    pwError.value = '';
    if (!pw.current) return (pwError.value = 'Enter your current password.');
    if (pw.next.length < 8)
        return (pwError.value = 'Password must be at least 8 characters.');
    if (pw.next !== pw.confirm)
        return (pwError.value = 'Passwords do not match.');
    saveTenantPassword(
        { ...pw },
        () => {
            Object.assign(pw, { current: '', next: '', confirm: '' });
            pushToast('Password updated', undefined, 'emerald');
        },
        (m) => (pwError.value = m),
    );
};
const pLbl = 'mb-1 block text-[12px] font-medium text-slate-600';
const pIco =
    'pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400';
type PAct = {
    key: string;
    kind: 'payment' | 'invoice' | 'issue';
    action: string;
    title: string;
    detail: string;
    at: string;
    tint: string;
    icon: unknown;
};
const pActivity = computed<PAct[]>(() =>
    [
        ...tenantReceipts.value.map((r) => ({
            key: r.id,
            kind: 'payment' as const,
            action: 'Payment received',
            title: r.receiptNumber,
            detail: trans(':a · :b · Shop :c', { a: tr(r.paymentMethod), b: formatFCFA(r.amountPaid), c: String(r.shopCode) }),
            at: r.paidAt,
            tint: 'bg-emerald-50 text-emerald-600',
            icon: Banknote,
        })),
        ...tenantInvoices.value.map((i) => ({
            key: i.id,
            kind: 'invoice' as const,
            action: 'Invoice issued',
            title: i.invoiceNumber,
            detail: trans(':a · Shop :b', { a: tr(i.periodLabel), b: String(i.shopCode) }),
            at: i.dueDate,
            tint: 'bg-amber-50 text-amber-600',
            icon: FileText,
        })),
        ...myIssues.value.map((r) => ({
            key: r.id,
            kind: 'issue' as const,
            action: r.reportedBy.startsWith('tenant:')
                ? 'Issue reported'
                : 'Issue on your shop',
            title: r.title,
            detail: trans('Shop :a · :b', { a: String(shopCode(r.shopId)), b: tr(r.status) }),
            at: r.at,
            tint: 'bg-rose-50 text-rose-600',
            icon: AlertTriangle,
        })),
    ].sort((a, b) => b.at.localeCompare(a.at)),
);
const pFiltered = computed(() =>
    pActivity.value.filter(
        (a) => pFilter.value === 'all' || a.kind === pFilter.value,
    ),
);
const pPage = ref(1);
const P_PER = 8;
const pPages = computed(() =>
    Math.max(1, Math.ceil(pFiltered.value.length / P_PER)),
);
watch(pFilter, () => {
    pPage.value = 1;
});
const pShown = computed(() =>
    pFiltered.value.slice((pPage.value - 1) * P_PER, pPage.value * P_PER),
);
// ── Shop / subscription detail ──
const shopOpenId = ref<string | null>(null);
const subOpenId = ref<string | null>(null);
const openShop = (id: string) => {
    shopOpenId.value = id;
};
const openSub = (id: string) => {
    subOpenId.value = id;
    tenantTab.value = 'subscriptions';
};
const goIssue = (id: string) => {
    issueId.value = id;
    tenantTab.value = 'issues';
};
const sendReply = () => {
    const x = issue.value;
    if (!x || !reply.value.trim()) return;
    (x.comments ??= []).push({
        id: `c-${Date.now()}`,
        by: `tenant:${currentTenant.value.id}`,
        text: reply.value.trim(),
        internal: false,
        at: new Date().toISOString(),
    });
    saveTenantComment(x.id, reply.value.trim(), (m) =>
        pushToast(m, undefined, 'amber'),
    );
    reply.value = '';
    pushToast('Reply sent', x.title, 'emerald');
};
const thread = computed(() =>
    (issue.value?.comments ?? []).filter((c) => !c.internal),
);

const countdown = computed(() =>
    nextInv.value ? daysBetween(TODAY, nextInv.value.dueDate) : null,
);
const countdownText = computed(() =>
    countdown.value === null
        ? '—'
        : countdown.value < 0
          ? trans(':ad overdue', { a: String(-countdown.value) })
          : trans(':a days', { a: String(countdown.value) }),
);
const leaseOf = (shopId: string) =>
    tenantLeases.value.find((l) => l.shopId === shopId);
const totalPaid = computed(() =>
    tenantReceipts.value.reduce((a, r) => a + r.amountPaid, 0),
);
const monthlyRent = computed(() =>
    tenantShops.value.reduce((a, s) => a + s.monthlyRent, 0),
);
const totalArea = computed(() =>
    tenantShops.value.reduce((a, s) => a + s.areaSqm, 0),
);
const nextLeaseEnd = computed(
    () => tenantLeases.value.map((l) => l.endDate).sort()[0],
);

const PER = 8;

// ── Invoices ──
type InvTab = 'All' | 'Unpaid' | 'Paid';
const invTab = ref<InvTab>('All');
const invPage = ref(1);
const expanded = ref<string | null>(null);
const unpaid = (i: (typeof tenantInvoices.value)[number]) =>
    i.amountDue > i.amountPaid;
const invRows = computed(() =>
    tenantInvoices.value.filter(
        (i) =>
            invTab.value === 'All' ||
            (invTab.value === 'Unpaid' ? unpaid(i) : !unpaid(i)),
    ),
);
const invCount = (t: InvTab) =>
    tenantInvoices.value.filter(
        (i) => t === 'All' || (t === 'Unpaid' ? unpaid(i) : !unpaid(i)),
    ).length;
const invPages = computed(() =>
    Math.max(1, Math.ceil(invRows.value.length / PER)),
);
const invShown = computed(() =>
    invRows.value.slice((invPage.value - 1) * PER, invPage.value * PER),
);

// ── Receipts ──
const recPage = ref(1);
const recSorted = computed(() =>
    [...tenantReceipts.value].sort((a, b) => (a.paidAt < b.paidAt ? 1 : -1)),
);
const recPages = computed(() =>
    Math.max(1, Math.ceil(recSorted.value.length / PER)),
);
const recShown = computed(() =>
    recSorted.value.slice((recPage.value - 1) * PER, recPage.value * PER),
);
watch(invTab, () => {
    invPage.value = 1;
    expanded.value = null;
});

const exportCsv = (kind: 'invoices' | 'receipts') => {
    const rows =
        kind === 'invoices'
            ? [
                  [
                      'Invoice',
                      'Shop',
                      'Period',
                      'Due',
                      'Amount',
                      'Paid',
                      'Status',
                  ],
                  ...invRows.value.map((i) => [
                      i.invoiceNumber,
                      i.shopCode,
                      i.periodLabel,
                      i.dueDate,
                      i.amountDue,
                      i.amountPaid,
                      i.status,
                  ]),
              ]
            : [
                  ['Receipt', 'Shop', 'Invoice', 'Method', 'Date', 'Amount'],
                  ...recSorted.value.map((r) => [
                      r.receiptNumber,
                      r.shopCode,
                      r.invoiceNumber,
                      r.paymentMethod,
                      r.paidAt,
                      r.amountPaid,
                  ]),
              ];
    const a = document.createElement('a');
    a.href = URL.createObjectURL(
        new Blob(
            [rows.map((r) => r.map((c) => `"${tr(c)}"`).join(',')).join('\n')],
            { type: 'text/csv' },
        ),
    );
    a.download = `boutikflow-my-${kind}.csv`;
    a.click();
    pushToast('Exported', `boutikflow-my-${kind}.csv`, 'indigo');
};
const METHOD_COLOR: Record<string, string> = {
    Cash: '#34C759',
    'Mobile Money': '#FF9500',
    'Bank Transfer': '#0071E3',
};
</script>

<template>
    <div class="space-y-6">
        <!-- ═════ Dashboard ═════ -->
        <template v-if="tenantTab === 'dashboard'">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p
                        class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
                    >
                        {{ $t('Tenant portal') }}
                    </p>
                    <h1
                        class="text-[28px] font-semibold tracking-tight text-slate-900"
                    >
                        {{ currentTenant.contactName }}
                    </h1>
                    <p class="text-sm text-slate-500">
                        {{
                            $t('Shops :a · :b', {
                                a: String(
                                    tenantShops.map((s) => s.code).join(' & '),
                                ),
                                b: String(currentTenant.category),
                            })
                        }}
                    </p>
                </div>
                <div class="flex gap-2">
                    <button
                        :class="btnGhost"
                        class="!rounded-xl"
                        @click="tenantTab = 'my-shops'"
                    >
                        <Store class="h-4 w-4" />{{ $t('My shops') }}
                    </button>
                </div>
            </div>

            <StatStrip
                :lead="{
                    label: 'Balance owed',
                    value: formatFCFA(tenantBalanceOwed),
                    tone:
                        tenantBalanceOwed > 0
                            ? 'text-amber-600'
                            : 'text-emerald-600',
                }"
                :items="[
                    {
                        label: 'Next rent due',
                        value: countdownText,
                        note: nextInv ? formatDate(nextInv.dueDate) : '',
                        tone:
                            countdown !== null && countdown < 0
                                ? 'text-rose-600'
                                : undefined,
                    },
                    {
                        label: 'Active shops',
                        value: tenantShops.length,
                        onClick: () => (tenantTab = 'my-shops'),
                    },
                    { label: 'Monthly rent', value: formatFCFA(monthlyRent) },
                    {
                        label: 'Paid to date',
                        value: formatFCFA(totalPaid),
                        onClick: () => (tenantTab = 'receipts'),
                    },
                ]"
            />

            <InvoicePaymentsChart
                :invoices="tenantInvoices"
                :receipts="tenantReceipts"
            />

            <div class="grid gap-8 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                <section :class="card" class="self-start p-6">
                    <div class="flex items-center justify-between pb-3">
                        <div>
                            <h2
                                class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                            >
                                {{ $t('Recent invoices') }}
                            </h2>
                            <p class="mt-0.5 text-[12.5px] text-slate-500">
                                {{ $t('Your latest bills') }}
                            </p>
                        </div>
                        <button
                            class="inline-flex items-center gap-1 text-[12px] font-medium text-bf-accent hover:underline"
                            @click="tenantTab = 'invoices'"
                        >
                            {{ $t('See all')
                            }}<ArrowRight class="h-3.5 w-3.5" />
                        </button>
                    </div>
                    <ul class="divide-y divide-slate-100">
                        <li v-for="i in tenantInvoices.slice(0, 4)" :key="i.id">
                            <button
                                class="flex w-full items-center gap-4 py-3 text-left transition hover:opacity-80"
                                @click="tenantTab = 'invoices'"
                            >
                                <div class="min-w-0 flex-1">
                                    <p
                                        class="truncate text-[13px] font-medium text-slate-900"
                                    >
                                        <span class="tabular-nums">{{
                                            i.invoiceNumber
                                        }}</span>
                                        <span class="font-normal text-slate-400"
                                            >· {{ i.shopCode }} ·
                                            {{ $tr(i.periodLabel) }}</span
                                        >
                                    </p>
                                    <div
                                        class="mt-1.5 h-1 w-full max-w-[180px] overflow-hidden rounded-full bg-slate-200/70"
                                    >
                                        <div
                                            class="h-full rounded-full"
                                            :class="
                                                i.amountPaid >= i.amountDue
                                                    ? 'bg-emerald-500'
                                                    : i.status === 'Overdue'
                                                      ? 'bg-[#FF3B30]'
                                                      : 'bg-[#FF9500]'
                                            "
                                            :style="{
                                                width:
                                                    Math.min(
                                                        100,
                                                        Math.round(
                                                            (i.amountPaid /
                                                                i.amountDue) *
                                                                100,
                                                        ),
                                                    ) + '%',
                                            }"
                                        />
                                    </div>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p
                                        class="text-[13px] font-semibold tabular-nums"
                                        :class="
                                            i.amountPaid >= i.amountDue
                                                ? 'text-slate-300'
                                                : i.status === 'Overdue'
                                                  ? 'text-rose-600'
                                                  : 'text-slate-900'
                                        "
                                    >
                                        {{
                                            formatFCFA(
                                                Math.max(
                                                    0,
                                                    i.amountDue - i.amountPaid,
                                                ),
                                            )
                                        }}
                                    </p>
                                    <p class="text-[11px] text-slate-400">
                                        {{
                                            $t('Due :a', {
                                                a: String(
                                                    formatDate(i.dueDate),
                                                ),
                                            })
                                        }}
                                    </p>
                                </div>
                            </button>
                        </li>
                        <li
                            v-if="!tenantInvoices.length"
                            class="py-6 text-center text-sm text-slate-500"
                        >
                            {{ $t('No invoices yet.') }}
                        </li>
                    </ul>
                </section>
                <section class="self-start">
                    <div class="flex items-center justify-between pb-3">
                        <div>
                            <h2
                                class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                            >
                                {{ $t('Latest receipts') }}
                            </h2>
                            <p class="mt-0.5 text-[12.5px] text-slate-500">
                                {{ $t('Proof of payment') }}
                            </p>
                        </div>
                        <button
                            class="inline-flex items-center gap-1 text-[12px] font-medium text-bf-accent hover:underline"
                            @click="tenantTab = 'receipts'"
                        >
                            {{ $t('Vault') }}<ArrowRight class="h-3.5 w-3.5" />
                        </button>
                    </div>
                    <ul
                        class="divide-y divide-slate-100 border-t border-slate-100"
                    >
                        <li
                            v-for="r in tenantReceipts.slice(0, 4)"
                            :key="r.id"
                            class="flex items-center gap-3 py-3"
                        >
                            <div class="min-w-0 flex-1">
                                <p
                                    class="text-[13px] font-medium text-slate-900 tabular-nums"
                                >
                                    {{ r.receiptNumber }}
                                </p>
                                <p
                                    class="text-[11.5px] text-slate-400 tabular-nums"
                                >
                                    {{ formatDate(r.paidAt) }}
                                </p>
                            </div>
                            <b class="text-[13px] text-emerald-600 tabular-nums"
                                >+ {{ formatFCFA(r.amountPaid) }}</b
                            >
                            <button
                                class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                :title="$t('View receipt')"
                                @click="openReceiptModal(r.id)"
                            >
                                <Eye class="h-4 w-4" />
                            </button>
                        </li>
                    </ul>
                </section>
            </div>
        </template>

        <!-- ═════ My shops ═════ -->
        <TenantShops
            v-else-if="tenantTab === 'my-shops'"
            v-model:open-id="shopOpenId"
            @open-subscription="openSub"
        />

        <!-- ═════ Invoices ═════ -->
        <TenantInvoices v-else-if="tenantTab === 'invoices'" />

        <!-- ═════ Issues ═════ -->
        <TenantIssues
            v-else-if="tenantTab === 'issues'"
            v-model:open-id="issueId"
        />

        <!-- ═════ Subscriptions ═════ -->
        <TenantSubscriptions
            v-else-if="tenantTab === 'subscriptions'"
            v-model:open-id="subOpenId"
            @open-shop="
                openShop($event);
                tenantTab = 'my-shops';
            "
        />

        <!-- ═════ Profile ═════ -->
        <template v-else-if="tenantTab === 'profile'">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <nav class="flex min-w-0 items-center gap-2 text-[15px]">
                    <span class="text-slate-500">{{
                        $t('Account')
                    }}</span><ChevronRight
                        class="h-4 w-4 shrink-0 text-slate-300"
                    /><span class="font-semibold text-slate-900">{{
                        $t('My profile')
                    }}</span>
                </nav>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        :class="btnGhost"
                        class="!rounded-xl !text-rose-600"
                        @click="signOut"
                    >
                        <LogOut class="h-4 w-4" />{{ $t('Sign out') }}
                    </button>
                    <button
                        :class="btnPrimary"
                        class="!rounded-xl"
                        @click="
                            pTab = pTab === 'account' ? 'activity' : 'account'
                        "
                    >
                        <Pencil class="h-4 w-4" />{{
                            pTab === 'account'
                                ? $t('View activity')
                                : $t('Edit profile')
                        }}
                    </button>
                </div>
            </div>
            <section class="flex flex-wrap items-center gap-5 pt-1">
                <div class="relative shrink-0">
                    <AvatarInitialsComponent
                        :name="currentTenant.contactName"
                        size="xl"
                        variant="solid"
                    /><span
                        class="absolute right-0.5 bottom-0.5 h-3.5 w-3.5 rounded-full border-2 border-white bg-emerald-500"
                    />
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1
                            class="text-[24px] leading-tight font-semibold tracking-[-0.02em] text-slate-900"
                        >
                            {{ currentTenant.contactName }}
                        </h1>
                        <span
                            class="inline-flex h-6 items-center gap-1.5 rounded-full bg-slate-100 px-2.5 text-[12px] font-medium text-slate-700"
                            ><i
                                class="h-1.5 w-1.5 rounded-full bg-bf-accent"
                            />{{ $t('Tenant') }}</span
                        >
                        <span
                            class="inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-medium"
                            :class="
                                tenantAccount.active
                                    ? 'bg-emerald-50 text-emerald-700'
                                    : 'bg-slate-100 text-slate-500'
                            "
                            ><i
                                class="h-1.5 w-1.5 rounded-full"
                                :class="
                                    tenantAccount.active
                                        ? 'bg-emerald-500'
                                        : 'bg-slate-400'
                                "
                            />{{
                                tenantAccount.active
                                    ? $t('Active')
                                    : $t('Inactive')
                            }}</span
                        >
                    </div>
                    <p
                        class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-slate-500"
                    >
                        <span class="font-medium text-slate-700">{{
                            $tr(currentTenant.category)
                        }}</span>
                        <a
                            :href="`mailto:${currentTenant.email}`"
                            class="text-bf-accent hover:underline"
                            >{{ currentTenant.email }}</a
                        >
                        <span>{{ currentTenant.phone }}</span>
                        <span>{{
                            $t('Member since :a', {
                                a: String(formatDate(currentTenant.joinedDate)),
                            })
                        }}</span>
                    </p>
                </div>
            </section>
            <dl
                class="grid grid-cols-2 border-y border-slate-200/70 lg:grid-cols-4"
            >
                <div class="py-4 pr-6">
                    <dt
                        class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Shops') }}
                    </dt>
                    <dd
                        class="mt-1.5 text-[22px] leading-none font-semibold text-bf-accent tabular-nums"
                    >
                        {{ tenantShops.length }}
                    </dd>
                </div>
                <div class="border-l border-slate-200/70 px-6 py-4">
                    <dt
                        class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Monthly rent') }}
                    </dt>
                    <dd
                        class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                    >
                        {{ formatFCFA(monthlyRent) }}
                    </dd>
                </div>
                <div
                    class="border-t border-slate-200/70 py-4 pr-6 lg:border-t-0 lg:border-l lg:px-6"
                >
                    <dt
                        class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Balance owed') }}
                    </dt>
                    <dd
                        class="mt-1.5 text-[22px] leading-none font-semibold tabular-nums"
                        :class="
                            tenantBalanceOwed > 0
                                ? 'text-rose-600'
                                : 'text-emerald-600'
                        "
                    >
                        {{ formatFCFA(tenantBalanceOwed) }}
                    </dd>
                </div>
                <div
                    class="border-t border-l border-slate-200/70 px-6 py-4 lg:border-t-0"
                >
                    <dt
                        class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Total paid') }}
                    </dt>
                    <dd
                        class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                    >
                        {{ formatFCFA(totalPaid) }}
                    </dd>
                </div>
            </dl>
            <div
                class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_310px]"
            >
                <section
                    :class="card"
                    class="min-w-0 self-start overflow-hidden"
                >
                    <div
                        role="tablist"
                        class="flex items-center gap-1 border-b border-slate-100 px-3.5"
                    >
                        <button
                            v-for="t in P_TABS"
                            :key="t[0]"
                            role="tab"
                            class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                            :class="
                                pTab === t[0]
                                    ? 'text-slate-900'
                                    : 'text-slate-500 hover:text-slate-800'
                            "
                            @click="pTab = t[0]"
                        >
                            {{ $t(t[1])
                            }}<span
                                v-if="t[0] === 'activity'"
                                class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                                >{{ pActivity.length }}</span
                            >
                            <span
                                v-if="pTab === t[0]"
                                class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                            />
                        </button>
                    </div>
                    <div v-if="pTab === 'activity'">
                        <div
                            class="flex flex-wrap items-center gap-1.5 border-b border-slate-100 px-6 py-4"
                        >
                            <button
                                v-for="k in [
                                    'all',
                                    'payment',
                                    'invoice',
                                    'issue',
                                ] as const"
                                :key="k"
                                class="inline-flex h-7 items-center rounded-full px-2.5 text-[12px] font-medium capitalize transition"
                                :class="
                                    pFilter === k
                                        ? 'bg-bf-accent/10 text-bf-accent'
                                        : 'text-slate-500 hover:bg-slate-100 hover:text-slate-800'
                                "
                                @click="pFilter = k"
                            >
                                {{ $t(k === 'all' ? 'All' : k + 's') }}
                            </button>
                        </div>
                        <div
                            v-if="!pShown.length"
                            class="px-6 py-16 text-center"
                        >
                            <p class="text-[14px] font-medium text-slate-800">
                                {{ $t('No matching activity') }}
                            </p>
                        </div>
                        <ol v-else class="px-6 py-5">
                            <li
                                v-for="(a, i) in pShown"
                                :key="a.key"
                                class="relative flex gap-3 pb-3.5 last:pb-0"
                            >
                                <span
                                    v-if="i < pShown.length - 1"
                                    class="absolute top-9 left-4 h-[calc(100%-26px)] w-px bg-slate-200/80"
                                />
                                <span
                                    class="grid h-8 w-8 shrink-0 place-items-center rounded-full"
                                    :class="a.tint"
                                    ><component :is="a.icon" class="h-4 w-4"
                                /></span>
                                <div class="min-w-0 flex-1 pt-0.5">
                                    <div
                                        class="flex flex-wrap items-baseline justify-between gap-2"
                                    >
                                        <p class="text-[13px] text-slate-700">
                                            <span
                                                class="font-medium text-slate-900"
                                                >{{ $tr(a.action) }}</span
                                            >
                                            ·
                                            <span
                                                class="font-medium text-bf-accent"
                                                >{{ $tr(a.title) }}</span
                                            >
                                        </p>
                                        <span
                                            class="shrink-0 text-[11.5px] text-slate-400 tabular-nums"
                                            >{{ formatDate(a.at) }}</span
                                        >
                                    </div>
                                    <p
                                        class="mt-0.5 truncate text-[12px] text-slate-500"
                                    >
                                        {{ $tr(a.detail) }}
                                    </p>
                                </div>
                            </li>
                        </ol>
                        <PaginationComponent
                            v-if="pFiltered.length > P_PER"
                            :current-page="pPage"
                            :total-pages="pPages"
                            :total-items="pFiltered.length"
                            :items-per-page="P_PER"
                            @change-page="pPage = $event"
                        />
                    </div>
                    <form
                        v-else-if="pTab === 'account'"
                        class="p-6"
                        @submit.prevent="saveProfile"
                    >
                        <div class="mb-5">
                            <h2
                                class="text-[15px] font-semibold text-slate-900"
                            >
                                {{ $t('My information') }}
                            </h2>
                            <p class="mt-0.5 text-[12.5px] text-slate-500">
                                {{
                                    $t(
                                        'Update how your contact details appear to the administration.',
                                    )
                                }}
                            </p>
                        </div>
                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            <div v-if="currentTenant.businessName">
                                <label :class="pLbl">{{
                                    $t('Company')
                                }}</label>
                                <div class="relative">
                                    <Briefcase :class="pIco" /><input
                                        :value="currentTenant.businessName"
                                        disabled
                                        :class="inputCls"
                                        class="!pl-9 opacity-60"
                                    />
                                </div>
                            </div>
                            <div>
                                <label :class="pLbl">{{
                                    $t('Full name')
                                }}</label>
                                <div class="relative">
                                    <UserIcon :class="pIco" /><input
                                        v-model="pf.contactName"
                                        :class="inputCls"
                                        class="!pl-9"
                                        required
                                    />
                                </div>
                            </div>
                            <div>
                                <label :class="pLbl">{{
                                    $t('Email address')
                                }}</label>
                                <div class="relative">
                                    <Mail :class="pIco" /><input
                                        v-model="pf.email"
                                        type="email"
                                        :class="inputCls"
                                        class="!pl-9"
                                        required
                                    />
                                </div>
                            </div>
                            <div>
                                <label :class="pLbl">{{
                                    $t('Phone number')
                                }}</label>
                                <div class="relative">
                                    <Phone :class="pIco" /><input
                                        v-model="pf.phone"
                                        :class="inputCls"
                                        class="!pl-9"
                                    />
                                </div>
                            </div>
                        </div>
                        <div
                            class="mt-6 flex items-center justify-between gap-3 border-t border-slate-100 pt-5"
                        >
                            <p class="text-[12px] text-slate-400">
                                {{
                                    $t(
                                        'Company and category are managed by the administration.',
                                    )
                                }}
                            </p>
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    class="h-9 rounded-xl border border-slate-200 bg-white px-4 text-[12.5px] font-medium text-slate-700 transition hover:border-slate-300"
                                    @click="resetPf"
                                >
                                    {{ $t('Reset') }}</button><button
                                    type="submit"
                                    :class="btnPrimary"
                                    class="!rounded-xl"
                                >
                                    {{ $t('Save profile') }}
                                </button>
                            </div>
                        </div>
                    </form>
                    <div v-else class="divide-y divide-slate-100">
                        <form class="p-6" @submit.prevent="savePw">
                            <div class="mb-5">
                                <h2
                                    class="text-[15px] font-semibold text-slate-900"
                                >
                                    {{ $t('Change password') }}
                                </h2>
                                <p class="mt-0.5 text-[12.5px] text-slate-500">
                                    {{ $t('Use at least 8 characters.') }}
                                </p>
                            </div>
                            <div
                                v-if="pwError"
                                role="alert"
                                class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-[12.5px] text-rose-700"
                            >
                                {{ pwError }}
                            </div>
                            <div class="max-w-md space-y-4">
                                <div>
                                    <label :class="pLbl">{{
                                        $t('Current password')
                                    }}</label>
                                    <div class="relative">
                                        <Lock :class="pIco" /><input
                                            v-model="pw.current"
                                            type="password"
                                            :class="inputCls"
                                            class="!pl-9"
                                        />
                                    </div>
                                </div>
                                <div>
                                    <label :class="pLbl">{{
                                        $t('New password')
                                    }}</label>
                                    <div class="relative">
                                        <KeyRound :class="pIco" /><input
                                            v-model="pw.next"
                                            type="password"
                                            :class="inputCls"
                                            class="!pl-9"
                                            :placeholder="
                                                $t('Minimum 8 characters')
                                            "
                                        />
                                    </div>
                                </div>
                                <div>
                                    <label :class="pLbl">{{
                                        $t('Confirm new password')
                                    }}</label>
                                    <div class="relative">
                                        <ShieldCheck :class="pIco" /><input
                                            v-model="pw.confirm"
                                            type="password"
                                            :class="inputCls"
                                            class="!pl-9"
                                        />
                                    </div>
                                </div>
                            </div>
                            <div class="mt-5 flex justify-end">
                                <button
                                    type="submit"
                                    :class="btnPrimary"
                                    class="!rounded-xl"
                                >
                                    {{ $t('Update password') }}
                                </button>
                            </div>
                        </form>
                        <div
                            class="flex flex-wrap items-center justify-between gap-4 bg-slate-50/60 px-6 py-4"
                        >
                            <div>
                                <p
                                    class="text-[13px] font-medium text-slate-900"
                                >
                                    {{ $t('Active browser session') }}
                                </p>
                                <p class="mt-0.5 text-[12px] text-slate-500">
                                    {{ currentTenant.email }} ·
                                    {{ $t('Last seen') }} {{ $tr(lastSeenText) }}
                                </p>
                            </div>
                            <button
                                class="h-8 rounded-xl border border-rose-200 bg-white px-3.5 text-[12px] font-medium text-rose-600 transition hover:bg-rose-50"
                                @click="signOut"
                            >
                                {{ $t('Sign out of this device') }}
                            </button>
                        </div>
                    </div>
                </section>
                <aside
                    class="min-w-0 divide-y divide-slate-200/70 lg:sticky lg:top-0 lg:self-start"
                >
                    <section class="pb-5">
                        <h2
                            class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                        >
                            {{ $t('My shops') }}
                        </h2>
                        <div class="divide-y divide-slate-200/70">
                            <button
                                v-for="x in tenantShops"
                                :key="x.id"
                                class="flex w-full items-center justify-between gap-3 py-2.5 text-left first:pt-0 last:pb-0"
                                @click="
                                    openShop(x.id);
                                    tenantTab = 'my-shops';
                                "
                            >
                                <div class="min-w-0">
                                    <p
                                        class="truncate text-[12.5px] font-medium text-slate-800"
                                    >
                                        {{ x.code }}
                                    </p>
                                    <p
                                        class="mt-0.5 truncate text-[11px] text-slate-400"
                                    >
                                        {{ x.complexName }}
                                    </p>
                                </div>
                                <span
                                    class="shrink-0 text-[11px] font-medium text-slate-500 tabular-nums"
                                    >{{ formatFCFA(x.monthlyRent) }}</span
                                >
                            </button>
                        </div>
                    </section>
                    <section class="pt-5">
                        <h2
                            class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                        >
                            {{ $t('Recent items') }}
                        </h2>
                        <div class="divide-y divide-slate-200/70">
                            <div
                                v-for="a in pActivity.slice(0, 4)"
                                :key="a.key"
                                class="flex items-start justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="truncate text-[12.5px] font-medium text-slate-800"
                                    >
                                        {{ $tr(a.title) }}
                                    </p>
                                    <p
                                        class="mt-0.5 truncate text-[11px] text-slate-400"
                                    >
                                        {{ $tr(a.action) }}
                                    </p>
                                </div>
                                <span
                                    class="shrink-0 text-[11px] font-medium text-slate-400 tabular-nums"
                                    >{{ formatDate(a.at) }}</span
                                >
                            </div>
                        </div>
                    </section>
                </aside>
            </div>
        </template>

        <!-- ═════ Receipts ═════ -->
        <TenantReceipts v-else />
    </div>
</template>
