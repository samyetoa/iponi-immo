<script setup lang="ts">
import { dateLocale } from '@/lib/dateLocale';
import { trans } from 'laravel-vue-i18n';
import {
    Camera,
    Check,
    Lock,
    Maximize2,
    Mail,
    MessageCircle,
    Phone,
    Send,
    Store,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { actingUser, isAdmin } from '../../access';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import MPage from '../MPage.vue';
import MReportHero from '../MReportHero.vue';
import { push } from '../nav';
import { TODAY, formatDate } from '../../shared';
import {
    reports,
    saveComment,
    saveIssue,
    type ReportStatus,
    type Severity,
} from '../../shopLogs';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';
import { users } from '../../usersData';
import { zones } from '../../zonesData';

// Desktop "Issue detail": stage track, conversation, photos, severity, assignee and side cards.
const props = defineProps<{ issueId: string }>();
const { state, getTenantById, pushToast } = useBoutikFlowStore();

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
const ref8 = computed(() =>
    issue.value
        ? issue.value.id.replace(/^rep-/, '').slice(-6).toUpperCase()
        : '',
);

const STAGES: { key: ReportStatus; hint: string; color: string }[] = [
    { key: 'Open', hint: 'Reported', color: '#ef4444' },
    { key: 'In progress', hint: 'Being handled', color: '#f59e0b' },
    { key: 'Resolved', hint: 'Fix confirmed', color: '#16a34a' },
];
const stageIndex = computed(() =>
    Math.max(
        0,
        STAGES.findIndex((s) => s.key === issue.value?.status),
    ),
);
const SEV: Record<Severity, { color: string; bg: string }> = {
    Low: { color: '#525252', bg: '#f0f0f2' },
    Medium: { color: '#b45309', bg: '#fef3c7' },
    High: { color: '#be123c', bg: '#ffe4e6' },
};
const SEVERITIES: { key: Severity; hint: string; color: string }[] = [
    {
        key: 'High',
        hint: 'Safety risk or the shop cannot operate',
        color: '#ef4444',
    },
    {
        key: 'Medium',
        hint: 'Disrupts the tenant, fix within the week',
        color: '#f59e0b',
    },
    { key: 'Low', hint: 'Minor or cosmetic', color: '#9ca3af' },
];

const failed = (m: string) => pushToast(m, undefined, 'amber');
const setSeverity = (sev: Severity) => {
    const x = issue.value;
    if (!x || x.severity === sev) return;
    x.severity = sev;
    saveIssue(x.id, { severity: sev }, failed);
};
const setStage = (st: ReportStatus) => {
    const x = issue.value;
    if (!x || x.status === st) return;
    x.status = st;
    x.resolvedAt = st === 'Resolved' ? TODAY : undefined;
    saveIssue(x.id, { status: st }, failed);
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
    mine?: boolean;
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
            mine: c.by === actingUser.value.id,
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
const report = computed(
    () => messages.value.find((m) => m.key === 'report') ?? null,
);
const chat = computed(() => {
    const l = messages.value.filter((m) => m.key !== 'report');
    return l.map((m, i) => {
        const p = l[i - 1],
            n = l[i + 1];
        const same = (x?: Msg) =>
            !!x &&
            !x.system &&
            !m.system &&
            x.author === m.author &&
            x.at === m.at;
        return {
            ...m,
            day: !p || p.at !== m.at,
            first: !same(p),
            last: !same(n),
        };
    });
});
const noteCount = computed(
    () => (issue.value?.comments ?? []).filter((c) => c.internal).length,
);
const commentCount = computed(() => (issue.value?.comments ?? []).length);

const mode = ref<'public' | 'internal'>('public');
const reply = ref('');
const send = () => {
    const x = issue.value;
    if (!x || !reply.value.trim()) return;
    (x.comments ??= []).push({
        id: `c-${Date.now()}`,
        by: actingUser.value.id,
        text: reply.value.trim(),
        internal: mode.value === 'internal',
        at: new Date().toISOString(),
    });
    saveComment(x.id, reply.value.trim(), mode.value === 'internal', failed);
    reply.value = '';
    pushToast(
        mode.value === 'internal' ? 'Note saved' : 'Comment added',
        x.title,
        'emerald',
    );
};

const staff = computed(() => users.filter((u) => u.active));
const assign = (id: string) => {
    if (issue.value) {
        issue.value.assignedTo = id;
        saveIssue(issue.value.id, { assignedTo: id }, failed);
        pushToast('Issue reassigned', userName(id), 'emerald');
    }
};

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
        label: 'Assigned',
        count: undefined as number | undefined,
    },
    {
        key: 'details',
        label: 'Details',
        count: undefined as number | undefined,
    },
]);
const tab = ref<
    'conversation' | 'photos' | 'severity' | 'assignee' | 'details'
>('conversation');
const viewer = ref<{ list: string[]; i: number } | null>(null);
const H = 'text-[11.5px] font-semibold tracking-wide text-[#737373] uppercase';
</script>

<template>
    <MPage :title="`#${ref8}`">
        <template v-if="issue && shop">
            <div class="space-y-4 px-4 pt-2 pb-8">
                <!-- Hero -->
                <h1
                    class="px-1 text-[20px] leading-tight font-bold tracking-tight break-words"
                >
                    {{ issue.title }}
                </h1>
                <MReportHero
                    :label="
                        issue.resolvedAt
                            ? $t('Time to resolve')
                            : $t('Time open')
                    "
                    :pill="$t(issue.status)"
                    :value="$t(':a days', { a: String(days) })"
                    :context="`${$t('Shop :a', { a: String(shop.code) })} · ${shop.complexName} · ${$t(issue.category)}`"
                    :ring="Math.round(((stageIndex + 1) / STAGES.length) * 100)"
                    :facts="[
                        {
                            label: $t('Severity'),
                            value: $t(issue.severity),
                            tone: SEV[issue.severity].color,
                        },
                        {
                            label: $t('Assigned to'),
                            value: (assignee?.name ?? $t('Unassigned')).split(
                                ' ',
                            )[0],
                        },
                        { label: $t('Comments'), value: commentCount },
                        {
                            label: $t('Photos'),
                            value: issue.photos?.length ?? 0,
                        },
                    ]"
                />

                <!-- Stage track -->
                <section
                    class="grid grid-cols-3 gap-2"
                    role="radiogroup"
                    :aria-label="$t('Issue stage')"
                >
                    <button
                        v-for="(s, i) in STAGES"
                        :key="s.key"
                        role="radio"
                        :aria-checked="issue.status === s.key"
                        :disabled="!isAdmin"
                        class="rounded-xl p-1 text-left"
                        @click="setStage(s.key)"
                    >
                        <span
                            class="block h-1.5 overflow-hidden rounded-full bg-black/[.07]"
                            ><span
                                class="block h-full rounded-full transition-[width] duration-500"
                                :style="{
                                    width: i <= stageIndex ? '100%' : '0%',
                                    background: STAGES[stageIndex].color,
                                }"
                        /></span>
                        <span class="mt-2 flex items-center gap-1.5">
                            <span
                                class="grid size-5 shrink-0 place-items-center rounded-full text-[10.5px] font-bold"
                                :class="
                                    i <= stageIndex
                                        ? 'text-white'
                                        : 'border border-black/15 text-[#a3a3a3]'
                                "
                                :style="
                                    i <= stageIndex
                                        ? {
                                              background:
                                                  i < stageIndex
                                                      ? '#171717'
                                                      : s.color,
                                          }
                                        : undefined
                                "
                                ><Check
                                    v-if="i < stageIndex"
                                    :size="12"
                                    :stroke-width="3"
                                /><template v-else>{{ i + 1 }}</template></span
                            >
                            <span class="min-w-0"
                                ><span
                                    class="block truncate text-[12.5px] font-semibold"
                                    :class="
                                        i === stageIndex ? '' : 'text-[#a3a3a3]'
                                    "
                                    >{{ $t(s.key) }}</span
                                ><span
                                    class="block truncate text-[10.5px] text-[#a3a3a3]"
                                    >{{
                                        i === stageIndex
                                            ? $t('Current stage')
                                            : $t(s.hint)
                                    }}</span
                                ></span
                            >
                        </span>
                    </button>
                </section>

                <button
                    v-if="isAdmin"
                    class="m-ripple flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#0071e3] text-[14px] font-semibold text-white active:bg-[#0062c4]"
                    @click="
                        setStage(
                            issue.status === 'Resolved' ? 'Open' : 'Resolved',
                        )
                    "
                >
                    {{
                        issue.status === 'Resolved'
                            ? $t('Reopen issue')
                            : $t('Resolve issue')
                    }}
                </button>

                <!-- Tabs -->
                <div
                    class="-mx-4 flex overflow-x-auto border-b border-black/10 px-4"
                    role="tablist"
                >
                    <button
                        v-for="t in TABS"
                        :key="t.key"
                        role="tab"
                        :aria-selected="tab === t.key"
                        class="relative flex shrink-0 items-center gap-1.5 px-3 py-3 text-[13.5px] font-semibold"
                        :class="
                            tab === t.key ? 'text-[#0071e3]' : 'text-[#737373]'
                        "
                        @click="tab = t.key as typeof tab"
                    >
                        {{ $t(t.label)
                        }}<span
                            v-if="t.count !== undefined"
                            class="rounded-full bg-black/[.06] px-1.5 text-[11px] tabular-nums"
                            >{{ t.count }}</span
                        >
                        <span
                            v-if="tab === t.key"
                            class="absolute inset-x-2 bottom-0 h-[2.5px] rounded-full bg-[#0071e3]"
                        />
                    </button>
                </div>

                <!-- Conversation (chat) -->
                <section
                    v-if="tab === 'conversation'"
                    class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                >
                    <div
                        class="flex items-center justify-between border-b border-black/[.07] px-4 py-3"
                    >
                        <h3 class="text-[15px] font-bold">
                            {{ $t('Conversation') }}
                        </h3>
                        <span class="text-[12px] text-[#737373]"
                            >{{ commentCount }} {{ $t('comments')
                            }}<template v-if="noteCount">
                                · {{ noteCount }} {{ $t('notes') }}</template
                            ></span
                        >
                    </div>

                    <!-- Original report -->
                    <div
                        v-if="report"
                        class="m-3 rounded-xl bg-[#f6f7f9] p-3.5"
                    >
                        <div class="flex items-center gap-2.5">
                            <AvatarInitialsComponent
                                :name="report.author"
                                size="sm"
                                variant="soft"
                                class="shrink-0"
                            />
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[13.5px] font-semibold">
                                    {{ report.author }}
                                </p>
                                <p class="text-[11.5px] text-[#737373]">
                                    {{ $t('Reported the issue') }} ·
                                    {{ formatDate(report.at) }}
                                </p>
                            </div>
                        </div>
                        <p
                            class="mt-2.5 text-[14px] leading-[22px] break-words whitespace-pre-wrap text-[#2b2d33]"
                        >
                            {{ report.text }}
                        </p>
                        <div
                            v-if="report.photos?.length"
                            class="mt-3 flex gap-2 overflow-x-auto"
                        >
                            <button
                                v-for="(ph, n) in report.photos"
                                :key="n"
                                class="size-20 shrink-0 overflow-hidden rounded-lg ring-1 ring-black/10"
                                @click="viewer = { list: report.photos!, i: n }"
                            >
                                <img
                                    :src="ph"
                                    alt=""
                                    class="size-full object-cover"
                                />
                            </button>
                        </div>
                    </div>

                    <!-- Thread -->
                    <div class="px-3 pt-1 pb-4">
                        <template v-for="m in chat" :key="m.key">
                            <div
                                v-if="m.day"
                                class="my-4 flex items-center gap-3 text-[11px] font-semibold tracking-wide text-[#a3a3a3] uppercase"
                            >
                                <span class="h-px flex-1 bg-black/[.07]" />{{
                                    formatDate(m.at)
                                }}<span class="h-px flex-1 bg-black/[.07]" />
                            </div>
                            <p
                                v-if="m.system"
                                class="my-2 flex items-center justify-center gap-1.5 text-[12px] text-[#8a8a8e]"
                            >
                                <span
                                    class="size-1.5 rounded-full bg-[#c4c6cc]"
                                />{{ $t(m.text) }}
                            </p>
                            <div
                                v-else
                                class="flex items-end gap-2"
                                :class="[
                                    m.mine ? 'flex-row-reverse' : '',
                                    m.first ? 'mt-3' : 'mt-1',
                                ]"
                            >
                                <span v-if="!m.mine" class="w-8 shrink-0"
                                    ><AvatarInitialsComponent
                                        v-if="m.last"
                                        :name="m.author"
                                        size="sm"
                                        variant="solid"
                                /></span>
                                <div
                                    class="flex max-w-[80%] min-w-0 flex-col"
                                    :class="
                                        m.mine ? 'items-end' : 'items-start'
                                    "
                                >
                                    <p
                                        v-if="m.first && !m.mine"
                                        class="mb-1 px-1 text-[12px] font-semibold text-[#525252]"
                                    >
                                        {{ $tr(m.author) }}
                                    </p>
                                    <div
                                        class="px-3.5 py-2.5 text-[14.5px] leading-[21px] break-words whitespace-pre-wrap"
                                        :class="[
                                            m.internal
                                                ? 'bg-[#fff4d6] text-[#5b4300] ring-1 ring-amber-300/60'
                                                : m.mine
                                                  ? 'bg-[#0071e3] text-white'
                                                  : 'bg-[#f1f2f4] text-[#1c1c1e]',
                                            m.mine
                                                ? 'rounded-[20px] ' +
                                                  (m.last
                                                      ? 'rounded-br-[6px]'
                                                      : '')
                                                : 'rounded-[20px] ' +
                                                  (m.last
                                                      ? 'rounded-bl-[6px]'
                                                      : ''),
                                        ]"
                                    >
                                        <span
                                            v-if="m.internal"
                                            class="mb-1 flex items-center gap-1 text-[10.5px] font-bold tracking-wider text-amber-700 uppercase"
                                            ><Lock :size="11" />{{
                                                $t('Internal note')
                                            }}</span
                                        >{{ $tr(m.text) }}
                                    </div>
                                    <p
                                        v-if="m.last"
                                        class="mt-1 px-1 text-[11px] text-[#a3a3a3] tabular-nums"
                                    >
                                        {{ m.time ?? formatDate(m.at) }}
                                    </p>
                                </div>
                            </div>
                        </template>
                        <div
                            v-if="!chat.length"
                            class="grid place-items-center gap-1 py-10 text-center"
                        >
                            <span
                                class="grid size-12 place-items-center rounded-full bg-[#f1f2f4]"
                                ><MessageCircle
                                    :size="22"
                                    class="text-[#8a8a8e]"
                            /></span>
                            <p class="mt-1 text-[14px] font-semibold">
                                {{ $t('No messages yet') }}
                            </p>
                            <p class="text-[12.5px] text-[#737373]">
                                {{ $t('Use the bar below to add an update.') }}
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Photos -->
                <section
                    v-if="tab === 'photos'"
                    class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                >
                    <div
                        class="flex items-center justify-between border-b border-black/[.07] px-4 py-3"
                    >
                        <h3 class="text-[15px] font-bold">
                            {{ $t('Photo evidence') }}
                        </h3>
                        <span class="text-[12px] text-[#737373]"
                            >{{ issue.photos?.length ?? 0 }}
                            {{ $t('photos') }}</span
                        >
                    </div>
                    <div v-if="issue.photos?.length" class="space-y-1.5 p-1.5">
                        <button
                            class="relative block aspect-[4/3] w-full overflow-hidden rounded-xl bg-[#f1f2f4]"
                            @click="viewer = { list: issue.photos!, i: 0 }"
                        >
                            <img
                                :src="issue.photos[0]"
                                alt=""
                                class="size-full object-cover"
                            />
                            <span
                                class="absolute inset-x-0 bottom-0 flex items-center justify-between bg-gradient-to-t from-black/55 to-transparent px-3 pt-8 pb-2.5 text-[12px] font-semibold text-white"
                                ><span>{{ formatDate(issue.at) }}</span
                                ><span class="flex items-center gap-1"
                                    ><Maximize2 :size="13" />{{
                                        $t('View')
                                    }}</span
                                ></span
                            >
                        </button>
                        <div
                            v-if="issue.photos.length > 1"
                            class="grid grid-cols-3 gap-1.5"
                        >
                            <button
                                v-for="(ph, n) in issue.photos.slice(1)"
                                :key="n"
                                class="aspect-square overflow-hidden rounded-lg bg-[#f1f2f4]"
                                :aria-label="
                                    $t('Open photo :a', { a: String(n + 2) })
                                "
                                @click="
                                    viewer = { list: issue.photos!, i: n + 1 }
                                "
                            >
                                <img
                                    :src="ph"
                                    alt=""
                                    class="size-full object-cover"
                                />
                            </button>
                        </div>
                    </div>
                    <div
                        v-else
                        class="grid place-items-center gap-1 px-6 py-12 text-center"
                    >
                        <span
                            class="grid size-14 place-items-center rounded-full bg-[#f1f2f4]"
                            ><Camera :size="24" class="text-[#8a8a8e]"
                        /></span>
                        <p class="mt-2 text-[15px] font-bold">
                            {{ $t('No photos attached') }}
                        </p>
                        <p class="max-w-[28ch] text-[12.5px] text-[#737373]">
                            {{
                                $t(
                                    'Pictures added when the issue was recorded will appear here.',
                                )
                            }}
                        </p>
                    </div>
                </section>

                <!-- Severity -->
                <section v-if="tab === 'severity'" class="space-y-2">
                    <p class="text-[13px] text-[#737373]">
                        {{
                            $t('Sets how quickly this issue should be handled.')
                        }}
                    </p>
                    <div
                        class="divide-y divide-black/[.07] overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                    >
                        <button
                            v-for="p in SEVERITIES"
                            :key="p.key"
                            role="radio"
                            :aria-checked="issue.severity === p.key"
                            class="flex w-full items-center gap-3 p-3.5 text-left"
                            :class="
                                issue.severity === p.key ? 'bg-[#eef5fd]' : ''
                            "
                            @click="setSeverity(p.key)"
                        >
                            <span
                                class="size-2.5 shrink-0 rounded-full"
                                :style="{ background: p.color }"
                            />
                            <span class="min-w-0 flex-1"
                                ><span
                                    class="block text-[14px] font-semibold"
                                    >{{ $t(p.key) }}</span
                                ><span
                                    class="block text-[12px] text-[#737373]"
                                    >{{ $t(p.hint) }}</span
                                ></span
                            >
                            <Check
                                v-if="issue.severity === p.key"
                                :size="18"
                                class="shrink-0 text-[#0071e3]"
                                :stroke-width="2.4"
                            />
                        </button>
                    </div>
                </section>

                <!-- Assignee -->
                <section v-if="tab === 'assignee'" class="space-y-2">
                    <p class="text-[13px] text-[#737373]">
                        {{
                            $t(
                                'Choose who is responsible for fixing this issue. An administrator is the default.',
                            )
                        }}
                    </p>
                    <div
                        class="divide-y divide-black/[.07] overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                    >
                        <button
                            v-for="u in staff"
                            :key="u.id"
                            role="radio"
                            :aria-checked="assignee?.id === u.id"
                            class="flex w-full items-center gap-3 p-3 text-left"
                            :class="assignee?.id === u.id ? 'bg-[#eef5fd]' : ''"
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
                                    class="block truncate text-[14px] font-medium"
                                    >{{ u.name }}</span
                                ><span
                                    class="block truncate text-[12px] text-[#737373]"
                                    >{{ $tr(u.title)
                                    }}<template v-if="u.id === zone?.managerId">
                                        · {{ $t('Zone manager') }}</template
                                    ></span
                                ></span
                            >
                            <Check
                                v-if="assignee?.id === u.id"
                                :size="18"
                                class="shrink-0 text-[#0071e3]"
                                :stroke-width="2.4"
                            />
                        </button>
                    </div>
                </section>

                <!-- Details -->
                <div v-if="tab === 'details'" class="space-y-4">
                    <!-- Side cards -->
                    <section
                        class="rounded-2xl bg-white p-4 shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                    >
                        <h2 :class="H">{{ $t('Shop details') }}</h2>
                        <button
                            class="mt-3 flex w-full items-center gap-3 text-left"
                            @click="push('MShopDetail', { id: shop.id })"
                        >
                            <span
                                class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#0071e3] text-white"
                                ><Store :size="17"
                            /></span>
                            <span class="min-w-0"
                                ><span
                                    class="block truncate text-[14px] font-semibold"
                                    >{{
                                        $t('Shop :a', { a: String(shop.code) })
                                    }}</span
                                ><span
                                    class="block text-[12px] text-[#737373]"
                                    >{{ shop.complexName }}</span
                                ></span
                            >
                        </button>
                        <dl class="mt-3 space-y-2 text-[13px]">
                            <div class="flex justify-between gap-3">
                                <dt class="text-[#737373]">
                                    {{ $t('Floor') }}
                                </dt>
                                <dd class="font-medium">{{ $tr(shop.floor) }}</dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-[#737373]">
                                    {{ $t('Occupant') }}
                                </dt>
                                <dd class="truncate font-medium">
                                    {{ tenant?.contactName ?? $t('Vacant') }}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section
                        v-if="zoneManager"
                        class="rounded-2xl bg-white p-4 shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                    >
                        <h2 :class="H">{{ $t('Zone manager') }}</h2>
                        <div class="mt-3 flex items-center gap-3">
                            <AvatarInitialsComponent
                                :name="zoneManager.name"
                                size="sm"
                                variant="solid"
                                class="shrink-0"
                            />
                            <div class="min-w-0">
                                <p class="truncate text-[14px] font-semibold">
                                    {{ zoneManager.name }}
                                </p>
                                <p class="text-[12px] text-[#737373]">
                                    {{ $tr(zoneManager.title) }}
                                </p>
                            </div>
                        </div>
                        <a
                            :href="`tel:${zoneManager.phone}`"
                            class="mt-3 flex items-center gap-2 text-[13px] text-[#44474e]"
                            ><Phone :size="14" class="text-[#a3a3a3]" />{{
                                zoneManager.phone
                            }}</a
                        >
                        <a
                            :href="`mailto:${zoneManager.email}`"
                            class="mt-1.5 flex items-center gap-2 text-[13px] text-[#0071e3]"
                            ><Mail :size="14" class="text-[#a3a3a3]" /><span
                                class="truncate"
                                >{{ zoneManager.email }}</span
                            ></a
                        >
                    </section>

                    <section
                        class="rounded-2xl bg-white p-4 shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                    >
                        <h2 :class="H">{{ $t('Issue metrics') }}</h2>
                        <dl class="mt-3 space-y-2 text-[13px]">
                            <div class="flex justify-between gap-3">
                                <dt class="text-[#737373]">
                                    {{ $t('Reported') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ formatDate(issue.at) }}
                                </dd>
                            </div>
                            <div
                                v-if="issue.resolvedAt"
                                class="flex justify-between gap-3"
                            >
                                <dt class="text-[#737373]">
                                    {{ $t('Resolved') }}
                                </dt>
                                <dd
                                    class="font-medium text-[#16a34a] tabular-nums"
                                >
                                    {{ formatDate(issue.resolvedAt) }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-[#737373]">
                                    {{ $t('Comments') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ commentCount }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-[#737373]">
                                    {{ $t('Internal notes') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ noteCount }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-[#737373]">
                                    {{ $t('Photos') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ issue.photos?.length ?? 0 }}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section
                        class="rounded-2xl bg-white p-4 shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                    >
                        <h2 :class="H">
                            {{ $t('Other issues on this shop') }}
                        </h2>
                        <ul v-if="others.length" class="mt-3 space-y-1">
                            <li v-for="x in others" :key="x.id">
                                <button
                                    class="flex w-full items-start justify-between gap-3 py-1.5 text-left text-[13px]"
                                    @click="
                                        push('MIssueDetail', { issueId: x.id })
                                    "
                                >
                                    <span class="min-w-0"
                                        ><span
                                            class="block truncate font-medium"
                                            >{{ x.title }}</span
                                        ><span
                                            class="block text-[11.5px] text-[#a3a3a3]"
                                            >{{ $t(x.category) }} ·
                                            {{ formatDate(x.at) }}</span
                                        ></span
                                    ><span
                                        class="mt-1.5 size-2 shrink-0 rounded-full"
                                        :style="{
                                            background: STAGES.find(
                                                (s) => s.key === x.status,
                                            )?.color,
                                        }"
                                    />
                                </button>
                            </li>
                        </ul>
                        <p v-else class="mt-3 text-[12.5px] text-[#a3a3a3]">
                            {{
                                $t(
                                    'No other issue has been logged for this shop.',
                                )
                            }}
                        </p>
                    </section>
                </div>
            </div>

            <!-- Photo viewer -->
            <div
                v-if="viewer"
                class="fixed inset-0 z-[200] grid place-items-center bg-black/90"
                @click="viewer = null"
            >
                <button
                    class="absolute top-4 right-4 grid size-10 place-items-center rounded-full bg-white/15 text-white"
                    :aria-label="$t('Close')"
                    @click.stop="viewer = null"
                >
                    <X :size="20" />
                </button>
                <img
                    :src="viewer.list[viewer.i]"
                    alt=""
                    class="max-h-[85vh] max-w-full object-contain"
                    @click.stop
                />
                <div
                    v-if="viewer.list.length > 1"
                    class="absolute bottom-6 flex gap-1.5"
                >
                    <span
                        v-for="(_, n) in viewer.list"
                        :key="n"
                        class="size-1.5 rounded-full"
                        :class="n === viewer.i ? 'bg-white' : 'bg-white/40'"
                    />
                </div>
            </div>
        </template>
        <template v-if="issue && tab === 'conversation'" #bottom>
            <div
                class="border-t border-black/10 bg-white/95 px-3 pt-2.5 pb-2.5 backdrop-blur"
            >
                <div
                    class="rounded-xl p-1.5 transition-colors"
                    :class="mode === 'public' ? 'bg-[#f1f2f4]' : 'bg-[#fff4d6]'"
                >
                    <textarea
                        v-model="reply"
                        rows="1"
                        :placeholder="
                            mode === 'public'
                                ? $t('Write an update…')
                                : $t('Private note for managers…')
                        "
                        class="block max-h-28 min-h-10 w-full resize-none bg-transparent px-2.5 py-2 text-[15px] leading-5 placeholder:text-[#8a8a8e] focus:outline-none"
                        @keydown.enter.exact.prevent="send"
                    />
                    <div class="flex items-center justify-between px-1 pt-0.5">
                        <div class="flex rounded-lg bg-black/[.06] p-0.5">
                            <button
                                data-no-ripple
                                class="h-7 rounded-md px-3 text-[12px] font-semibold transition"
                                :class="
                                    mode === 'public'
                                        ? 'bg-white shadow-sm'
                                        : 'text-[#737373]'
                                "
                                @click="mode = 'public'"
                            >
                                {{ $t('Comment') }}
                            </button>
                            <button
                                data-no-ripple
                                class="flex h-7 items-center gap-1 rounded-md px-3 text-[12px] font-semibold transition"
                                :class="
                                    mode === 'internal'
                                        ? 'bg-white text-amber-700 shadow-sm'
                                        : 'text-[#737373]'
                                "
                                @click="mode = 'internal'"
                            >
                                <Lock :size="11" />{{ $t('Note') }}
                            </button>
                        </div>
                        <button
                            data-no-ripple
                            :disabled="!reply.trim()"
                            class="grid size-9 place-items-center rounded-full text-white transition disabled:opacity-35"
                            :class="
                                mode === 'public'
                                    ? 'bg-[#0071e3]'
                                    : 'bg-amber-500'
                            "
                            :aria-label="$t('Send')"
                            @click="send"
                        >
                            <Send :size="16" />
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </MPage>
</template>
