<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { tr } from '@/lib/locale';
import { router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Banknote,
    Briefcase,
    FileText,
    KeyRound,
    Lock,
    LogOut,
    Mail,
    Phone,
    Search,
    ShieldCheck,
    User as UserIcon,
    X,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import { saveTenantPassword, saveTenantProfile } from '../../tenantActions';
import { openSheet, signOutNow } from '../nav';
import { formatDate, formatStart } from '../../shared';
import { reports } from '../../shopLogs';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

// Desktop tenant "My profile": activity, account details and security.
const {
    currentTenant,
    tenantShops,
    tenantInvoices,
    tenantReceipts,
    tenantBalanceOwed,
    pushToast,
} = useBoutikFlowStore();
const t = currentTenant;
const signOut = () =>
    openSheet('ActionSheet', {
        title: 'Sign out of BoutikFlow?',
        options: [{ label: 'Sign out', value: 'out', destructive: true }],
        onSelect: () => void signOutNow(),
    });

const issues = computed(() =>
    reports.filter((r) => tenantShops.value.some((x) => x.id === r.shopId)),
);
const rent = computed(() =>
    tenantShops.value.reduce((a, s) => a + s.monthlyRent, 0),
);
const paid = computed(() =>
    tenantReceipts.value.reduce((a, r) => a + r.amountPaid, 0),
);

type Act = {
    key: string;
    kind: 'payment' | 'invoice' | 'issue';
    action: string;
    title: string;
    detail: string;
    at: string;
    tint: string;
    icon: unknown;
};
const activity = computed<Act[]>(() =>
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
        ...issues.value.map((r) => ({
            key: r.id,
            kind: 'issue' as const,
            action: 'Issue reported',
            title: r.title,
            detail: trans('Shop :a · :b', { a: String(tenantShops.value.find((x) => x.id === r.shopId)?.code ?? ''), b: tr(r.status) }),
            at: r.at,
            tint: 'bg-rose-50 text-rose-600',
            icon: AlertTriangle,
        })),
    ].sort((a, b) => b.at.localeCompare(a.at)),
);

const tab = ref<'info' | 'activity' | 'account' | 'security'>('info');
const TABS = [
    ['info', 'Info'],
    ['activity', 'Activity'],
    ['account', 'Account'],
    ['security', 'Security'],
] as const;
const kind = ref<'all' | 'payment' | 'invoice' | 'issue'>('all');
const KINDS = [
    ['all', 'All'],
    ['payment', 'Payments'],
    ['invoice', 'Invoices'],
    ['issue', 'Issues'],
] as const;
const search = ref('');
const page = ref(1);
const PER = 8;
const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();
    return activity.value.filter(
        (a) =>
            (kind.value === 'all' || a.kind === kind.value) &&
            (!q ||
                `${a.action} ${a.title} ${a.detail}`.toLowerCase().includes(q)),
    );
});
const pages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / PER)),
);
const pageItems = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
const from = computed(() =>
    filtered.value.length ? (page.value - 1) * PER + 1 : 0,
);
const to = computed(() => Math.min(page.value * PER, filtered.value.length));
watch([kind, search], () => {
    page.value = 1;
});
const grouped = computed(() => {
    const g: { label: string; items: Act[] }[] = [];
    for (const a of pageItems.value) {
        const l = formatDate(a.at.slice(0, 10));
        const last = g[g.length - 1];
        last?.label === l
            ? last.items.push(a)
            : g.push({ label: l, items: [a] });
    }
    return g;
});

const form = reactive({ contactName: '', phone: '', email: '' });
const resetForm = () =>
    Object.assign(form, {
        contactName: t.value.contactName,
        phone: t.value.phone,
        email: t.value.email,
    });
resetForm();
const saveProfile = () => {
    if (!form.contactName.trim())
        return pushToast('Enter a name', undefined, 'amber');
    saveTenantProfile(
        {
            contactName: form.contactName.trim(),
            phone: form.phone.trim(),
            email: form.email.trim(),
        },
        () => pushToast('Profile updated', t.value.contactName, 'emerald'),
        (m) => pushToast(m, undefined, 'amber'),
    );
};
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

const cardCls =
    'overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
const field =
    'h-12 w-full rounded-xl bg-[#e9eaee] pr-4 pl-11 text-[16px] outline-none transition-colors focus:bg-[#e1e3e8] placeholder:text-[#5c5f66]';
const label = 'mb-1.5 block text-[13px] font-medium text-[#44474e]';
const ico =
    'pointer-events-none absolute top-1/2 left-3.5 size-[18px] -translate-y-1/2 text-[#737373]';
const tile =
    'w-[calc((100%-0.625rem)/2)] min-w-0 shrink-0 snap-start rounded-2xl border border-black/10 p-3.5';
</script>

<template>
    <MPage :title="$t('My profile')">
        <template #trailing>
            <button :aria-label="$t('Sign out')" @click="signOut">
                <LogOut :size="21" />
            </button>
        </template>

        <div class="flex flex-col gap-3 px-4 pb-4">
            <!-- Identity -->
            <section class="flex items-center gap-4 px-1 pt-1">
                <div class="relative shrink-0">
                    <AvatarInitialsComponent
                        :name="t.contactName"
                        size="xl"
                        variant="solid"
                    />
                    <span
                        class="absolute right-0.5 bottom-0.5 size-3.5 rounded-full border-2 border-[#f5f5f7] bg-emerald-500"
                    />
                </div>
                <div class="min-w-0 flex-1">
                    <h1
                        class="text-[21px] leading-6 font-bold tracking-tight break-words"
                    >
                        {{ t.contactName }}
                    </h1>
                    <p
                        class="mt-0.5 text-[13px] leading-5 break-words text-[#737373]"
                    >
                        {{ t.phone }}
                    </p>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        <span
                            class="inline-flex h-6 items-center gap-1.5 rounded-full bg-white px-2.5 text-[12px] font-medium ring-1 ring-black/10"
                            ><i class="size-1.5 rounded-full bg-[#0071e3]" />{{
                                $t('Tenant')
                            }}</span
                        >
                        <span
                            class="inline-flex h-6 items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 text-[12px] font-medium text-emerald-700"
                            ><i
                                class="size-1.5 rounded-full bg-emerald-500"
                            />{{ $t('Active') }}</span
                        >
                    </div>
                </div>
            </section>

            <!-- Tabs -->
            <div
                role="tablist"
                class="-mx-4 flex border-b border-[#e5e5e5] px-2"
            >
                <button
                    v-for="x in TABS"
                    :key="x[0]"
                    role="tab"
                    :aria-selected="tab === x[0]"
                    class="m-ripple relative flex h-12 flex-1 items-center justify-center gap-1.5 text-[14px] font-medium transition-colors"
                    :class="tab === x[0] ? 'text-[#0071e3]' : 'text-[#737373]'"
                    @click="tab = x[0]"
                >
                    {{ $t(x[1])
                    }}<span
                        v-if="x[0] === 'activity'"
                        class="text-[12px] tabular-nums"
                        :class="
                            tab === 'activity'
                                ? 'text-[#0071e3]'
                                : 'text-[#a3a3a3]'
                        "
                        >{{ activity.length }}</span
                    >
                    <i
                        v-if="tab === x[0]"
                        class="absolute inset-x-3 bottom-0 h-[3px] rounded-t-full bg-[#0071e3]"
                    />
                </button>
            </div>

            <!-- Info -->
            <template v-if="tab === 'info'">
                <dl
                    :class="cardCls"
                    class="divide-y divide-[#f0f0f2] text-[13.5px]"
                >
                    <a
                        :href="`mailto:${t.email}`"
                        class="flex items-center gap-3 px-4 py-3"
                        ><Mail
                            :size="17"
                            class="shrink-0 text-[#737373]"
                        /><span class="min-w-0 break-all text-[#0071e3]">{{
                            t.email
                        }}</span></a
                    >
                    <a
                        :href="`tel:${t.phone}`"
                        class="flex items-center gap-3 px-4 py-3"
                        ><Phone
                            :size="17"
                            class="shrink-0 text-[#737373]"
                        /><span class="tabular-nums">{{ t.phone }}</span></a
                    >
                    <div
                        class="flex items-center justify-between gap-3 px-4 py-3"
                    >
                        <dt class="text-[#737373]">
                            {{ $t('Member since :a', { a: '' }) }}
                        </dt>
                        <dd class="font-medium tabular-nums">
                            {{ formatStart(t.joinedDate, t.joinedUnknown) }}
                        </dd>
                    </div>
                </dl>

                <!-- Key facts -->
                <div
                    class="-mx-4 flex snap-x snap-mandatory scroll-px-4 [scrollbar-width:none] gap-2.5 overflow-x-auto px-4 pb-1 [&::-webkit-scrollbar]:hidden"
                >
                    <div :class="tile">
                        <p class="truncate text-[12.5px] text-[#737373]">
                            {{ $t('Shops') }}
                        </p>
                        <p
                            class="mt-0.5 text-[20px] leading-7 font-bold text-[#0071e3] tabular-nums"
                        >
                            {{ tenantShops.length }}
                        </p>
                    </div>
                    <div :class="tile">
                        <p class="truncate text-[12.5px] text-[#737373]">
                            {{ $t('Monthly rent') }}
                        </p>
                        <p
                            class="mt-0.5 truncate text-[18px] leading-7 font-bold tabular-nums"
                        >
                            {{ formatFCFA(rent) }}
                        </p>
                    </div>
                    <div :class="tile">
                        <p class="truncate text-[12.5px] text-[#737373]">
                            {{ $t('Balance owed') }}
                        </p>
                        <p
                            class="mt-0.5 truncate text-[18px] leading-7 font-bold tabular-nums"
                            :class="
                                tenantBalanceOwed
                                    ? 'text-[#e11d48]'
                                    : 'text-[#16a34a]'
                            "
                        >
                            {{ formatFCFA(tenantBalanceOwed) }}
                        </p>
                    </div>
                    <div :class="tile">
                        <p class="truncate text-[12.5px] text-[#737373]">
                            {{ $t('Total paid') }}
                        </p>
                        <p
                            class="mt-0.5 truncate text-[18px] leading-7 font-bold tabular-nums"
                        >
                            {{ formatFCFA(paid) }}
                        </p>
                    </div>
                </div>

                <dl
                    :class="cardCls"
                    class="divide-y divide-[#f0f0f2] text-[13.5px]"
                >
                    <div class="flex justify-between gap-3 px-4 py-3">
                        <dt class="text-[#737373]">{{ $t('Full name') }}</dt>
                        <dd class="text-right font-medium">
                            {{ t.contactName }}
                        </dd>
                    </div>
                    <div
                        v-if="t.businessName"
                        class="flex justify-between gap-3 px-4 py-3"
                    >
                        <dt class="text-[#737373]">{{ $t('Company') }}</dt>
                        <dd class="text-right font-medium">
                            {{ t.businessName }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3 px-4 py-3">
                        <dt class="text-[#737373]">{{ $t('Category') }}</dt>
                        <dd class="text-right font-medium">{{ $tr(t.category) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3 px-4 py-3">
                        <dt class="text-[#737373]">{{ $t('Shops') }}</dt>
                        <dd class="text-right font-medium">
                            {{
                                tenantShops.map((x) => x.code).join(' · ') ||
                                '—'
                            }}
                        </dd>
                    </div>
                </dl>
            </template>

            <!-- Activity -->
            <template v-else-if="tab === 'activity'">
                <div
                    class="flex h-12 items-center gap-3 rounded-xl bg-[#e9eaee] pr-3 pl-4 transition-colors focus-within:bg-[#e1e3e8]"
                >
                    <Search
                        :size="18"
                        :stroke-width="2.2"
                        class="shrink-0 text-[#44474e]"
                    />
                    <input
                        v-model="search"
                        :placeholder="$t('Search activity…')"
                        class="min-w-0 flex-1 bg-transparent text-[16px] outline-none placeholder:text-[#5c5f66]"
                    />
                    <button
                        v-if="search"
                        type="button"
                        class="grid size-5 place-items-center rounded-full bg-[#44474e]/20"
                        :aria-label="$t('Clear')"
                        @click="search = ''"
                    >
                        <X :size="12" :stroke-width="2.8" />
                    </button>
                </div>
                <div
                    class="no-scrollbar -mx-4 flex gap-1.5 overflow-x-auto px-4"
                >
                    <button
                        v-for="k in KINDS"
                        :key="k[0]"
                        class="h-8 shrink-0 rounded-full px-3.5 text-[13px] font-medium transition"
                        :class="
                            kind === k[0]
                                ? 'bg-[#0071e3] text-white'
                                : 'bg-white text-[#44474e] ring-1 ring-black/10'
                        "
                        @click="kind = k[0]"
                    >
                        {{ $t(k[1]) }}
                    </button>
                </div>
                <div v-if="filtered.length" :class="cardCls" class="px-4 pb-4">
                    <section v-for="g in grouped" :key="g.label" class="pt-4">
                        <h3
                            class="mb-2.5 text-[11.5px] font-semibold tracking-wide text-[#737373] uppercase"
                        >
                            {{ $tr(g.label) }}
                        </h3>
                        <ol>
                            <li
                                v-for="(a, i) in g.items"
                                :key="a.key"
                                class="relative flex gap-3 pb-3.5 last:pb-0"
                            >
                                <span
                                    v-if="i < g.items.length - 1"
                                    class="absolute top-9 left-4 h-[calc(100%-26px)] w-px bg-[#e5e5e5]"
                                />
                                <span
                                    class="grid size-8 shrink-0 place-items-center rounded-full"
                                    :class="a.tint"
                                    ><component :is="a.icon" :size="16"
                                /></span>
                                <div class="min-w-0 flex-1 pt-0.5">
                                    <p
                                        class="min-w-0 text-[13.5px] break-words"
                                    >
                                        <b class="font-semibold">{{
                                            $t(a.action)
                                        }}</b>
                                        ·
                                        <span
                                            class="font-medium text-[#0071e3]"
                                            >{{ $tr(a.title) }}</span
                                        >
                                    </p>
                                    <p
                                        class="mt-0.5 text-[12px] leading-4 break-words text-[#737373]"
                                    >
                                        {{ $tr(a.detail) }}
                                    </p>
                                </div>
                            </li>
                        </ol>
                    </section>
                </div>
                <div
                    v-else
                    class="grid place-items-center gap-1 px-8 py-10 text-center"
                >
                    <p class="text-[15px] font-bold">
                        {{ $t('No matching activity') }}
                    </p>
                    <p class="text-[12.5px] text-[#737373]">
                        {{ $t('Try a different search phrase or filter.') }}
                    </p>
                </div>
                <MPager
                    v-if="filtered.length > PER"
                    :page="page"
                    :pages="pages"
                    :from="from"
                    :to="to"
                    :total="filtered.length"
                    @go="page = $event"
                />
            </template>

            <!-- Account -->
            <form
                v-else-if="tab === 'account'"
                :class="cardCls"
                class="space-y-4 p-4"
                @submit.prevent="saveProfile"
            >
                <div>
                    <h2 class="text-[15px] font-bold">
                        {{ $t('My information') }}
                    </h2>
                    <p class="mt-0.5 text-[12.5px] leading-5 text-[#737373]">
                        {{
                            $t(
                                'Update how your contact details appear to the administration.',
                            )
                        }}
                    </p>
                </div>
                <div v-if="t.businessName">
                    <label :class="label" for="pf-biz">{{
                        $t('Company')
                    }}</label>
                    <div class="relative">
                        <Briefcase :class="ico" /><input
                            id="pf-biz"
                            :value="t.businessName"
                            disabled
                            :class="field"
                            class="opacity-60"
                        />
                    </div>
                </div>
                <div>
                    <label :class="label" for="pf-name">{{
                        $t('Full name')
                    }}</label>
                    <div class="relative">
                        <UserIcon :class="ico" /><input
                            id="pf-name"
                            v-model="form.contactName"
                            :class="field"
                            required
                        />
                    </div>
                </div>
                <div>
                    <label :class="label" for="pf-email">{{
                        $t('Email address')
                    }}</label>
                    <div class="relative">
                        <Mail :class="ico" /><input
                            id="pf-email"
                            v-model="form.email"
                            type="email"
                            inputmode="email"
                            :class="field"
                            required
                        />
                    </div>
                </div>
                <div>
                    <label :class="label" for="pf-phone">{{
                        $t('Phone number')
                    }}</label>
                    <div class="relative">
                        <Phone :class="ico" /><input
                            id="pf-phone"
                            v-model="form.phone"
                            type="tel"
                            :class="field"
                        />
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-2 pt-1">
                    <button
                        type="button"
                        class="m-ripple h-12 rounded-xl bg-white text-[15px] font-semibold ring-1 ring-black/10 active:bg-black/5"
                        @click="resetForm"
                    >
                        {{ $t('Reset') }}
                    </button>
                    <button
                        type="submit"
                        class="m-ripple h-12 rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white active:bg-[#0062c4]"
                    >
                        {{ $t('Save profile') }}
                    </button>
                </div>
                <p class="text-[12px] leading-5 text-[#a3a3a3]">
                    {{
                        $t(
                            'Company and category are managed by the administration.',
                        )
                    }}
                </p>
            </form>

            <!-- Security -->
            <template v-else>
                <form
                    :class="cardCls"
                    class="space-y-4 p-4"
                    @submit.prevent="savePw"
                >
                    <div>
                        <h2 class="text-[15px] font-bold">
                            {{ $t('Change password') }}
                        </h2>
                        <p class="mt-0.5 text-[12.5px] text-[#737373]">
                            {{ $t('Use at least 8 characters.') }}
                        </p>
                    </div>
                    <p
                        v-if="pwError"
                        role="alert"
                        class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-[12.5px] text-rose-700"
                    >
                        {{ pwError }}
                    </p>
                    <div>
                        <label :class="label" for="pw-cur">{{
                            $t('Current password')
                        }}</label>
                        <div class="relative">
                            <Lock :class="ico" /><input
                                id="pw-cur"
                                v-model="pw.current"
                                type="password"
                                autocomplete="current-password"
                                :class="field"
                            />
                        </div>
                    </div>
                    <div>
                        <label :class="label" for="pw-new">{{
                            $t('New password')
                        }}</label>
                        <div class="relative">
                            <KeyRound :class="ico" /><input
                                id="pw-new"
                                v-model="pw.next"
                                type="password"
                                autocomplete="new-password"
                                :class="field"
                                :placeholder="$t('Minimum 8 characters')"
                            />
                        </div>
                    </div>
                    <div>
                        <label :class="label" for="pw-cf">{{
                            $t('Confirm new password')
                        }}</label>
                        <div class="relative">
                            <ShieldCheck :class="ico" /><input
                                id="pw-cf"
                                v-model="pw.confirm"
                                type="password"
                                autocomplete="new-password"
                                :class="field"
                            />
                        </div>
                    </div>
                    <button
                        type="submit"
                        class="m-ripple h-12 w-full rounded-xl bg-[#0071e3] text-[15px] font-semibold text-white active:bg-[#0062c4]"
                    >
                        {{ $t('Update password') }}
                    </button>
                </form>
                <section
                    :class="cardCls"
                    class="flex items-center justify-between gap-3 p-4"
                >
                    <div class="min-w-0">
                        <p class="text-[14px] font-semibold">
                            {{ $t('Active browser session') }}
                        </p>
                        <p
                            class="mt-0.5 text-[12.5px] break-all text-[#737373]"
                        >
                            {{ t.email }}
                        </p>
                    </div>
                    <button
                        class="m-ripple h-10 shrink-0 rounded-xl border border-rose-200 px-3.5 text-[13px] font-semibold text-rose-600 active:bg-rose-50"
                        @click="signOut"
                    >
                        {{ $t('Sign out') }}
                    </button>
                </section>
            </template>
        </div>
    </MPage>
</template>
