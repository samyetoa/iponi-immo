<script setup lang="ts">
import { dateLocale } from '@/lib/dateLocale';
import { trans } from 'laravel-vue-i18n';
import {
    Camera,
    Check,
    ChevronRight,
    Mail,
    Pencil,
    Phone,
    Store,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { actingUser, isAdmin } from './access';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import PhotoLightbox from './PhotoLightbox.vue';
import { TODAY, btnGhost, btnPrimary, card, formatDate } from './shared';
import {
    reports,
    saveComment,
    saveIssue,
    type ReportStatus,
    type Severity,
} from './shopLogs';
import { useBoutikFlowStore } from './useBoutikFlowStore';
import { users } from './usersData';
import { zones } from './zonesData';

const props = defineProps<{ issueId: string }>();
const emit = defineEmits<{ back: []; edit: [id: string] }>();
const { state, getTenantById, shopDetailId, managerTab, pushToast } =
    useBoutikFlowStore();

const EYEBROW =
    'text-[11px] font-medium uppercase tracking-[0.08em] text-slate-400';
const H = 'text-[14.5px] font-semibold tracking-[-0.01em] text-slate-900';

const issue = computed(
    () => reports.find((r) => r.id === props.issueId) ?? null,
);
const shop = computed(
    () => state.shops.find((s) => s.id === issue.value?.shopId) ?? null,
);
const zone = computed(
    () => zones.find((z) => z.id === shop.value?.complexId) ?? null,
);
const zoneManager = computed(
    () => users.find((u) => u.id === zone.value?.managerId) ?? null,
);
const assignee = computed(
    () =>
        users.find(
            (u) => u.id === issue.value?.assignedTo,
        ) ?? null,
);
const reporter = computed(
    () => users.find((u) => u.id === issue.value?.reportedBy) ?? null,
);
const tenant = computed(() =>
    shop.value ? getTenantById(shop.value.tenantId) : null,
);
const others = computed(() =>
    reports
        .filter(
            (r) => r.shopId === issue.value?.shopId && r.id !== issue.value?.id,
        )
        .sort((a, b) => b.at.localeCompare(a.at)),
);
const userName = (id: string) =>
    id.startsWith('tenant:')
        ? (getTenantById(id.slice(7))?.contactName ?? 'Tenant')
        : (users.find((u) => u.id === id)?.name ?? '—');

// ── Stage track (same pattern as the ticket page) ──
const STAGES: {
    key: ReportStatus;
    hint: string;
    bar: string;
    dot: string;
    text: string;
}[] = [
    {
        key: 'Open',
        hint: 'Reported',
        bar: 'bg-rose-500',
        dot: 'bg-rose-500',
        text: 'text-rose-600',
    },
    {
        key: 'In progress',
        hint: 'Being handled',
        bar: 'bg-[#FF9500]',
        dot: 'bg-[#FF9500]',
        text: 'text-amber-700',
    },
    {
        key: 'Resolved',
        hint: 'Fix confirmed',
        bar: 'bg-emerald-500',
        dot: 'bg-emerald-500',
        text: 'text-emerald-700',
    },
];
const stageIndex = computed(() =>
    Math.max(
        0,
        STAGES.findIndex((s) => s.key === issue.value?.status),
    ),
);
const curStage = computed(() => STAGES[stageIndex.value]);
const STAT: Record<ReportStatus, { pill: string; dot: string }> = {
    Open: { pill: 'bg-rose-50 text-rose-700', dot: 'bg-rose-500' },
    'In progress': { pill: 'bg-amber-50 text-amber-800', dot: 'bg-[#FF9500]' },
    Resolved: { pill: 'bg-emerald-50 text-emerald-700', dot: 'bg-emerald-500' },
};
const SEV_PILL: Record<Severity, string> = {
    Low: 'bg-slate-100 text-slate-600',
    Medium: 'bg-amber-50 text-amber-800',
    High: 'bg-rose-50 text-rose-700',
};

const setStage = (st: ReportStatus) => {
    const x = issue.value;
    if (!x || x.status === st) return;
    x.status = st;
    x.resolvedAt = st === 'Resolved' ? TODAY : undefined;
    saveIssue(x.id, { status: st }, (m) => pushToast(m, undefined, 'amber'));
    pushToast(
        st === 'Resolved'
            ? 'Issue resolved'
            : st === 'Open'
              ? 'Issue reopened'
              : 'Issue in progress',
        x.title,
        'emerald',
    );
};
const toggleResolve = () =>
    setStage(issue.value?.status === 'Resolved' ? 'Open' : 'Resolved');

// ── Facts ──
const days = computed(() =>
    issue.value
        ? Math.max(
              0,
              Math.round(
                  (Date.parse(issue.value.resolvedAt ?? TODAY) -
                      Date.parse(issue.value.at)) /
                      86400000,
              ),
          )
        : 0,
);
const ageTone = computed(() =>
    issue.value?.resolvedAt
        ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
        : days.value > 30
          ? 'border-rose-200 bg-rose-50 text-rose-700'
          : days.value > 7
            ? 'border-amber-200 bg-amber-50 text-amber-800'
            : 'border-emerald-200 bg-emerald-50 text-emerald-700',
);
const ageDot = computed(() =>
    issue.value?.resolvedAt
        ? 'bg-emerald-500'
        : days.value > 30
          ? 'bg-rose-500'
          : days.value > 7
            ? 'bg-amber-500'
            : 'bg-emerald-500',
);

// ── Conversation: the original report, system events, then comments / internal notes ──
type Msg = {
    key: string;
    author: string;
    text: string;
    internal: boolean;
    system?: boolean;
    at: string;
    time?: string;
    photos?: string[];
    isReporter?: boolean;
};
const messages = computed<Msg[]>(() => {
    const x = issue.value;
    if (!x) return [];
    const m: Msg[] = [
        {
            key: 'report',
            author: userName(x.reportedBy),
            text: x.detail || 'No details were added.',
            internal: false,
            at: x.at,
            photos: x.photos,
            isReporter: true,
        },
    ];
    if (assignee.value)
        m.push({
            key: 'assigned',
            author: 'System',
            text: trans('Assigned to :a', { a: String(assignee.value.name) }),
            internal: false,
            system: true,
            at: x.at,
        });
    (x.comments ?? []).forEach((c) =>
        m.push({
            key: c.id,
            author: userName(c.by),
            text: c.text,
            internal: c.internal,
            at: c.at.slice(0, 10),
            time:
                c.at.length > 10
                    ? new Date(c.at).toLocaleTimeString(dateLocale(), {
                          hour: '2-digit',
                          minute: '2-digit',
                      })
                    : undefined,
        }),
    );
    if (x.resolvedAt)
        m.push({
            key: 'resolved',
            author: 'System',
            text: 'Marked as resolved',
            internal: false,
            system: true,
            at: x.resolvedAt,
        });
    return m.sort(
        (a, b) =>
            a.at.localeCompare(b.at) || (a.system ? 1 : 0) - (b.system ? 1 : 0),
    );
});
const noteCount = computed(
    () => (issue.value?.comments ?? []).filter((c) => c.internal).length,
);
const commentCount = computed(() => (issue.value?.comments ?? []).length);

const composerMode = ref<'public' | 'internal'>('public');
const replyText = ref('');
const sendReply = () => {
    const x = issue.value;
    if (!x || !replyText.value.trim()) return;
    (x.comments ??= []).push({
        id: `c-${Date.now()}`,
        by: actingUser.value.id,
        text: replyText.value.trim(),
        internal: composerMode.value === 'internal',
        at: new Date().toISOString(),
    });
    saveComment(
        x.id,
        replyText.value.trim(),
        composerMode.value === 'internal',
        (m) => pushToast(m, undefined, 'amber'),
    );
    replyText.value = '';
    pushToast(
        composerMode.value === 'internal' ? 'Note saved' : 'Comment added',
        x.title,
        'emerald',
    );
};

// ── Severity + assignee ──
const SEVERITIES: { key: Severity; hint: string; dot: string }[] = [
    {
        key: 'High',
        hint: 'Safety risk or the shop cannot operate',
        dot: 'bg-rose-500',
    },
    {
        key: 'Medium',
        hint: 'Disrupts the tenant, fix within the week',
        dot: 'bg-amber-500',
    },
    { key: 'Low', hint: 'Minor or cosmetic', dot: 'bg-slate-400' },
];
const setSeverity = (sev: Severity) => {
    const x = issue.value;
    if (!x || x.severity === sev) return;
    x.severity = sev;
    saveIssue(x.id, { severity: sev }, (m) => pushToast(m, undefined, 'amber'));
};
const staff = computed(() => users.filter((u) => u.active));
const assign = (id: string) => {
    if (issue.value) {
        issue.value.assignedTo = id;
        saveIssue(issue.value.id, { assignedTo: id }, (m) =>
            pushToast(m, undefined, 'amber'),
        );
        pushToast('Issue reassigned', userName(id), 'emerald');
    }
};

// ── Tabs with a sliding underline ──
const TABS = computed(() => [
    {
        key: 'conversation',
        label: 'Conversation',
        count: messages.value.length,
    },
    { key: 'photos', label: 'Photos', count: issue.value?.photos?.length ?? 0 },
    {
        key: 'severity',
        label: 'Severity',
        count: undefined as number | undefined,
    },
    {
        key: 'assignee',
        label: 'Assigned to',
        count: undefined as number | undefined,
    },
]);
const tab = ref<'conversation' | 'photos' | 'severity' | 'assignee'>(
    'conversation',
);
const viewer = ref<{ list: string[]; i: number } | null>(null);
const openShop = () => {
    if (!shop.value) return;
    shopDetailId.value = shop.value.id;
    managerTab.value = 'shops';
};
const ref8 = computed(() =>
    issue.value
        ? issue.value.id.replace(/^rep-/, '').slice(-6).toUpperCase()
        : '',
);
</script>

<template>
    <div v-if="issue && shop" class="space-y-6">
        <!-- Header -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav
                :aria-label="$t('Breadcrumb')"
                class="flex min-w-0 items-center gap-2 text-[15px]"
            >
                <span class="text-slate-500">{{ $t('Configuration') }}</span>
                <ChevronRight class="h-4 w-4 shrink-0 text-slate-300" />
                <button
                    class="text-slate-500 transition hover:text-slate-900"
                    @click="emit('back')"
                >
                    {{ $t('Shop issues') }}
                </button>
                <ChevronRight class="h-4 w-4 shrink-0 text-slate-300" />
                <span
                    class="truncate font-mono font-semibold text-slate-900"
                    aria-current="page"
                    >#{{ ref8 }}</span
                >
            </nav>
            <div class="flex flex-wrap items-center gap-2">
                <button :class="btnGhost" class="!rounded-xl" @click="openShop">
                    <Store class="h-4 w-4" />{{ $t('Open shop') }}
                </button>
                <button
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="emit('edit', issue.id)"
                >
                    <Pencil class="h-4 w-4" />{{ $t('Edit') }}
                </button>
                <button
                    v-if="isAdmin"
                    :class="btnPrimary"
                    class="!rounded-xl"
                    @click="toggleResolve"
                >
                    {{
                        issue.status === 'Resolved'
                            ? $t('Reopen issue')
                            : $t('Resolve issue')
                    }}
                </button>
            </div>
        </div>

        <!-- Identity hero -->
        <section class="flex flex-wrap items-center gap-5 pt-1">
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1
                        class="text-[24px] leading-tight font-semibold tracking-[-0.02em] text-slate-900"
                    >
                        {{ issue.title }}
                    </h1>
                    <span
                        class="inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[12px] font-medium"
                        :class="STAT[issue.status].pill"
                        ><i
                            class="h-1.5 w-1.5 rounded-full"
                            :class="STAT[issue.status].dot"
                        />{{ $t(issue.status) }}</span
                    >
                    <span
                        class="inline-flex h-6 items-center rounded-full px-2.5 text-[12px] font-medium"
                        :class="SEV_PILL[issue.severity]"
                        >{{ $t(':a severity', { a: $t(issue.severity) }) }}</span
                    >
                </div>
                <p
                    class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-slate-500"
                >
                    <span class="font-medium text-slate-700">{{
                        $tr(issue.category)
                    }}</span>
                    <span>{{ $t('Shop :a', { a: String(shop.code) }) }} · {{ shop.complexName }}</span>
                    <span>{{
                        $t('Reported :a', { a: String(formatDate(issue.at)) })
                    }} {{ $t('by :a', { a: userName(issue.reportedBy) }) }}</span>
                    <span class="font-mono">#{{ ref8 }}</span>
                </p>
            </div>
            <span
                class="inline-flex h-8 items-center gap-1.5 rounded-full border px-3 text-[11.5px] font-medium"
                :class="ageTone"
                ><span
                    class="h-1.5 w-1.5 animate-pulse rounded-full"
                    :class="ageDot"
                />{{
                    issue.resolvedAt
                        ? $t('Resolved in :a days', { a: String(days) })
                        : $t('Open for :a days', { a: String(days) })
                }}</span
            >
        </section>

        <!-- Stage track -->
        <div class="px-1" role="radiogroup" :aria-label="$t('Issue stage')">
<ol class="grid grid-cols-3 gap-2">
                        <li v-for="(s, i) in STAGES" :key="s.key">
                            <button
                                type="button"
                                role="radio"
                                :aria-checked="issue.status === s.key"
                                :disabled="!isAdmin"
                                class="group block w-full rounded-xl px-1 pt-1 pb-2 text-left"
                                @click="setStage(s.key)"
                            >
                                <span
                                    class="block h-1.5 overflow-hidden rounded-full bg-slate-100"
                                    ><span
                                        class="block h-full rounded-full transition-[width,background-color] duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
                                        :class="curStage.bar"
                                        :style="{
                                            width:
                                                i <= stageIndex ? '100%' : '0%',
                                            transitionDelay: `${i * 70}ms`,
                                        }"
                                /></span>
                                <span class="mt-2.5 flex items-center gap-2">
                                    <span
                                        class="grid h-5 w-5 shrink-0 place-items-center rounded-full text-[10.5px] font-semibold tabular-nums transition-colors"
                                        :class="
                                            i < stageIndex
                                                ? 'bg-slate-900 text-white'
                                                : i === stageIndex
                                                  ? [s.dot, 'text-white']
                                                  : 'border border-slate-200 bg-white text-slate-400 group-hover:border-slate-300'
                                        "
                                        ><Check
                                            v-if="i < stageIndex"
                                            class="h-3 w-3"
                                            stroke-width="3"
                                        /><template v-else>{{
                                            i + 1
                                        }}</template></span
                                    >
                                    <span class="min-w-0">
                                        <span
                                            class="block truncate text-[13px] font-medium"
                                            :class="
                                                i === stageIndex
                                                    ? 'text-slate-900'
                                                    : i < stageIndex
                                                      ? 'text-slate-700'
                                                      : 'text-slate-400 group-hover:text-slate-600'
                                            "
                                            >{{ $t(s.key) }}</span
                                        >
                                        <span
                                            class="block truncate text-[11.5px]"
                                            :class="
                                                i === stageIndex
                                                    ? s.text
                                                    : 'text-slate-400'
                                            "
                                            >{{
                                                i === stageIndex
                                                    ? $t('Current stage')
                                                    : $t(s.hint)
                                            }}</span
                                        >
                                    </span>
                                </span>
                            </button>
                        </li>
                    </ol>
        </div>

        <!-- Key facts strip -->
        <dl class="grid grid-cols-2 border-y border-slate-200/70 lg:grid-cols-4">
            <div class="py-4 pr-6">
                <dt :class="EYEBROW">{{ $t('Assigned to') }}</dt>
                <dd class="mt-1.5 truncate text-[15px] leading-[22px] font-semibold text-slate-900">
                    {{ assignee?.name ?? $t('Unassigned') }}
                </dd>
            </div>
            <div class="border-l border-slate-200/70 px-6 py-4">
                <dt :class="EYEBROW">
                    {{ issue.resolvedAt ? $t('Time to resolve') : $t('Time open') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold tabular-nums"
                    :class="issue.resolvedAt ? 'text-emerald-600' : days > 30 ? 'text-rose-600' : 'text-slate-900'"
                >
                    {{ $t(':a days', { a: String(days) }) }}
                </dd>
            </div>
            <div class="border-t border-slate-200/70 py-4 pr-6 lg:border-t-0 lg:border-l lg:px-6">
                <dt :class="EYEBROW">{{ $t('Updates') }}</dt>
                <dd class="mt-1.5 text-[22px] leading-none font-semibold text-bf-accent tabular-nums">
                    {{ commentCount }}
                </dd>
            </div>
            <div class="border-t border-l border-slate-200/70 px-6 py-4 lg:border-t-0">
                <dt :class="EYEBROW">{{ $t('Evidence') }}</dt>
                <dd class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums">
                    {{ issue.photos?.length ?? 0 }}
                </dd>
            </div>
        </dl>

        <!-- Two columns -->
        <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_310px]">
          <div :class="card" class="min-w-0 self-start overflow-hidden divide-y divide-slate-100">
            <div
                role="tablist"
                :aria-label="$t('Issue workspace')"
                class="flex items-center gap-1 px-3.5"
            >
                <button
                    v-for="t in TABS"
                    :key="t.key"
                    type="button"
                    data-tab
                    role="tab"
                    class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                    :aria-selected="tab === t.key"
                    :class="
                        tab === t.key
                            ? 'text-slate-900'
                            : 'text-slate-500 hover:text-slate-800'
                    "
                    @click="tab = t.key as typeof tab"
                >
                    {{ $t(t.label)
                    }}<span
                        v-if="t.count !== undefined"
                        class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                        >{{ t.count }}</span
                    ><span
                        v-if="tab === t.key"
                        class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                    />
                </button>
            </div>

            <div>
                <div class="min-w-0">
                    <!-- Conversation -->
                    <section v-if="tab === 'conversation'" class="px-6 py-5">
                        <div class="mb-4 flex items-center justify-between">
                            <h3 :class="H">{{ $t('Conversation') }}</h3>
                            <span class="text-[12px] text-slate-400"
                                >{{ noteCount }}
                                {{
                                    $t(
                                        noteCount === 1
                                            ? 'internal note'
                                            : 'internal notes',
                                    )
                                }}</span
                            >
                        </div>
                        <div class="space-y-4">
                            <template v-for="m in messages" :key="m.key">
                                <p
                                    v-if="m.system"
                                    class="flex items-center justify-center gap-3 text-[11.5px] text-slate-400"
                                >
                                    <span class="h-px flex-1 bg-slate-100" />{{
                                        $t(m.text)
                                    }}
                                    · {{ formatDate(m.at)
                                    }}<span class="h-px flex-1 bg-slate-100" />
                                </p>
                                <article
                                    v-else
                                    class="flex gap-3.5 rounded-xl p-4 transition-colors"
                                    :class="
                                        m.internal
                                            ? 'border border-amber-200/80 bg-amber-50/50'
                                            : m.isReporter
                                              ? 'border border-slate-100 bg-white'
                                              : 'border border-slate-100 bg-slate-50/50'
                                    "
                                >
                                    <AvatarInitialsComponent
                                        :name="m.author"
                                        size="sm"
                                        :variant="
                                            m.isReporter ? 'soft' : 'solid'
                                        "
                                        class="mt-0.5 shrink-0"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div
                                            class="flex flex-wrap items-center justify-between gap-2"
                                        >
                                            <div
                                                class="flex flex-wrap items-center gap-2"
                                            >
                                                <span
                                                    class="text-[13.5px] font-semibold text-slate-900"
                                                    >{{ $tr(m.author) }}</span
                                                >
                                                <span
                                                    v-if="m.isReporter"
                                                    class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[10.5px] font-medium text-slate-600"
                                                    >{{ $t('Reporter') }}</span
                                                >
                                                <span
                                                    v-if="m.internal"
                                                    class="inline-flex items-center rounded-full bg-amber-100/80 px-2 py-0.5 text-[10.5px] font-medium text-amber-800"
                                                    >{{
                                                        $t('Internal note')
                                                    }}</span
                                                >
                                            </div>
                                            <span
                                                class="text-[11.5px] text-slate-400 tabular-nums"
                                                >{{ formatDate(m.at)
                                                }}<template v-if="m.time">
                                                    · {{ m.time }}</template
                                                ></span
                                            >
                                        </div>
                                        <div
                                            class="mt-2 text-[13px] leading-relaxed whitespace-pre-wrap text-slate-700"
                                        >
                                            {{ $tr(m.text) }}
                                        </div>
                                        <div
                                            v-if="m.photos?.length"
                                            class="mt-3 flex flex-wrap gap-2"
                                        >
                                            <button
                                                v-for="(ph, n) in m.photos"
                                                :key="n"
                                                type="button"
                                                class="h-16 w-16 overflow-hidden rounded-lg ring-1 ring-slate-200 transition hover:ring-bf-accent"
                                                :aria-label="
                                                    $t('Open photo :a', {
                                                        a: String(n + 1),
                                                    })
                                                "
                                                @click="
                                                    viewer = {
                                                        list: m.photos!,
                                                        i: n,
                                                    }
                                                "
                                            >
                                                <img
                                                    :src="ph"
                                                    alt=""
                                                    class="h-full w-full object-cover"
                                                />
                                            </button>
                                        </div>
                                    </div>
                                </article>
                            </template>
                        </div>

                        <!-- Composer -->
                        <div
                            class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white transition-[border-color,box-shadow] focus-within:border-bf-accent focus-within:shadow-[0_0_0_4px_rgba(0,113,227,0.12)]"
                        >
                            <div
                                class="flex items-center gap-1.5 border-b border-slate-100 bg-slate-50/70 px-3.5 py-2"
                            >
                                <button
                                    type="button"
                                    class="h-7 rounded-xl px-3 text-xs font-medium transition-colors"
                                    :class="
                                        composerMode === 'public'
                                            ? 'bg-bf-accent text-white'
                                            : 'text-slate-600 hover:bg-slate-200/60 hover:text-slate-900'
                                    "
                                    @click="composerMode = 'public'"
                                >
                                    {{ $t('Comment') }}
                                </button>
                                <button
                                    type="button"
                                    class="h-7 rounded-xl px-3 text-xs font-medium transition-colors"
                                    :class="
                                        composerMode === 'internal'
                                            ? 'bg-amber-500 text-white'
                                            : 'text-slate-600 hover:bg-slate-200/60 hover:text-slate-900'
                                    "
                                    @click="composerMode = 'internal'"
                                >
                                    {{ $t('Internal note') }}
                                </button>
                            </div>
                            <textarea
                                v-model="replyText"
                                rows="3"
                                :placeholder="
                                    composerMode === 'public'
                                        ? $t('Add an update for the team…')
                                        : $t(
                                              'Add a private note visible only to managers…',
                                          )
                                "
                                class="w-full resize-none px-4 py-3 text-[13px] text-slate-800 placeholder:text-slate-400 focus:outline-none"
                            />
                            <div
                                class="flex items-center justify-between border-t border-slate-100 bg-slate-50/70 px-3.5 py-2.5"
                            >
                                <span class="text-[11.5px] text-slate-400">{{
                                    $t('Posting as :a', { a: actingUser.name })
                                }}</span>
                                <button
                                    type="button"
                                    :disabled="!replyText.trim()"
                                    class="flex h-8 items-center gap-1.5 rounded-xl px-4 text-xs font-medium text-white transition-colors disabled:opacity-45"
                                    :class="
                                        composerMode === 'public'
                                            ? 'bg-bf-accent hover:bg-bf-accent-hover'
                                            : 'bg-amber-500 hover:bg-amber-600'
                                    "
                                    @click="sendReply"
                                >
                                    {{
                                        composerMode === 'public'
                                            ? $t('Post comment')
                                            : $t('Save note')
                                    }}
                                </button>
                            </div>
                        </div>
                    </section>

                    <!-- Photos -->
                    <section v-if="tab === 'photos'" class="px-6 py-5">
                        <h3 :class="H">{{ $t('Photo evidence') }}</h3>
                        <p class="mt-1 text-[12.5px] text-slate-500">
                            {{
                                $t(
                                    'Pictures attached when the issue was recorded.',
                                )
                            }}
                        </p>
                        <div
                            v-if="issue.photos?.length"
                            class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3"
                        >
                            <button
                                v-for="(ph, n) in issue.photos"
                                :key="n"
                                class="aspect-[4/3] overflow-hidden rounded-xl bg-slate-100 ring-1 ring-slate-200 transition hover:ring-bf-accent"
                                :aria-label="
                                    $t('Open photo :a', { a: String(n + 1) })
                                "
                                @click="viewer = { list: issue.photos!, i: n }"
                            >
                                <img
                                    :src="ph"
                                    alt=""
                                    class="h-full w-full object-cover"
                                />
                            </button>
                        </div>
                        <div
                            v-else
                            class="py-12 text-center text-[13px] text-slate-400"
                        >
                            <Camera
                                class="mx-auto mb-2 h-6 w-6 text-slate-300"
                            />{{
                                $t(
                                    'No photos attached. Use Edit to add evidence.',
                                )
                            }}
                        </div>
                    </section>

                    <!-- Severity -->
                    <section v-if="tab === 'severity'" class="px-6 py-5">
                        <h3 :class="H">{{ $t('Issue severity') }}</h3>
                        <p class="mt-1 text-[12.5px] text-slate-500">
                            {{
                                $t(
                                    'Sets how quickly this issue should be handled.',
                                )
                            }}
                        </p>
                        <div
                            class="mt-4 grid grid-cols-1 gap-2.5 sm:grid-cols-2"
                            role="radiogroup"
                            :aria-label="$t('Issue severity')"
                        >
                            <button
                                v-for="p in SEVERITIES"
                                :key="p.key"
                                type="button"
                                role="radio"
                                :aria-checked="issue.severity === p.key"
                                class="flex items-center gap-3 rounded-xl border p-3.5 text-left transition-colors"
                                :class="
                                    issue.severity === p.key
                                        ? 'border-bf-accent/40 bg-bf-accent/5'
                                        : 'border-slate-100 bg-white hover:border-slate-200'
                                "
                                @click="setSeverity(p.key)"
                            >
                                <span
                                    class="h-2.5 w-2.5 shrink-0 rounded-full"
                                    :class="p.dot"
                                />
                                <span class="min-w-0 flex-1"
                                    ><span
                                        class="block text-[13.5px] font-semibold text-slate-900"
                                        >{{ $t(p.key) }}</span
                                    ><span
                                        class="block text-[12px] text-slate-500"
                                        >{{ $t(p.hint) }}</span
                                    ></span
                                >
                                <Check
                                    v-if="issue.severity === p.key"
                                    class="h-4 w-4 shrink-0 text-bf-accent"
                                    stroke-width="2.4"
                                />
                            </button>
                        </div>
                    </section>

                    <!-- Assignee -->
                    <section v-if="tab === 'assignee'" class="px-6 py-5">
                        <h3 :class="H">{{ $t('Assigned to') }}</h3>
                        <p class="mt-1 text-[12.5px] text-slate-500">
                            {{
                                $t(
                                    'Choose who is responsible for fixing this issue. An administrator is the default.',
                                )
                            }}
                        </p>
                        <div
                            class="mt-4 space-y-2"
                            role="radiogroup"
                            :aria-label="$t('Assigned to')"
                        >
                            <button
                                v-for="u in staff"
                                :key="u.id"
                                type="button"
                                role="radio"
                                :aria-checked="assignee?.id === u.id"
                                class="flex w-full items-center gap-3 rounded-xl border p-3 text-left transition-colors"
                                :class="
                                    assignee?.id === u.id
                                        ? 'border-bf-accent/40 bg-bf-accent/5'
                                        : 'border-slate-100 bg-white hover:border-slate-200'
                                "
                                @click="assign(u.id)"
                            >
                                <AvatarInitialsComponent
                                    :name="u.name"
                                    size="sm"
                                    variant="solid"
                                    class="shrink-0"
                                />
                                <span class="min-w-0 flex-1"
                                    ><span
                                        class="block truncate text-[13.5px] font-medium text-slate-900"
                                        >{{ u.name }}</span
                                    ><span
                                        class="block truncate text-[12px] text-slate-500"
                                        >{{ $tr(u.title)
                                        }}<template
                                            v-if="u.id === zone?.managerId"
                                        >
                                            · {{ $t('Zone manager') }}</template
                                        ></span
                                    ></span
                                >
                                <Check
                                    v-if="assignee?.id === u.id"
                                    class="h-4 w-4 shrink-0 text-bf-accent"
                                    stroke-width="2.4"
                                />
                            </button>
                        </div>
                    </section>
                </div>
            </div>
          </div>

                <!-- Right rail -->
                <aside class="min-w-0 divide-y divide-slate-200/70 lg:sticky lg:top-0 lg:self-start">

                    <section
                        class="py-5"
                    >
                        <h2 :class="EYEBROW" class="mb-3">{{ $t('Shop details') }}</h2>
                        <div class="flex items-center gap-3">
                            <div class="min-w-0">
                                <p
                                    class="truncate text-[13.5px] font-semibold text-slate-900"
                                >
                                    {{
                                        $t('Shop :a', { a: String(shop.code) })
                                    }}
                                </p>
                                <p class="text-[12px] text-slate-500">
                                    {{ shop.complexName }}
                                </p>
                            </div>
                        </div>
                        <dl class="mt-3.5 space-y-2 text-[13px]">
                            <div class="flex justify-between gap-3">
                                <dt class="text-slate-500">
                                    {{ $t('Floor') }}
                                </dt>
                                <dd class="text-slate-900">{{ $tr(shop.floor) }}</dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-slate-500">
                                    {{ $t('Occupant') }}
                                </dt>
                                <dd class="truncate text-slate-900">
                                    {{ tenant?.contactName ?? $t('Vacant') }}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section
                        v-if="zoneManager"
                        class="py-5"
                    >
                        <h2 :class="EYEBROW" class="mb-3">{{ $t('Zone manager') }}</h2>
                        <div class="flex items-center gap-3">
                            <AvatarInitialsComponent
                                :name="zoneManager.name"
                                size="sm"
                                variant="solid"
                                class="shrink-0"
                            />
                            <div class="min-w-0">
                                <p
                                    class="truncate text-[13.5px] font-semibold text-slate-900"
                                >
                                    {{ zoneManager.name }}
                                </p>
                                <p class="text-[12px] text-slate-500">
                                    {{ $tr(zoneManager.title) }}
                                </p>
                            </div>
                        </div>
                        <p
                            class="mt-3 flex items-center gap-2 text-[12.5px] text-slate-600"
                        >
                            <Phone class="h-3.5 w-3.5 text-slate-400" />{{
                                zoneManager.phone
                            }}
                        </p>
                        <p
                            class="mt-1.5 flex items-center gap-2 text-[12.5px] text-slate-600"
                        >
                            <Mail class="h-3.5 w-3.5 text-slate-400" /><a
                                :href="`mailto:${zoneManager.email}`"
                                class="truncate text-bf-accent hover:underline"
                                >{{ zoneManager.email }}</a
                            >
                        </p>
                    </section>

                    <section
                        class="py-5"
                    >
                        <h2 :class="EYEBROW" class="mb-3">{{ $t('Issue metrics') }}</h2>
                        <dl class="mt-3 space-y-2 text-[13px]">
                            <div class="flex justify-between gap-3">
                                <dt class="text-slate-500">
                                    {{ $t('Reported') }}
                                </dt>
                                <dd
                                    class="font-medium text-slate-900 tabular-nums"
                                >
                                    {{ formatDate(issue.at) }}
                                </dd>
                            </div>
                            <div
                                v-if="issue.resolvedAt"
                                class="flex justify-between gap-3"
                            >
                                <dt class="text-slate-500">
                                    {{ $t('Resolved') }}
                                </dt>
                                <dd
                                    class="font-medium text-emerald-600 tabular-nums"
                                >
                                    {{ formatDate(issue.resolvedAt) }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-slate-500">
                                    {{ $t('Comments') }}
                                </dt>
                                <dd
                                    class="font-medium text-slate-900 tabular-nums"
                                >
                                    {{ commentCount }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-slate-500">
                                    {{ $t('Internal notes') }}
                                </dt>
                                <dd
                                    class="font-medium text-slate-900 tabular-nums"
                                >
                                    {{ noteCount }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-slate-500">
                                    {{ $t('Photos') }}
                                </dt>
                                <dd
                                    class="font-medium text-slate-900 tabular-nums"
                                >
                                    {{ issue.photos?.length ?? 0 }}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section
                        class="py-5"
                    >
                        <h2 :class="EYEBROW">
                            {{ $t('Other issues on this shop') }}
                        </h2>
                        <ul v-if="others.length" class="mt-3 space-y-2.5">
                            <li
                                v-for="x in others"
                                :key="x.id"
                                class="flex items-start justify-between gap-3 text-[13px]"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="truncate font-medium text-slate-900"
                                    >
                                        {{ x.title }}
                                    </p>
                                    <p class="text-[11.5px] text-slate-400">
                                        {{ $tr(x.category) }} ·
                                        {{ formatDate(x.at) }}
                                    </p>
                                </div>
                                <span
                                    class="mt-1.5 h-2 w-2 shrink-0 rounded-full"
                                    :class="STAT[x.status].dot"
                                    :title="$t(x.status)"
                                />
                            </li>
                        </ul>
                        <p v-else class="mt-3 text-[12.5px] text-slate-400">
                            {{
                                $t(
                                    'No other issue has been logged for this shop.',
                                )
                            }}
                        </p>
                    </section>
                </aside>
        </div>

        <PhotoLightbox
            v-if="viewer"
            :list="viewer.list"
            :start="viewer.i"
            @close="viewer = null"
        />
    </div>
</template>
