<script setup lang="ts">
import { dateLocale } from '@/lib/dateLocale';
import { router } from '@inertiajs/vue3';
import type { ApexOptions } from 'apexcharts';
import {
    Banknote,
    Briefcase,
    Building2,
    Check,
    FileText,
    KeyRound,
    Lock,
    LogOut,
    Mail,
    Phone,
    ReceiptText,
    Search,
    ShieldCheck,
    SlidersHorizontal,
    TriangleAlert,
    User as UserIcon,
    X,
} from '@lucide/vue';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import type { Component } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import { C, baseOptions } from '../../chartTheme';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import { openSheet, signOutNow } from '../nav';
import { profF } from '../profileFilters';
import { actingUser } from '../../access';
import { perms, roles, ROLE_COLOR, users } from '../../usersData';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';
import { firstError } from '../serverData';
import { loadSelf, loadStaff, staffActivity, staffCommission } from '../staffData';
import { monthLabel, STATUS_LABEL } from '../../commissionTypes';

// Desktop "My profile" / user profile: identity, key facts, activity, account form, security, role & access.
const props = defineProps<{ userId?: string }>();
const { pushToast } = useBoutikFlowStore();

// Real data, like the desktop profile page: the user's recorded actions and commission statement.
onMounted(() => void (self.value ? loadSelf() : loadStaff()));
const id = computed(() => props.userId ?? actingUser.value.id);
const self = computed(() => id.value === actingUser.value.id);
const user = computed(
    () => users.find((u) => u.id === id.value) ?? actingUser.value,
);
const role = computed(() => roles.find((r) => r.name === user.value.role));
const fmt = (d: string) =>
    new Date(d).toLocaleDateString(dateLocale(), {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
const signOut = () =>
    openSheet('ActionSheet', {
        title: 'Sign out of BoutikFlow?',
        options: [{ label: 'Sign out', value: 'out', destructive: true }],
        onSelect: () => void signOutNow(),
    });

// ── Activity (deterministic sample per user, same as desktop) ──
type Kind = 'payments' | 'leases' | 'invoices' | 'shops' | 'issues';
const KINDS: Record<Kind, { tint: string; icon: Component }> = {
    payments: { tint: 'bg-emerald-50 text-emerald-600', icon: Banknote },
    invoices: { tint: 'bg-amber-50 text-amber-600', icon: FileText },
    leases: { tint: 'bg-[#0071e3]/10 text-[#0071e3]', icon: ReceiptText },
    shops: { tint: 'bg-indigo-50 text-indigo-600', icon: Building2 },
    issues: { tint: 'bg-rose-50 text-rose-600', icon: TriangleAlert },
};
type Act = {
    kind: Kind;
    action: string;
    title: string;
    detail: string;
    at: string;
};
const activity = computed<Act[]>(() =>
    (staffActivity[user.value.id] ?? []).map((a) => ({ ...a })),
);
const commission = computed(() => staffCommission[user.value.id] ?? null);

const tab = ref<'activity' | 'account' | 'security'>('activity');
const TABS = [
    ['activity', 'Activity'],
    ['account', 'Account'],
    ['security', 'Security'],
] as const;
const search = ref('');
const page = ref(1);
const PER = 8;
const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();
    return activity.value.filter(
        (a) =>
            (profF.kind === 'all' || a.kind === profF.kind) &&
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
watch([() => profF.kind, search], () => {
    page.value = 1;
});
const dayLabel = (iso: string) =>
    new Date(iso).toLocaleDateString(dateLocale(), {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });
const time = (iso: string) =>
    new Date(iso).toLocaleTimeString(dateLocale(), {
        hour: '2-digit',
        minute: '2-digit',
    });
const grouped = computed(() => {
    const g: { label: string; items: Act[] }[] = [];
    for (const a of pageItems.value) {
        const l = dayLabel(a.at);
        const last = g[g.length - 1];
        last?.label === l
            ? last.items.push(a)
            : g.push({ label: l, items: [a] });
    }
    return g;
});

// ── Stats + chart ──
// Actions per week over the last 12 weeks, from the user's recorded activity.
const weeks = computed(() => {
    const now = Date.now();
    const out = Array.from({ length: 12 }, () => 0);
    for (const a of activity.value) {
        const w = Math.floor((now - new Date(a.at).getTime()) / (7 * 86400000));
        if (w >= 0 && w < 12) out[11 - w]++;
    }
    return out;
});
const weekTotal = computed(() => weeks.value.reduce((a, b) => a + b, 0));
const payments = computed(
    () => activity.value.filter((a) => a.kind === 'payments').length,
);
const online = computed(() => user.value.last === new Date().toISOString().slice(0, 10));
const chartOptions = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'bar', height: 130 },
        plotOptions: {
            bar: {
                borderRadius: 4,
                borderRadiusApplication: 'end',
                columnWidth: '58%',
                distributed: true,
            },
        },
        colors: weeks.value.map((_, i) =>
            i === weeks.value.length - 1 ? C.accent : '#bfdbfe',
        ),
        legend: { show: false },
        xaxis: {
            categories: weeks.value.map((_, i) => `W${i + 1}`),
            labels: { show: false },
            axisBorder: { show: false },
            axisTicks: { show: false },
            tooltip: { enabled: false },
        },
        yaxis: { show: false, min: 0 },
        grid: {
            show: false,
            padding: { top: 4, right: 0, bottom: 0, left: 0 },
        },
        tooltip: {
            y: {
                formatter: (v: number) =>
                    `${v} ${v === 1 ? 'action' : 'actions'}`,
            },
        },
    }),
);

// ── Account form ──
const form = reactive({ name: '', title: '', email: '', phone: '' });
const resetForm = () =>
    Object.assign(form, {
        name: user.value.name,
        title: user.value.title,
        email: user.value.email,
        phone: user.value.phone,
    });
resetForm();
const saveProfile = () => {
    if (!form.name.trim()) return pushToast('Enter a name', undefined, 'amber');
    const data = {
        name: form.name.trim(),
        title: form.title.trim(),
        email: form.email.trim(),
        phone: form.phone.trim(),
    };
    router.patch(
        self.value
            ? '/configuration/profile'
            : `/configuration/users/${user.value.id}`,
        data,
        {
            preserveScroll: true,
            onSuccess: () => {
                Object.assign(user.value, data);
                pushToast('Profile updated', form.name, 'emerald');
            },
            onError: (e) => pushToast('Could not save', firstError(e), 'amber'),
        },
    );
};

// ── Password ──
const pw = reactive({ current: '', next: '', confirm: '' });
const pwError = ref('');
const savePw = () => {
    pwError.value = '';
    if (self.value && !pw.current)
        return (pwError.value = 'Enter your current password.');
    if (pw.next.length < 8)
        return (pwError.value = 'Password must be at least 8 characters.');
    if (pw.next !== pw.confirm)
        return (pwError.value = 'Passwords do not match.');
    const done = {
        preserveScroll: true,
        onSuccess: () => {
            Object.assign(pw, { current: '', next: '', confirm: '' });
            pushToast('Password updated', undefined, 'emerald');
        },
        onError: (e: Record<string, string>) => (pwError.value = firstError(e)),
    };
    // Someone else's password: they get it by SMS and choose their own when they sign in.
    if (!self.value) {
        router.patch(
            `/configuration/users/${user.value.id}`,
            {
                name: user.value.name,
                title: user.value.title,
                email: user.value.email,
                phone: user.value.phone,
                password: pw.next,
            },
            done,
        );
        return;
    }
    router.put(
        '/configuration/profile/password',
        {
            current_password: pw.current,
            password: pw.next,
            password_confirmation: pw.confirm,
        },
        done,
    );
};
const toggleActive = () => {
    const u = user.value;
    const active = !u.active;
    router.post(
        '/configuration/users/active',
        { ids: [Number(u.id)], active },
        {
            preserveScroll: true,
            onSuccess: () => {
                u.active = active;
                pushToast(active ? 'User activated' : 'User deactivated', u.name, 'emerald');
            },
            onError: (e) => pushToast('Could not save', firstError(e), 'amber'),
        },
    );
};

const cardCls =
    'overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
const field =
    'h-12 w-full rounded-xl bg-[#e9eaee] pr-4 pl-11 text-[16px] outline-none transition-colors focus:bg-[#e1e3e8] placeholder:text-[#5c5f66]';
const label = 'mb-1.5 block text-[13px] font-medium text-[#44474e]';
const ico =
    'pointer-events-none absolute top-1/2 left-3.5 size-[18px] -translate-y-1/2 text-[#737373]';
</script>

<template>
    <MPage :title="self ? $t('My profile') : user.name">
        <template v-if="self" #trailing>
            <button :aria-label="$t('Sign out')" @click="signOut">
                <LogOut :size="21" />
            </button>
        </template>

        <div class="flex flex-col gap-3 px-4 pb-4">
            <!-- Identity -->
            <section class="flex items-center gap-4 px-1 pt-1">
                <div class="relative shrink-0">
                    <AvatarInitialsComponent
                        :name="user.name"
                        size="xl"
                        variant="solid"
                    />
                    <span
                        class="absolute right-0.5 bottom-0.5 size-3.5 rounded-full border-2 border-[#f5f5f7]"
                        :class="user.active ? 'bg-emerald-500' : 'bg-slate-300'"
                    />
                </div>
                <div class="min-w-0 flex-1">
                    <h1
                        class="text-[21px] leading-6 font-bold tracking-tight break-words"
                    >
                        {{ user.name }}
                    </h1>
                    <p
                        class="mt-0.5 text-[13px] leading-5 break-words text-[#737373]"
                    >
                        {{ user.title }}
                    </p>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        <span
                            class="inline-flex h-6 items-center gap-1.5 rounded-full bg-white px-2.5 text-[12px] font-medium ring-1 ring-black/10"
                            ><i
                                class="size-1.5 rounded-full"
                                :style="{ background: ROLE_COLOR[user.role] }"
                            />{{ user.role }}</span
                        >
                        <span
                            class="inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-medium"
                            :class="
                                user.active
                                    ? 'bg-emerald-50 text-emerald-700'
                                    : 'bg-[#f0f0f2] text-[#737373]'
                            "
                            ><i
                                class="size-1.5 rounded-full"
                                :class="
                                    user.active
                                        ? 'bg-emerald-500'
                                        : 'bg-slate-400'
                                "
                            />{{
                                user.active ? $t('Active') : $t('Inactive')
                            }}</span
                        >
                    </div>
                </div>
            </section>

            <dl
                :class="cardCls"
                class="divide-y divide-[#f0f0f2] text-[13.5px]"
            >
                <a
                    v-if="user.email"
                    :href="`mailto:${user.email}`"
                    class="flex items-center gap-3 px-4 py-3"
                    ><Mail :size="17" class="shrink-0 text-[#737373]" /><span
                        class="min-w-0 break-all text-[#0071e3]"
                        >{{ user.email }}</span
                    ></a
                >
                <a
                    :href="`tel:${user.phone}`"
                    class="flex items-center gap-3 px-4 py-3"
                    ><Phone :size="17" class="shrink-0 text-[#737373]" /><span
                        class="tabular-nums"
                        >{{ user.phone }}</span
                    ></a
                >
                <div class="flex items-center justify-between gap-3 px-4 py-3">
                    <dt class="text-[#737373]">
                        {{ $t('Member since :a', { a: '' }) }}
                    </dt>
                    <dd class="font-medium tabular-nums">
                        {{ fmt(user.joined) }}
                    </dd>
                </div>
            </dl>

            <!-- Key facts (horizontal scroll, like Home) -->
            <div
                class="-mx-4 flex snap-x snap-mandatory scroll-px-4 [scrollbar-width:none] gap-2.5 overflow-x-auto px-4 pb-1 [&::-webkit-scrollbar]:hidden"
            >
                <div
                    class="w-[calc((100%-0.625rem)/2)] min-w-0 shrink-0 snap-start rounded-2xl border border-black/10 p-3.5"
                >
                    <p class="truncate text-[12.5px] text-[#737373]">
                        {{ $t('Actions · 30d') }}
                    </p>
                    <p
                        class="mt-0.5 text-[20px] leading-7 font-bold text-[#0071e3] tabular-nums"
                    >
                        {{ weekTotal }}
                    </p>
                </div>
                <div
                    class="w-[calc((100%-0.625rem)/2)] min-w-0 shrink-0 snap-start rounded-2xl border border-black/10 p-3.5"
                >
                    <p class="truncate text-[12.5px] text-[#737373]">
                        {{ $t('Payments recorded') }}
                    </p>
                    <p
                        class="mt-0.5 text-[20px] leading-7 font-bold tabular-nums"
                    >
                        {{ payments }}
                    </p>
                </div>
                <div
                    class="w-[calc((100%-0.625rem)/2)] min-w-0 shrink-0 snap-start rounded-2xl border border-black/10 p-3.5"
                >
                    <p class="truncate text-[12.5px] text-[#737373]">
                        {{ $t('Permissions') }}
                    </p>
                    <p
                        class="mt-0.5 text-[20px] leading-7 font-bold tabular-nums"
                    >
                        {{ role?.on.filter(Boolean).length }} /
                        {{ perms.length }}
                    </p>
                </div>
                <div
                    class="w-[calc((100%-0.625rem)/2)] min-w-0 shrink-0 snap-start rounded-2xl border border-black/10 p-3.5"
                >
                    <p class="truncate text-[12.5px] text-[#737373]">
                        {{ $t('Last activity') }}
                    </p>
                    <p
                        class="mt-0.5 truncate text-[16px] leading-7 font-bold"
                        :class="online ? 'text-emerald-600' : ''"
                    >
                        {{ online ? $t('Online now') : fmt(user.last) }}
                    </p>
                </div>
            </div>

            <!-- Tabs -->
            <div
                role="tablist"
                class="-mx-4 flex border-b border-[#e5e5e5] px-2"
            >
                <button
                    v-for="t in TABS"
                    :key="t[0]"
                    role="tab"
                    :aria-selected="tab === t[0]"
                    class="m-ripple relative flex h-12 flex-1 items-center justify-center gap-1.5 text-[14px] font-medium transition-colors"
                    :class="tab === t[0] ? 'text-[#0071e3]' : 'text-[#737373]'"
                    @click="tab = t[0]"
                >
                    {{ $t(t[1])
                    }}<span
                        v-if="t[0] === 'activity'"
                        class="text-[12px] tabular-nums"
                        :class="
                            tab === 'activity'
                                ? 'text-[#0071e3]'
                                : 'text-[#a3a3a3]'
                        "
                        >{{ activity.length }}</span
                    >
                    <i
                        v-if="tab === t[0]"
                        class="absolute inset-x-3 bottom-0 h-[3px] rounded-t-full bg-[#0071e3]"
                    />
                </button>
            </div>

            <!-- Commission statement (administrators who receive a share) -->
            <div v-if="commission?.months.length && tab === 'activity'" :class="cardCls" class="mb-3 p-4">
                <h2 class="text-[15px] font-bold">{{ $t('Commission') }}</h2>
                <div v-for="m in commission.months.slice(0, 6)" :key="m.month" class="flex items-center justify-between border-t border-[#f0f0f2] py-2 first:mt-2">
                    <div>
                        <p class="text-[14px] font-medium">{{ monthLabel(m.month) }}</p>
                        <p class="text-[12px] text-[#737373]">{{ m.rate }}% · {{ $t(STATUS_LABEL[m.status]) }}</p>
                    </div>
                    <p class="text-[14px] font-semibold tabular-nums">{{ m.amount.toLocaleString() }} FCFA</p>
                </div>
            </div>

            <!-- ═══ Activity ═══ -->
            <template v-if="tab === 'activity'">
                <div :class="cardCls" class="p-4">
                    <div class="flex items-baseline justify-between gap-2">
                        <div>
                            <h2 class="text-[15px] font-bold">
                                {{ $t('Weekly activity') }}
                            </h2>
                            <p class="text-[12px] text-[#737373]">
                                {{ $t('Last 12 weeks') }}
                            </p>
                        </div>
                        <span
                            class="text-[13px] font-semibold text-[#0071e3] tabular-nums"
                            >{{
                                $t(':a actions', { a: String(weekTotal) })
                            }}</span
                        >
                    </div>
                    <VueApexCharts
                        type="bar"
                        height="130"
                        :options="chartOptions"
                        :series="[{ name: 'Actions', data: weeks }]"
                    />
                </div>

                <div
                    class="flex h-12 items-center gap-3 rounded-xl bg-[#e9eaee] pr-1.5 pl-4 transition-colors focus-within:bg-[#e1e3e8]"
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
                    <button
                        type="button"
                        data-no-ripple
                        class="relative grid size-9 shrink-0 place-items-center rounded-lg transition active:bg-black/10"
                        :class="
                            profF.kind !== 'all'
                                ? 'bg-[#0071e3]/15 text-[#0071e3]'
                                : 'text-[#44474e]'
                        "
                        :aria-label="$t('Filters')"
                        @pointerdown.prevent
                        @click="openSheet('ProfileFilterSheet')"
                    >
                        <SlidersHorizontal :size="18" :stroke-width="2.2" />
                    </button>
                </div>

                <div v-if="filtered.length" :class="cardCls" class="px-4 pb-4">
                    <section v-for="g in grouped" :key="g.label" class="pt-4">
                        <h3
                            class="mb-2.5 text-[11.5px] font-semibold tracking-wide text-[#737373] uppercase"
                        >
                            {{ g.label }}
                        </h3>
                        <ol>
                            <li
                                v-for="(a, i) in g.items"
                                :key="a.at"
                                class="relative flex gap-3 pb-3.5 last:pb-0"
                            >
                                <span
                                    v-if="i < g.items.length - 1"
                                    class="absolute top-9 left-4 h-[calc(100%-26px)] w-px bg-[#e5e5e5]"
                                />
                                <span
                                    class="grid size-8 shrink-0 place-items-center rounded-full"
                                    :class="KINDS[a.kind].tint"
                                    ><component
                                        :is="KINDS[a.kind].icon"
                                        :size="16"
                                /></span>
                                <div class="min-w-0 flex-1 pt-0.5">
                                    <div
                                        class="flex items-baseline justify-between gap-2"
                                    >
                                        <p
                                            class="min-w-0 text-[13.5px] break-words"
                                        >
                                            <b class="font-semibold">{{
                                                a.action
                                            }}</b>
                                            ·
                                            <span
                                                class="font-medium text-[#0071e3]"
                                                >{{ a.title }}</span
                                            >
                                        </p>
                                        <span
                                            class="shrink-0 text-[11.5px] text-[#a3a3a3] tabular-nums"
                                            >{{ time(a.at) }}</span
                                        >
                                    </div>
                                    <p
                                        class="mt-0.5 text-[12px] leading-4 break-words text-[#737373]"
                                    >
                                        {{ a.detail }}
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

            <!-- ═══ Account ═══ -->
            <template v-else-if="tab === 'account'">
                <form
                    :class="cardCls"
                    class="space-y-4 p-4"
                    @submit.prevent="saveProfile"
                >
                    <div>
                        <h2 class="text-[15px] font-bold">
                            {{ $t('Personal information') }}
                        </h2>
                        <p
                            class="mt-0.5 text-[12.5px] leading-5 text-[#737373]"
                        >
                            {{
                                $t(
                                    'Update how the name, job title and contact details appear across the app.',
                                )
                            }}
                        </p>
                    </div>
                    <div>
                        <label :class="label" for="pf-name">{{
                            $t('Full name')
                        }}</label>
                        <div class="relative">
                            <UserIcon :class="ico" /><input
                                id="pf-name"
                                v-model="form.name"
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
                                :placeholder="$t('Optional')"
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
                    <div>
                        <label :class="label" for="pf-title">{{
                            $t('Job title')
                        }}</label>
                        <div class="relative">
                            <Briefcase :class="ico" /><input
                                id="pf-title"
                                v-model="form.title"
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
                            {{ $t('Save changes') }}
                        </button>
                    </div>
                    <p class="text-[12px] leading-5 text-[#a3a3a3]">
                        {{
                            $t(
                                'Role and permissions are managed in Users & User Roles.',
                            )
                        }}
                    </p>
                </form>

                <section :class="cardCls" class="p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-[15px] font-bold">
                            {{ $t('Role & access') }}
                        </h2>
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full bg-[#f0f0f2] px-2.5 py-0.5 text-[12px] font-medium"
                            ><i
                                class="size-1.5 rounded-full"
                                :style="{ background: ROLE_COLOR[user.role] }"
                            />{{ user.role }}</span
                        >
                    </div>
                    <p class="mt-1.5 text-[12.5px] leading-5 text-[#737373]">
                        {{ role?.desc }}
                    </p>
                    <ul class="mt-3 space-y-2">
                        <li
                            v-for="(p, i) in perms"
                            :key="p"
                            class="flex items-center gap-2 text-[13px]"
                            :class="
                                role?.on[i]
                                    ? 'text-[#171717]'
                                    : 'text-[#c4c4c4]'
                            "
                        >
                            <span
                                class="grid size-4 place-items-center rounded-full"
                                :class="
                                    role?.on[i]
                                        ? 'bg-emerald-50 text-emerald-600'
                                        : 'bg-[#f0f0f2]'
                                "
                                ><Check v-if="role?.on[i]" :size="11" /></span
                            >{{ p }}
                        </li>
                    </ul>
                </section>

                <button
                    v-if="!self"
                    class="m-ripple h-12 rounded-xl text-[15px] font-semibold"
                    :class="
                        user.active
                            ? 'bg-rose-50 text-rose-600'
                            : 'bg-[#0071e3] text-white'
                    "
                    @click="toggleActive"
                >
                    {{ user.active ? $t('Deactivate') : $t('Activate') }}
                </button>
            </template>

            <!-- ═══ Security ═══ -->
            <template v-else>
                <form
                    :class="cardCls"
                    class="space-y-4 p-4"
                    @submit.prevent="savePw"
                >
                    <div>
                        <h2 class="text-[15px] font-bold">
                            {{
                                self
                                    ? $t('Change password')
                                    : $t('Set a new password')
                            }}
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
                    <div v-if="self">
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
                                :placeholder="$t('Enter your current password')"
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
                                :placeholder="$t('Re-enter the new password')"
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
                            {{
                                self
                                    ? $t('Active browser session')
                                    : $t('Last sign-in')
                            }}
                        </p>
                        <p
                            class="mt-0.5 text-[12.5px] break-all text-[#737373]"
                        >
                            {{
                                self
                                    ? `Signed in as ${user.email || user.phone}`
                                    : fmt(user.last)
                            }}
                        </p>
                    </div>
                    <button
                        class="m-ripple h-10 shrink-0 rounded-xl border border-rose-200 px-3.5 text-[13px] font-semibold text-rose-600 active:bg-rose-50"
                        @click="
                            self
                                ? signOut()
                                : pushToast(
                                      'Sessions revoked',
                                      undefined,
                                      'indigo',
                                  )
                        "
                    >
                        {{ self ? $t('Sign out') : $t('Revoke all sessions') }}
                    </button>
                </section>
            </template>
        </div>
    </MPage>
</template>
