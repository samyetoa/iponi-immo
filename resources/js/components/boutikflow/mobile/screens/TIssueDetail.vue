<script setup lang="ts">
import { Camera, Check, MessageCircle, Send, Store, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import MPage from '../MPage.vue';
import MReportHero from '../MReportHero.vue';
import { push, vibrate } from '../nav';
import { TODAY, formatDate } from '../../shared';
import {
    reports,
    saveTenantComment,
    type ReportStatus,
    type Severity,
} from '../../shopLogs';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';
import { users } from '../../usersData';

// Desktop "Issue on my shop" detail: conversation with the administration, photos and shop details. Tenants can reply but not change the status.
const props = defineProps<{ issueId: string }>();
const { tenantShops, currentTenant, pushToast } = useBoutikFlowStore();

const issue = computed(
    () => reports.find((r) => r.id === props.issueId) ?? null,
);
const shop = computed(
    () => tenantShops.value.find((x) => x.id === issue.value?.shopId) ?? null,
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
        ? 'You'
        : (users.find((u) => u.id === id)?.name ?? 'Administration');
const SEV: Record<Severity, { color: string; bg: string }> = {
    Low: { color: '#525252', bg: '#f0f0f2' },
    Medium: { color: '#b45309', bg: '#fef3c7' },
    High: { color: '#be123c', bg: '#ffe4e6' },
};
const DOT: Record<ReportStatus, string> = {
    Open: '#f43f5e',
    'In progress': '#f59e0b',
    Resolved: '#22c55e',
};
const STAGES: { key: ReportStatus; hint: string; color: string }[] = [
    { key: 'Open', hint: 'Reported', color: '#ef4444' },
    { key: 'In progress', hint: 'Being handled', color: '#f59e0b' },
    { key: 'Resolved', hint: 'Fix confirmed', color: '#16a34a' },
];
const stage = computed(() =>
    Math.max(
        0,
        STAGES.findIndex((s) => s.key === issue.value?.status),
    ),
);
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
const thread = computed(() =>
    (issue.value?.comments ?? []).filter((c) => !c.internal),
);
const mine = (by: string) => by.startsWith('tenant:');

const tab = ref<'conversation' | 'photos' | 'details'>('conversation');
const TABS = computed(() => [
    {
        k: 'conversation' as const,
        l: 'Conversation',
        n: thread.value.length + 1,
    },
    { k: 'photos' as const, l: 'Photos', n: issue.value?.photos?.length ?? 0 },
    { k: 'details' as const, l: 'Details', n: undefined },
]);
const reply = ref('');
const send = () => {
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
    vibrate(6);
    pushToast('Reply sent', x.title, 'emerald');
};
const viewer = ref<string | null>(null);
const card =
    'rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]';
</script>

<template>
    <MPage v-if="issue && shop" :title="$t('Issue')" :large="false">
        <div class="space-y-3 px-4">
            <h1
                class="text-[22px] leading-7 font-bold tracking-tight break-words"
            >
                {{ issue.title }}
            </h1>
            <MReportHero
                :label="
                    issue.resolvedAt ? $t('Time to resolve') : $t('Time open')
                "
                :pill="$t(issue.status)"
                :value="`${days} ${$t(days === 1 ? 'day' : 'days')}`"
                :context="`${$t('Shop')} ${shop.code} · ${shop.complexName} · ${$t(issue.category)}`"
                :ring="Math.round(((stage + 1) / STAGES.length) * 100)"
                :facts="[
                    {
                        label: $t('Severity'),
                        value: $t(issue.severity),
                        tone: SEV[issue.severity].color,
                    },
                    { label: $t('Replies'), value: thread.length },
                    { label: $t('Photos'), value: issue.photos?.length ?? 0 },
                ]"
            />

            <!-- Stage track (read-only for tenants) -->
            <section
                class="grid grid-cols-3 gap-2"
                :aria-label="$t('Issue stage')"
            >
                <div
                    v-for="(s, i) in STAGES"
                    :key="s.key"
                    class="rounded-xl p-1 text-left"
                >
                    <span
                        class="block h-1.5 overflow-hidden rounded-full bg-black/[.07]"
                        ><span
                            class="block h-full rounded-full transition-[width] duration-500"
                            :style="{
                                width: i <= stage ? '100%' : '0%',
                                background: STAGES[stage].color,
                            }"
                    /></span>
                    <span class="mt-2 flex items-center gap-1.5">
                        <span
                            class="grid size-5 shrink-0 place-items-center rounded-full text-[10.5px] font-bold"
                            :class="
                                i <= stage
                                    ? 'text-white'
                                    : 'border border-black/15 text-[#a3a3a3]'
                            "
                            :style="
                                i <= stage
                                    ? {
                                          background:
                                              i < stage ? '#171717' : s.color,
                                      }
                                    : undefined
                            "
                            ><Check
                                v-if="i < stage"
                                :size="12"
                                :stroke-width="3"
                            /><template v-else>{{ i + 1 }}</template></span
                        >
                        <span class="min-w-0"
                            ><span
                                class="block truncate text-[12.5px] font-semibold"
                                :class="i === stage ? '' : 'text-[#a3a3a3]'"
                                >{{ $t(s.key) }}</span
                            ><span
                                class="block truncate text-[10.5px] text-[#a3a3a3]"
                                >{{
                                    i === stage
                                        ? $t('Current stage')
                                        : $t(s.hint)
                                }}</span
                            ></span
                        >
                    </span>
                </div>
            </section>
        </div>

        <div
            role="tablist"
            class="no-scrollbar mt-3 flex overflow-x-auto border-b border-[#e5e5e5]"
        >
            <button
                v-for="t in TABS"
                :key="t.k"
                role="tab"
                :aria-selected="tab === t.k"
                class="m-ripple relative flex h-12 flex-1 shrink-0 items-center justify-center px-4 text-[14px] font-medium whitespace-nowrap transition-colors"
                :class="tab === t.k ? 'text-[#0071e3]' : 'text-[#737373]'"
                @click="tab = t.k"
            >
                {{ $t(t.l)
                }}<span
                    v-if="t.n !== undefined"
                    class="ml-1.5 text-[12px] tabular-nums"
                    :class="tab === t.k ? 'text-[#0071e3]' : 'text-[#a3a3a3]'"
                    >{{ t.n }}</span
                >
                <i
                    v-if="tab === t.k"
                    class="absolute inset-x-3 bottom-0 h-[3px] rounded-t-full bg-[#0071e3]"
                />
            </button>
        </div>

        <div class="px-4 pt-3 pb-4">
            <!-- Conversation -->
            <div
                v-if="tab === 'conversation'"
                :class="card"
                class="space-y-2 p-4"
            >
                <div class="rounded-2xl bg-[#f5f5f7] p-3.5">
                    <p class="text-[12px] font-semibold text-[#737373]">
                        {{ userName(issue.reportedBy) }} ·
                        {{ formatDate(issue.at) }}
                    </p>
                    <p
                        class="mt-1 text-[14px] leading-5 break-words text-[#171717]"
                    >
                        {{ issue.detail || $t('No details were added.') }}
                    </p>
                </div>
                <div
                    v-for="c in thread"
                    :key="c.id"
                    class="flex flex-col"
                    :class="mine(c.by) ? 'items-end' : 'items-start'"
                >
                    <div
                        class="max-w-[85%] rounded-2xl px-3.5 py-2 text-[14px] leading-5"
                        :class="
                            mine(c.by)
                                ? 'rounded-br-md bg-[#0071e3] text-white'
                                : 'rounded-bl-md bg-[#f1f2f4]'
                        "
                    >
                        {{ c.text }}
                    </div>
                    <span class="mt-0.5 px-1 text-[11px] text-[#a3a3a3]"
                        >{{ userName(c.by) }} ·
                        {{ formatDate(c.at.slice(0, 10)) }}</span
                    >
                </div>
                <div
                    v-if="!thread.length"
                    class="flex flex-col items-center py-6 text-center"
                >
                    <MessageCircle :size="26" class="text-[#c4c4c4]" />
                    <p class="mt-1.5 text-[13px] text-[#a3a3a3]">
                        {{ $t('No replies yet.') }}
                    </p>
                </div>
                <p
                    v-if="issue.status === 'Resolved'"
                    class="pt-2 text-center text-[12.5px] text-[#737373]"
                >
                    {{ $t('This issue is resolved.') }}
                </p>
            </div>

            <!-- Photos -->
            <div v-else-if="tab === 'photos'" :class="card" class="p-3">
                <div v-if="issue.photos?.length" class="grid grid-cols-3 gap-2">
                    <button
                        v-for="(p, n) in issue.photos"
                        :key="n"
                        data-no-ripple
                        class="aspect-square overflow-hidden rounded-xl"
                        @click="viewer = p"
                    >
                        <img :src="p" alt="" class="size-full object-cover" />
                    </button>
                </div>
                <div
                    v-else
                    class="flex flex-col items-center py-10 text-center"
                >
                    <Camera :size="28" class="text-[#c4c4c4]" />
                    <p class="mt-1.5 text-[13px] text-[#a3a3a3]">
                        {{ $t('No photos were attached.') }}
                    </p>
                </div>
            </div>

            <!-- Details -->
            <div v-else class="space-y-3">
                <dl
                    :class="card"
                    class="divide-y divide-[#f0f0f2] text-[13.5px]"
                >
                    <div class="flex justify-between gap-3 px-4 py-3">
                        <dt class="text-[#737373]">{{ $t('Severity') }}</dt>
                        <dd>
                            <span
                                class="rounded-full px-2 py-px text-[12px] font-bold"
                                :style="{
                                    color: SEV[issue.severity].color,
                                    background: SEV[issue.severity].bg,
                                }"
                                >{{ $t(issue.severity) }}</span
                            >
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3 px-4 py-3">
                        <dt class="text-[#737373]">{{ $t('Status') }}</dt>
                        <dd class="flex items-center gap-1.5 font-medium">
                            <i
                                class="size-2 rounded-full"
                                :style="{ background: DOT[issue.status] }"
                            />{{ $t(issue.status) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3 px-4 py-3">
                        <dt class="text-[#737373]">{{ $t('Category') }}</dt>
                        <dd class="font-medium">{{ $t(issue.category) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3 px-4 py-3">
                        <dt class="text-[#737373]">{{ $t('Reported') }}</dt>
                        <dd class="font-medium tabular-nums">
                            {{ formatDate(issue.at) }}
                        </dd>
                    </div>
                    <div
                        v-if="issue.resolvedAt"
                        class="flex justify-between gap-3 px-4 py-3"
                    >
                        <dt class="text-[#737373]">{{ $t('Resolved') }}</dt>
                        <dd class="font-medium tabular-nums">
                            {{ formatDate(issue.resolvedAt) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3 px-4 py-3">
                        <dt class="text-[#737373]">{{ $t('Handled by') }}</dt>
                        <dd class="font-medium">
                            {{
                                issue.assignedTo
                                    ? userName(issue.assignedTo)
                                    : $t('Administration')
                            }}
                        </dd>
                    </div>
                </dl>
                <button
                    :class="card"
                    class="m-ripple flex w-full items-center gap-3 p-3.5 text-left"
                    @click="
                        push('MShopDetail', { id: shop.id, tenantView: true })
                    "
                >
                    <span
                        class="grid size-10 shrink-0 place-items-center rounded-xl bg-[#0071e3]/10 text-[#0071e3]"
                        ><Store :size="20"
                    /></span>
                    <span class="min-w-0 flex-1"
                        ><b class="block text-[15px]"
                            >{{ $t('Shop') }} {{ shop.code }}</b
                        ><span
                            class="block truncate text-[12.5px] text-[#737373]"
                            >{{ shop.complexName }} · {{ $tr(shop.floor) }}</span
                        ></span
                    >
                </button>
                <div v-if="others.length" :class="card" class="overflow-hidden">
                    <p
                        class="px-4 pt-3 pb-1 text-[11.5px] font-semibold tracking-wide text-[#737373] uppercase"
                    >
                        {{ $t('Other issues on this shop') }}
                    </p>
                    <button
                        v-for="o in others.slice(0, 4)"
                        :key="o.id"
                        class="m-ripple flex w-full items-center justify-between gap-3 border-t border-[#f0f0f2] px-4 py-2.5 text-left first:border-t-0"
                        @click="push('TIssueDetail', { issueId: o.id })"
                    >
                        <span class="min-w-0"
                            ><span
                                class="block truncate text-[14px] font-medium"
                                >{{ $tr(o.title) }}</span
                            ><span class="text-[12px] text-[#737373]">{{
                                formatDate(o.at)
                            }}</span></span
                        >
                        <span
                            class="flex shrink-0 items-center gap-1.5 text-[12px] font-medium"
                            ><i
                                class="size-2 rounded-full"
                                :style="{ background: DOT[o.status] }"
                            />{{ $t(o.status) }}</span
                        >
                    </button>
                </div>
            </div>
        </div>

        <div
            v-if="viewer"
            class="fixed inset-0 z-50 grid place-items-center bg-black/90 p-4"
            @click="viewer = null"
        >
            <button
                class="absolute top-4 right-4 grid size-10 place-items-center rounded-full bg-white/15 text-white"
                :aria-label="$t('Close')"
            >
                <X :size="22" />
            </button>
            <img
                :src="viewer"
                alt=""
                class="max-h-full max-w-full rounded-xl object-contain"
            />
        </div>

        <template
            v-if="tab === 'conversation' && issue.status !== 'Resolved'"
            #bottom
        >
            <form
                class="flex items-center gap-2 bg-[#f5f5f7] px-4 pt-2 pb-3 shadow-[0_-1px_0_#e5e5e5]"
                @submit.prevent="send"
            >
                <input
                    v-model="reply"
                    :placeholder="$t('Write a reply…')"
                    class="h-12 min-w-0 flex-1 rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none placeholder:text-[#5c5f66] focus:bg-[#e1e3e8]"
                />
                <button
                    type="submit"
                    :disabled="!reply.trim()"
                    class="grid size-12 shrink-0 place-items-center rounded-full bg-[#0071e3] text-white transition active:bg-[#0062c4] disabled:opacity-40"
                    :aria-label="$t('Send')"
                >
                    <Send :size="20" />
                </button>
            </form>
        </template>
    </MPage>
</template>
