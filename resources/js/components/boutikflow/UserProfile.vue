<script setup lang="ts">
import { dateLocale } from '@/lib/dateLocale';
import type { ApexOptions } from 'apexcharts';
import {
    Banknote,
    Building2,
    Check,
    ChevronRight,
    FileText,
    KeyRound,
    Lock,
    Mail,
    Pencil,
    Phone,
    Search,
    ShieldCheck,
    User as UserIcon,
    Briefcase,
    LogOut,
    ReceiptText,
    Wrench,
} from '@lucide/vue';
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import PaginationComponent from './PaginationComponent.vue';
import { C, baseOptions } from './chartTheme';
import { btnGhost, btnPrimary, card, inputCls } from './shared';
import {
    ROLE_COLOR as DEFAULT_COLOR,
    users,
    type ActivityEntry,
    type AppUser,
    type RoleRow,
} from './usersData';
import { STATUS_PILL, STATUS_LABEL, monthLabel as commissionMonth, type UserCommission } from './commissionTypes';
import { signOut } from './signOut';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

// `user`, `roles`, `perms`, `colors` and `activity` come from the database.
const props = defineProps<{
    userId: string;
    self?: boolean;
    parent?: string;
    user?: AppUser;
    roles?: RoleRow[];
    perms?: string[];
    colors?: Record<string, string>;
    activity?: Act[];
    commission?: UserCommission | null;
}>();
const emit = defineEmits<{ (e: 'back'): void }>();
const { pushToast } = useBoutikFlowStore();

const roles = computed(() => props.roles ?? []);
const perms = computed(() => props.perms ?? []);
const ROLE_COLOR = computed(() => ({ ...DEFAULT_COLOR, ...props.colors }));
const user = computed(
    () => props.user ?? users.find((u) => u.id === props.userId) ?? null,
);
const role = computed(() =>
    roles.value.find((r) => r.name === user.value?.role),
);
const fmt = (d: string) =>
    !d
        ? '—'
        : new Date(d).toLocaleDateString(dateLocale(), {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
          });

// ── Activity (from the activity log) ──
type Kind = 'payments' | 'leases' | 'invoices' | 'shops' | 'issues';
const KINDS: { key: Kind; label: string; tint: string; icon: unknown }[] = [
    {
        key: 'payments',
        label: 'Payments',
        tint: 'bg-emerald-50 text-emerald-600',
        icon: Banknote,
    },
    {
        key: 'invoices',
        label: 'Invoices',
        tint: 'bg-amber-50 text-amber-600',
        icon: FileText,
    },
    {
        key: 'leases',
        label: 'Leases',
        tint: 'bg-bf-accent/10 text-bf-accent',
        icon: ReceiptText,
    },
    {
        key: 'shops',
        label: 'Shops',
        tint: 'bg-indigo-50 text-indigo-600',
        icon: Building2,
    },
    {
        key: 'issues',
        label: 'Issues',
        tint: 'bg-rose-50 text-rose-600',
        icon: Wrench,
    },
];
type Act = ActivityEntry;
/** The user's recorded actions, sent by the server. */
const activity = computed<Act[]>(() => props.activity ?? []);

const mainTab = ref<'activity' | 'commission' | 'account' | 'security'>('activity');
// The commission tab only exists for someone who has a commission rate.
const TABS = computed(() => [
    ['activity', 'Activity'],
    ...(props.commission?.rates.length ? [['commission', 'Commission']] : []),
    ['account', 'Account'],
    ['security', 'Security'],
] as [typeof mainTab.value, string][]);
const comm = computed(() => props.commission ?? { rates: [], months: [] });
const commEarned = computed(() => comm.value.months.reduce((t, m) => t + m.amount, 0));
const commPaid = computed(() => comm.value.months.reduce((t, m) => t + m.paid, 0));
const commPage = ref(1);
const COMM_PER = 8;
const commRows = computed(() => comm.value.months.slice((commPage.value - 1) * COMM_PER, commPage.value * COMM_PER));
const commToday = new Date().toISOString().slice(0, 10);
const rateState = (r: { startsOn: string; endsOn: string | null }) =>
    r.startsOn > commToday ? 'Upcoming' : !r.endsOn || r.endsOn >= commToday ? 'Active' : 'Ended';
const areaFilter = ref<'all' | Kind>('all');
const search = ref('');
const counts = computed(() => {
    const c: Record<string, number> = { all: activity.value.length };
    activity.value.forEach((a) => (c[a.kind] = (c[a.kind] ?? 0) + 1));
    return c;
});
const areaTabs = computed(() => [
    { key: 'all' as const, label: 'All' },
    ...KINDS.filter((k) => counts.value[k.key]),
]);
const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();
    return activity.value.filter(
        (a) =>
            (areaFilter.value === 'all' || a.kind === areaFilter.value) &&
            (!q ||
                `${a.action} ${a.title} ${a.detail}`.toLowerCase().includes(q)),
    );
});
const dayLabel = (iso: string) =>
    new Date(iso).toLocaleDateString(dateLocale(), {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });
const actPage = ref(1);
const ACT_PER = 8;
const actPages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / ACT_PER)),
);
watch([areaFilter, search], () => {
    actPage.value = 1;
});
const pageItems = computed(() =>
    filtered.value.slice(
        (actPage.value - 1) * ACT_PER,
        actPage.value * ACT_PER,
    ),
);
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
const kindOf = (k: Kind) => KINDS.find((x) => x.key === k)!;
const time = (iso: string) =>
    new Date(iso).toLocaleTimeString(dateLocale(), {
        hour: '2-digit',
        minute: '2-digit',
    });
watch(
    () => props.userId,
    () => {
        mainTab.value = 'activity';
        areaFilter.value = 'all';
        search.value = '';
        resetForm();
    },
);

// ── Stats + chart ──
// Recorded actions per week over the last 12 weeks (oldest first).
const weeks = computed(() => {
    const week = 7 * 86400000;
    const counts = Array.from({ length: 12 }, () => 0);
    activity.value.forEach((a) => {
        const ago = Math.floor((Date.now() - Date.parse(a.at)) / week);
        if (ago >= 0 && ago < 12) counts[11 - ago]++;
    });
    return counts;
});
const weekTotal = computed(() => weeks.value.reduce((a, b) => a + b, 0));
const payments = computed(
    () => activity.value.filter((a) => a.kind === 'payments').length,
);
const chartOptions = computed<ApexOptions>(() =>
    baseOptions({
        chart: { type: 'bar', height: 130, sparkline: { enabled: false } },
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
const chartSeries = computed(() => [{ name: 'Actions', data: weeks.value }]);

// ── Account form ──
const form = reactive({ name: '', title: '', email: '', phone: '' });
const resetForm = () => {
    Object.assign(form, {
        name: user.value?.name ?? '',
        title: user.value?.title ?? '',
        email: user.value?.email ?? '',
        phone: user.value?.phone ?? '',
    });
};
resetForm();
const firstError = (e: Record<string, string>) =>
    Object.values(e)[0] ?? 'Something went wrong';
const saveProfile = () => {
    if (!user.value || !form.name.trim()) return;
    const data = {
        name: form.name.trim(),
        title: form.title.trim(),
        email: form.email.trim(),
        phone: form.phone.trim(),
    };
    if (!props.user) {
        Object.assign(user.value, data);
        pushToast('Profile updated', form.name, 'emerald');
        return;
    }
    const url = props.self
        ? '/configuration/profile'
        : `/configuration/users/${user.value.id}`;
    router.patch(url, data, {
        preserveScroll: true,
        onSuccess: () => pushToast('Profile updated', form.name, 'emerald'),
        onError: (e) => pushToast('Could not save', firstError(e), 'amber'),
    });
};

// ── Password form ──
const pw = reactive({ current: '', next: '', confirm: '' });
const pwError = ref('');
const savePw = () => {
    pwError.value = '';
    if (props.self && !pw.current)
        return (pwError.value = 'Enter your current password.');
    if (pw.next.length < 8)
        return (pwError.value = 'Password must be at least 8 characters.');
    if (pw.next !== pw.confirm)
        return (pwError.value = 'Passwords do not match.');
    if (!user.value) return;
    const done = {
        preserveScroll: true,
        onSuccess: () => {
            Object.assign(pw, { current: '', next: '', confirm: '' });
            pushToast('Password updated', undefined, 'emerald');
        },
        onError: (e: Record<string, string>) => (pwError.value = firstError(e)),
    };
    // Someone else's password: they get it by SMS and choose their own when they sign in.
    if (!props.self) {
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
const setActive = () => {
    if (!user.value) return;
    const active = !user.value.active;
    if (!props.user) {
        user.value.active = active;
        pushToast(
            active ? 'User activated' : 'User deactivated',
            user.value.name,
            'emerald',
        );
        return;
    }
    const u = user.value;
    router.post(
        '/configuration/users/active',
        { ids: [Number(u.id)], active },
        {
            preserveScroll: true,
            onSuccess: () =>
                pushToast(
                    active ? 'User activated' : 'User deactivated',
                    u.name,
                    'emerald',
                ),
            onError: (e) => pushToast('Could not save', firstError(e), 'amber'),
        },
    );
};
const lbl = 'mb-1 block text-[12px] font-medium text-slate-600';
const ico =
    'pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400';
</script>

<template>
    <div v-if="user" class="space-y-6">
        <!-- Header -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav
                :aria-label="$t('Breadcrumb')"
                class="flex min-w-0 items-center gap-2 text-[15px]"
            >
                <button
                    v-if="!self"
                    class="text-slate-500 transition hover:text-slate-900"
                    @click="emit('back')"
                >
                    {{ parent ?? $t('Users & User Roles') }}
                </button>
                <span v-else class="text-slate-500">{{
                    $t('Configuration')
                }}</span>
                <ChevronRight class="h-4 w-4 shrink-0 text-slate-300" />
                <span class="font-semibold text-slate-900">{{
                    self ? $t('My profile') : user.name
                }}</span>
            </nav>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="self"
                    :class="btnGhost"
                    class="!rounded-xl !text-rose-600"
                    @click="signOut"
                >
                    <LogOut class="h-4 w-4" />{{ $t('Sign out') }}
                </button>
                <button
                    v-else
                    :class="btnGhost"
                    class="!rounded-xl"
                    :style="user.active ? 'color:#e11d48' : ''"
                    @click="setActive"
                >
                    {{ user.active ? $t('Deactivate') : $t('Activate') }}
                </button>
                <button
                    :class="btnPrimary"
                    class="!rounded-xl"
                    @click="
                        mainTab = mainTab === 'account' ? 'activity' : 'account'
                    "
                >
                    <Pencil class="h-4 w-4" />{{
                        mainTab === 'account'
                            ? $t('View activity')
                            : $t('Edit profile')
                    }}
                </button>
            </div>
        </div>

        <!-- Identity hero -->
        <section class="flex flex-wrap items-center gap-5 pt-1">
            <div class="relative shrink-0">
                <AvatarInitialsComponent
                    :name="user.name"
                    size="xl"
                    variant="solid"
                />
                <span
                    class="absolute right-0.5 bottom-0.5 h-3.5 w-3.5 rounded-full border-2 border-white"
                    :class="user.active ? 'bg-emerald-500' : 'bg-slate-300'"
                />
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1
                        class="text-[24px] leading-tight font-semibold tracking-[-0.02em] text-slate-900"
                    >
                        {{ user.name }}
                    </h1>
                    <span
                        class="inline-flex h-6 items-center gap-1.5 rounded-full bg-slate-100 px-2.5 text-[12px] font-medium text-slate-700"
                        ><i
                            class="h-1.5 w-1.5 rounded-full"
                            :style="{ background: ROLE_COLOR[user.role] }"
                        />{{ user.role }}</span
                    >
                    <span
                        class="inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-medium"
                        :class="
                            user.active
                                ? 'bg-emerald-50 text-emerald-700'
                                : 'bg-slate-100 text-slate-500'
                        "
                        ><i
                            class="h-1.5 w-1.5 rounded-full"
                            :class="
                                user.active ? 'bg-emerald-500' : 'bg-slate-400'
                            "
                        />{{
                            user.active ? $t('Active') : $t('Inactive')
                        }}</span
                    >
                </div>
                <p
                    class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-slate-500"
                >
                    <span class="font-medium text-slate-700">{{
                        user.title
                    }}</span>
                    <a
                        v-if="user.email"
                        :href="`mailto:${user.email}`"
                        class="text-bf-accent hover:underline"
                        >{{ user.email }}</a
                    >
                    <span>{{ user.phone }}</span>
                    <span>{{
                        $t('Member since :a', { a: String(fmt(user.joined)) })
                    }}</span>
                </p>
            </div>
        </section>

        <!-- Key facts strip -->
        <dl
            class="grid grid-cols-2 border-y border-slate-200/70 lg:grid-cols-4"
        >
            <div class="py-4 pr-6">
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Actions · 30d') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-bf-accent tabular-nums"
                >
                    {{ weekTotal }}
                </dd>
            </div>
            <div class="border-l border-slate-200/70 px-6 py-4">
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Payments recorded') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                >
                    {{ payments }}
                </dd>
            </div>
            <div
                class="border-t border-slate-200/70 py-4 pr-6 lg:border-t-0 lg:border-l lg:px-6"
            >
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Permissions') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                >
                    {{ role?.on.filter(Boolean).length }} / {{ perms.length }}
                </dd>
            </div>
            <div
                class="border-t border-l border-slate-200/70 px-6 py-4 lg:border-t-0"
            >
                <dt
                    class="text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase"
                >
                    {{ $t('Last activity') }}
                </dt>
                <dd
                    class="mt-1.5 text-[15px] leading-[22px] font-semibold"
                    :class="
                        user.last === '2026-12-09'
                            ? 'text-emerald-600'
                            : 'text-slate-900'
                    "
                >
                    {{
                        user.last === '2026-12-09'
                            ? $t('Online now')
                            : fmt(user.last)
                    }}
                </dd>
            </div>
        </dl>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_310px]">
            <!-- LEFT: tabbed card -->
            <section :class="card" class="min-w-0 self-start overflow-hidden">
                <div
                    role="tablist"
                    class="flex items-center gap-1 border-b border-slate-100 px-3.5"
                >
                    <button
                        v-for="t in TABS"
                        :key="t[0]"
                        role="tab"
                        class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                        :class="
                            mainTab === t[0]
                                ? 'text-slate-900'
                                : 'text-slate-500 hover:text-slate-800'
                        "
                        @click="mainTab = t[0]"
                    >
                        {{ $t(t[1])
                        }}<span
                            v-if="t[0] === 'activity'"
                            class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                            >{{ activity.length }}</span
                        >
                        <span
                            v-if="mainTab === t[0]"
                            class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                        />
                    </button>
                </div>

                <!-- Activity -->
                <div v-if="mainTab === 'activity'">
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4"
                    >
                        <div class="flex flex-wrap items-center gap-1.5">
                            <button
                                v-for="k in areaTabs"
                                :key="k.key"
                                class="inline-flex h-7 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-medium transition"
                                :class="
                                    areaFilter === k.key
                                        ? 'bg-bf-accent/10 text-bf-accent'
                                        : 'text-slate-500 hover:bg-slate-100 hover:text-slate-800'
                                "
                                @click="areaFilter = k.key"
                            >
                                {{ k.label
                                }}<span
                                    class="text-[11px] tabular-nums opacity-75"
                                    >{{ counts[k.key] ?? 0 }}</span
                                >
                            </button>
                        </div>
                        <div class="relative w-56">
                            <Search :class="ico" /><input
                                v-model="search"
                                :class="inputCls"
                                class="!h-9 !pl-9"
                                :placeholder="$t('Search activity…')"
                            />
                        </div>
                    </div>
                    <div v-if="!filtered.length" class="px-6 py-16 text-center">
                        <p class="text-[14px] font-medium text-slate-800">
                            {{ $t('No matching activity') }}
                        </p>
                        <p class="mt-1 text-[12.5px] text-slate-400">
                            {{ $t('Try a different search phrase or filter.') }}
                        </p>
                    </div>
                    <div v-else class="px-6 pb-6">
                        <section
                            v-for="g in grouped"
                            :key="g.label"
                            class="pt-5"
                        >
                            <h3
                                class="mb-3 text-[11.5px] font-semibold tracking-[0.06em] text-slate-400 uppercase"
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
                                        class="absolute top-9 left-4 h-[calc(100%-26px)] w-px bg-slate-200/80"
                                    />
                                    <span
                                        class="grid h-8 w-8 shrink-0 place-items-center rounded-full"
                                        :class="kindOf(a.kind).tint"
                                        ><component
                                            :is="kindOf(a.kind).icon"
                                            class="h-4 w-4"
                                    /></span>
                                    <div class="min-w-0 flex-1 pt-0.5">
                                        <div
                                            class="flex flex-wrap items-baseline justify-between gap-2"
                                        >
                                            <p
                                                class="text-[13px] text-slate-700"
                                            >
                                                <span
                                                    class="font-medium text-slate-900"
                                                    >{{ a.action }}</span
                                                >
                                                ·
                                                <span
                                                    class="font-medium text-bf-accent"
                                                    >{{ a.title }}</span
                                                >
                                            </p>
                                            <span
                                                class="shrink-0 text-[11.5px] text-slate-400 tabular-nums"
                                                >{{ time(a.at) }}</span
                                            >
                                        </div>
                                        <p
                                            v-if="a.detail"
                                            class="mt-0.5 truncate text-[12px] text-slate-500"
                                        >
                                            {{ a.detail }}
                                        </p>
                                    </div>
                                </li>
                            </ol>
                        </section>
                    </div>
                    <PaginationComponent
                        v-if="filtered.length > ACT_PER"
                        :current-page="actPage"
                        :total-pages="actPages"
                        :total-items="filtered.length"
                        :items-per-page="ACT_PER"
                        @change-page="actPage = $event"
                    />
                </div>

                <!-- Commission -->
                <div v-else-if="mainTab === 'commission'">
                    <div class="grid grid-cols-3 gap-px border-b border-slate-100 bg-slate-100">
                        <div class="bg-white px-6 py-4">
                            <p class="text-[12px] text-slate-500">{{ $t('Commission earned') }}</p>
                            <p class="mt-1 text-[17px] font-semibold tabular-nums">{{ formatFCFA(commEarned) }}</p>
                        </div>
                        <div class="bg-white px-6 py-4">
                            <p class="text-[12px] text-slate-500">{{ $t('Paid so far') }}</p>
                            <p class="mt-1 text-[17px] font-semibold text-emerald-600 tabular-nums">{{ formatFCFA(commPaid) }}</p>
                        </div>
                        <div class="bg-white px-6 py-4">
                            <p class="text-[12px] text-slate-500">{{ $t('Still to receive') }}</p>
                            <p class="mt-1 text-[17px] font-semibold text-amber-600 tabular-nums">{{ formatFCFA(commEarned - commPaid) }}</p>
                        </div>
                    </div>
                    <div class="border-b border-slate-100 px-6 py-4">
                        <h3 class="mb-2 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase">{{ $t('Commission rates') }}</h3>
                        <ul class="space-y-1.5 text-[13px]">
                            <li v-for="r in comm.rates" :key="r.id" class="flex flex-wrap items-center justify-between gap-2">
                                <span><span class="font-semibold tabular-nums">{{ r.rate }}%</span> <span class="text-slate-500">· {{ fmt(r.startsOn) }} → {{ r.endsOn ? fmt(r.endsOn) : $t('No end date') }}</span></span>
                                <span class="text-[12px] text-slate-500">{{ $t(rateState(r)) }}</span>
                            </li>
                        </ul>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase">
                                <tr>
                                    <th class="p-3.5 pl-6 text-left">{{ $t('Month') }}</th>
                                    <th class="p-3.5 text-right">{{ $t('Rate') }}</th>
                                    <th class="p-3.5 text-right">{{ $t('Commission') }}</th>
                                    <th class="p-3.5 text-right">{{ $t('Paid') }}</th>
                                    <th class="p-3.5 pr-6 text-left">{{ $t('Payment status') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="m in commRows" :key="m.month" class="hover:bg-slate-50/70">
                                    <td class="p-3.5 pl-6 font-medium">{{ commissionMonth(m.month) }}</td>
                                    <td class="p-3.5 text-right tabular-nums">{{ m.rate }}%</td>
                                    <td class="p-3.5 text-right tabular-nums">{{ formatFCFA(m.amount) }}</td>
                                    <td class="p-3.5 text-right tabular-nums">{{ formatFCFA(m.paid) }}</td>
                                    <td class="p-3.5 pr-6">
                                        <span class="inline-flex h-6 items-center rounded-full px-2.5 text-[12px] font-medium" :class="STATUS_PILL[m.status]">{{ $t(STATUS_LABEL[m.status]) }}</span>
                                        <span v-if="m.paidAt" class="ml-2 text-xs text-slate-400">{{ fmt(m.paidAt) }}</span>
                                    </td>
                                </tr>
                                <tr v-if="!comm.months.length">
                                    <td colspan="5" class="px-6 py-12 text-center text-slate-400">{{ $t('No commission earned yet.') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <PaginationComponent v-if="comm.months.length > COMM_PER" :current-page="commPage" :total-pages="Math.ceil(comm.months.length / COMM_PER)" :total-items="comm.months.length" :items-per-page="COMM_PER" @change-page="commPage = $event" />
                </div>

                <!-- Account -->
                <form
                    v-else-if="mainTab === 'account'"
                    class="p-6"
                    @submit.prevent="saveProfile"
                >
                    <div class="mb-5">
                        <h2 class="text-[15px] font-semibold text-slate-900">
                            {{ $t('Personal information') }}
                        </h2>
                        <p class="mt-0.5 text-[12.5px] text-slate-500">
                            {{
                                $t(
                                    'Update how the name, job title and contact details appear across the app.',
                                )
                            }}
                        </p>
                    </div>
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <div>
                            <label :class="lbl">{{ $t('Full name') }}</label>
                            <div class="relative">
                                <UserIcon :class="ico" /><input
                                    v-model="form.name"
                                    :class="inputCls"
                                    class="!pl-9"
                                    required
                                />
                            </div>
                        </div>
                        <div>
                            <label :class="lbl">{{
                                $t('Email address')
                            }}</label>
                            <div class="relative">
                                <Mail :class="ico" /><input
                                    v-model="form.email"
                                    type="email"
                                    :class="inputCls"
                                    class="!pl-9"
                                    :placeholder="$t('Optional')"
                                />
                            </div>
                        </div>
                        <div>
                            <label :class="lbl">{{ $t('Phone number') }}</label>
                            <div class="relative">
                                <Phone :class="ico" /><input
                                    v-model="form.phone"
                                    :class="inputCls"
                                    class="!pl-9"
                                />
                            </div>
                        </div>
                        <div>
                            <label :class="lbl">{{ $t('Job title') }}</label>
                            <div class="relative">
                                <Briefcase :class="ico" /><input
                                    v-model="form.title"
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
                            Role and permissions are managed in Users &amp; User
                            Roles.
                        </p>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                class="h-9 rounded-xl border border-slate-200 bg-white px-4 text-[12.5px] font-medium text-slate-700 transition hover:border-slate-300"
                                @click="resetForm"
                            >
                                {{ $t('Reset') }}</button
                            ><button
                                type="submit"
                                :class="btnPrimary"
                                class="!rounded-xl"
                            >
                                {{ $t('Save changes') }}
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Security -->
                <div v-else class="divide-y divide-slate-100">
                    <form class="p-6" @submit.prevent="savePw">
                        <div class="mb-5">
                            <h2
                                class="text-[15px] font-semibold text-slate-900"
                            >
                                {{
                                    self
                                        ? $t('Change password')
                                        : $t('Set a new password')
                                }}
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
                            <div v-if="self">
                                <label :class="lbl">{{
                                    $t('Current password')
                                }}</label>
                                <div class="relative">
                                    <Lock :class="ico" /><input
                                        v-model="pw.current"
                                        type="password"
                                        :class="inputCls"
                                        class="!pl-9"
                                        :placeholder="
                                            $t('Enter your current password')
                                        "
                                    />
                                </div>
                            </div>
                            <div>
                                <label :class="lbl">{{
                                    $t('New password')
                                }}</label>
                                <div class="relative">
                                    <KeyRound :class="ico" /><input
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
                                <label :class="lbl">{{
                                    $t('Confirm new password')
                                }}</label>
                                <div class="relative">
                                    <ShieldCheck :class="ico" /><input
                                        v-model="pw.confirm"
                                        type="password"
                                        :class="inputCls"
                                        class="!pl-9"
                                        :placeholder="
                                            $t('Re-enter the new password')
                                        "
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
                            <p class="text-[13px] font-medium text-slate-900">
                                {{
                                    self
                                        ? $t('Active browser session')
                                        : $t('Last sign-in')
                                }}
                            </p>
                            <p class="mt-0.5 text-[12px] text-slate-500">
                                {{
                                    self
                                        ? `Signed in as ${user.email || user.phone}`
                                        : fmt(user.last)
                                }}
                            </p>
                        </div>
                        <button
                            class="h-8 rounded-xl border border-rose-200 bg-white px-3.5 text-[12px] font-medium text-rose-600 transition hover:bg-rose-50"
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
                            {{
                                self
                                    ? $t('Sign out of this device')
                                    : $t('Revoke all sessions')
                            }}
                        </button>
                    </div>
                </div>
            </section>

            <!-- RIGHT: rail -->
            <aside
                class="min-w-0 divide-y divide-slate-200/70 lg:sticky lg:top-0 lg:self-start"
            >
                <section class="pb-5">
                    <div class="mb-2 flex items-baseline justify-between gap-2">
                        <div>
                            <h2
                                class="text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                            >
                                {{ $t('Weekly activity') }}
                            </h2>
                            <p class="mt-0.5 text-[11.5px] text-slate-500">
                                {{ $t('Last 12 weeks') }}
                            </p>
                        </div>
                        <span
                            class="text-[12.5px] font-semibold text-bf-accent tabular-nums"
                            >{{
                                $t(':a actions', { a: String(weekTotal) })
                            }}</span
                        >
                    </div>
                    <VueApexCharts
                        type="bar"
                        height="130"
                        :options="chartOptions"
                        :series="chartSeries"
                    />
                </section>
                <section class="py-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Recent items') }}
                    </h2>
                    <div class="divide-y divide-slate-200/70">
                        <div
                            v-for="a in activity.slice(0, 4)"
                            :key="a.at"
                            class="flex items-start justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
                        >
                            <div class="min-w-0">
                                <p
                                    class="truncate text-[12.5px] font-medium text-slate-800"
                                >
                                    {{ a.title }}
                                </p>
                                <p
                                    class="mt-0.5 truncate text-[11px] text-slate-400"
                                >
                                    {{ a.action }}
                                </p>
                            </div>
                            <span
                                class="shrink-0 text-[11px] font-medium text-slate-400 tabular-nums"
                                >{{
                                    new Date(a.at).toLocaleDateString(
                                        dateLocale(),
                                        { day: 'numeric', month: 'short' },
                                    )
                                }}</span
                            >
                        </div>
                    </div>
                </section>
                <section class="pt-5">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2
                            class="text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                        >
                            Role &amp; access
                        </h2>
                        <span
                            class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-700"
                            >{{ user.role }}</span
                        >
                    </div>
                    <p class="mb-3 text-[12px] leading-relaxed text-slate-500">
                        {{ role?.desc }}
                    </p>
                    <ul class="space-y-2">
                        <li
                            v-for="(p, i) in perms"
                            :key="p"
                            class="flex items-center gap-2 text-[12.5px]"
                            :class="
                                role?.on[i]
                                    ? 'text-slate-800'
                                    : 'text-slate-300'
                            "
                        >
                            <span
                                class="grid h-4 w-4 place-items-center rounded-full"
                                :class="
                                    role?.on[i]
                                        ? 'bg-emerald-50 text-emerald-600'
                                        : 'bg-slate-100'
                                "
                                ><Check
                                    v-if="role?.on[i]"
                                    class="h-3 w-3" /></span
                            >{{ p }}
                        </li>
                    </ul>
                </section>
            </aside>
        </div>
    </div>
</template>
