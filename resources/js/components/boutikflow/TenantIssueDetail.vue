<script setup lang="ts">
import { ChevronRight, Send, Camera, MessageSquare } from '@lucide/vue';
import { computed, ref } from 'vue';
import PhotoLightbox from './PhotoLightbox.vue';
import { btnGhost, btnPrimary, card, formatDate, inputCls } from './shared';
import {
    reports,
    saveTenantComment,
    type ReportStatus,
    type Severity,
} from './shopLogs';
import { users } from './usersData';
import { useBoutikFlowStore } from './useBoutikFlowStore';

const props = defineProps<{ issueId: string }>();
const emit = defineEmits<{ (e: 'back'): void }>();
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
    users.find((u) => u.id === id)?.name ?? 'Administration';
const SEV: Record<Severity, string> = {
    Low: 'bg-slate-100 text-slate-600',
    Medium: 'bg-amber-50 text-amber-800',
    High: 'bg-rose-50 text-rose-700',
};
const DOT: Record<ReportStatus, string> = {
    Open: 'bg-rose-500',
    'In progress': 'bg-[#FF9500]',
    Resolved: 'bg-emerald-500',
};
const EYEBROW =
    'text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase';
const days = computed(() =>
    issue.value
        ? Math.max(
              0,
              Math.round(
                  (Date.parse(issue.value.resolvedAt ?? '2026-12-09') -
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
    pushToast('Reply sent', x.title, 'emerald');
};
const mainTab = ref<'conversation' | 'photos'>('conversation');
const lightbox = ref<{ list: string[]; i: number } | null>(null);
</script>

<template>
    <div v-if="issue && shop" class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav class="flex min-w-0 items-center gap-2 text-[15px]">
                <button
                    class="text-slate-500 transition hover:text-slate-900"
                    @click="emit('back')"
                >
                    {{ $t('Issues on my shops') }}
                </button>
                <ChevronRight class="h-4 w-4 shrink-0 text-slate-300" />
                <span class="truncate font-semibold text-slate-900">{{
                    issue.title
                }}</span>
            </nav>
            <button :class="btnGhost" class="!rounded-xl" @click="emit('back')">
                {{ $t('Back to issues') }}
            </button>
        </div>

        <section class="pt-1">
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1
                        class="text-[24px] leading-tight font-semibold tracking-[-0.02em] text-slate-900"
                    >
                        {{ issue.title }}
                    </h1>
                    <span
                        class="inline-flex h-6 items-center gap-1.5 rounded-full bg-slate-100 px-2.5 text-[12px] font-medium text-slate-700"
                        ><i
                            class="h-1.5 w-1.5 rounded-full"
                            :class="DOT[issue.status]"
                        />{{ $t(issue.status) }}</span
                    >
                    <span
                        class="inline-flex h-6 items-center rounded-full px-2.5 text-[12px] font-semibold"
                        :class="SEV[issue.severity]"
                        >{{ $t(issue.severity) }}</span
                    >
                </div>
                <p
                    class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-slate-500"
                >
                    <span class="font-medium text-slate-700">{{
                        $tr(issue.category)
                    }}</span>
                    <span>{{ shop.complexName }} · {{ $tr(shop.floor) }}</span>
                    <span
                        >{{
                            $t('Reported :a', {
                                a: String(formatDate(issue.at)),
                            })
                        }}
                        {{
                            $t('by :a', { a: userName(issue.reportedBy) })
                        }}</span
                    >
                </p>
            </div>
        </section>

        <dl
            class="grid grid-cols-2 border-y border-slate-200/70 lg:grid-cols-4"
        >
            <div class="py-4 pr-6">
                <dt :class="EYEBROW">{{ $t('Status') }}</dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-bf-accent"
                >
                    {{ $t(issue.status) }}
                </dd>
            </div>
            <div class="border-l border-slate-200/70 px-6 py-4">
                <dt :class="EYEBROW">{{ $t('Severity') }}</dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900"
                >
                    {{ $t(issue.severity) }}
                </dd>
            </div>
            <div
                class="border-t border-slate-200/70 py-4 pr-6 lg:border-t-0 lg:border-l lg:px-6"
            >
                <dt :class="EYEBROW">
                    {{ issue.resolvedAt ? $t('Took') : $t('Open for') }}
                </dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                >
                    {{ $t(':a days', { a: String(days) }) }}
                </dd>
            </div>
            <div
                class="border-t border-l border-slate-200/70 px-6 py-4 lg:border-t-0"
            >
                <dt :class="EYEBROW">{{ $t('Replies') }}</dt>
                <dd
                    class="mt-1.5 text-[22px] leading-none font-semibold text-slate-900 tabular-nums"
                >
                    {{ thread.length }}
                </dd>
            </div>
        </dl>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_310px]">
            <section :class="card" class="min-w-0 self-start overflow-hidden">
                <div
                    role="tablist"
                    class="flex items-center gap-1 border-b border-slate-100 px-3.5"
                >
                    <button
                        role="tab"
                        class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                        :class="
                            mainTab === 'conversation'
                                ? 'text-slate-900'
                                : 'text-slate-500 hover:text-slate-800'
                        "
                        @click="mainTab = 'conversation'"
                    >
                        <MessageSquare class="h-4 w-4" />{{ $t('Conversation')
                        }}<span
                            class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                            >{{ thread.length + 1 }}</span
                        >
                        <span
                            v-if="mainTab === 'conversation'"
                            class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                        />
                    </button>
                    <button
                        role="tab"
                        class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                        :class="
                            mainTab === 'photos'
                                ? 'text-slate-900'
                                : 'text-slate-500 hover:text-slate-800'
                        "
                        @click="mainTab = 'photos'"
                    >
                        <Camera class="h-4 w-4" />{{ $t('Photos')
                        }}<span
                            class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                            >{{ issue.photos?.length ?? 0 }}</span
                        >
                        <span
                            v-if="mainTab === 'photos'"
                            class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                        />
                    </button>
                </div>

                <div v-if="mainTab === 'conversation'">
                    <div class="space-y-4 p-6">
                        <div
                            class="rounded-2xl border border-slate-100 bg-white p-4"
                        >
                            <p class="text-[12px] font-medium text-slate-500">
                                {{ userName(issue.reportedBy) }} ·
                                {{ formatDate(issue.at) }}
                            </p>
                            <p
                                class="mt-1.5 text-[14px] leading-relaxed text-slate-700"
                            >
                                {{
                                    issue.detail || $t('No details were added.')
                                }}
                            </p>
                        </div>
                        <div
                            v-for="c in thread"
                            :key="c.id"
                            class="flex"
                            :class="mine(c.by) ? 'justify-end' : ''"
                        >
                            <div
                                class="max-w-[80%] rounded-2xl px-4 py-2.5 text-[13.5px]"
                                :class="
                                    mine(c.by)
                                        ? 'bg-bf-accent text-white'
                                        : 'border border-slate-100 bg-white text-slate-700'
                                "
                            >
                                <p>{{ c.text }}</p>
                                <p class="mt-1 text-[11px] opacity-70">
                                    {{
                                        mine(c.by) ? $t('You') : userName(c.by)
                                    }}
                                    · {{ formatDate(c.at.slice(0, 10)) }}
                                </p>
                            </div>
                        </div>
                        <p
                            v-if="!thread.length"
                            class="text-center text-[12.5px] text-slate-400"
                        >
                            {{ $t('No replies yet.') }}
                        </p>
                    </div>
                    <div
                        v-if="issue.status !== 'Resolved'"
                        class="flex items-end gap-2 border-t border-slate-100 p-4"
                    >
                        <textarea
                            v-model="reply"
                            rows="2"
                            :class="inputCls"
                            class="!h-auto min-h-[44px] flex-1 resize-none py-2"
                            :placeholder="$t('Write a reply…')"
                        />
                        <button
                            :disabled="!reply.trim()"
                            :class="btnPrimary"
                            class="!rounded-xl disabled:opacity-45"
                            @click="send"
                        >
                            <Send class="h-4 w-4" />{{ $t('Send') }}
                        </button>
                    </div>
                    <p
                        v-else
                        class="border-t border-slate-100 bg-slate-50/60 p-4 text-center text-[12.5px] text-slate-500"
                    >
                        {{ $t('This issue is resolved.') }}
                    </p>
                </div>

                <div v-else class="p-6">
                    <div
                        v-if="issue.photos?.length"
                        class="grid grid-cols-2 gap-3 sm:grid-cols-3"
                    >
                        <button
                            v-for="(p, n) in issue.photos"
                            :key="n"
                            class="aspect-square overflow-hidden rounded-xl ring-1 ring-slate-200 transition hover:ring-bf-accent"
                            @click="lightbox = { list: issue.photos!, i: n }"
                        >
                            <img :src="p" class="h-full w-full object-cover" />
                        </button>
                    </div>
                    <p
                        v-else
                        class="py-10 text-center text-[13px] text-slate-400"
                    >
                        {{ $t('No photos were attached.') }}
                    </p>
                </div>
            </section>

            <aside
                class="min-w-0 divide-y divide-slate-200/70 lg:sticky lg:top-0 lg:self-start"
            >
                <section class="pb-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Shop details') }}
                    </h2>
                    <dl class="space-y-2 text-[12.5px]">
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Shop') }}</dt>
                            <dd class="font-medium tabular-nums">
                                {{ shop.code }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Zone') }}</dt>
                            <dd class="font-medium">{{ shop.complexName }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Floor') }}</dt>
                            <dd class="font-medium">{{ $tr(shop.floor) }}</dd>
                        </div>
                    </dl>
                </section>
                <section class="py-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Timeline') }}
                    </h2>
                    <dl class="space-y-2 text-[12.5px]">
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $t('Reported') }}</dt>
                            <dd class="font-medium tabular-nums">
                                {{ formatDate(issue.at) }}
                            </dd>
                        </div>
                        <div
                            v-if="issue.resolvedAt"
                            class="flex justify-between"
                        >
                            <dt class="text-slate-500">{{ $t('Resolved') }}</dt>
                            <dd class="font-medium tabular-nums">
                                {{ formatDate(issue.resolvedAt) }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">
                                {{ $t('Handled by') }}
                            </dt>
                            <dd class="font-medium">
                                {{
                                    issue.assignedTo
                                        ? userName(issue.assignedTo)
                                        : $t('Administration')
                                }}
                            </dd>
                        </div>
                    </dl>
                </section>
                <section class="pt-5">
                    <h2
                        class="mb-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase"
                    >
                        {{ $t('Other issues on this shop') }}
                    </h2>
                    <p
                        v-if="!others.length"
                        class="text-[12.5px] text-slate-400"
                    >
                        {{ $t('None.') }}
                    </p>
                    <div v-else class="divide-y divide-slate-200/70">
                        <div
                            v-for="o in others.slice(0, 4)"
                            :key="o.id"
                            class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
                        >
                            <div class="min-w-0">
                                <p
                                    class="truncate text-[12.5px] font-medium text-slate-800"
                                >
                                    {{ $tr(o.title) }}
                                </p>
                                <p class="mt-0.5 text-[11px] text-slate-400">
                                    {{ $t(o.status) }}
                                </p>
                            </div>
                            <span
                                class="shrink-0 text-[11px] font-medium text-slate-400 tabular-nums"
                                >{{ formatDate(o.at) }}</span
                            >
                        </div>
                    </div>
                </section>
            </aside>
        </div>
        <PhotoLightbox
            v-if="lightbox"
            :list="lightbox.list"
            :start="lightbox.i"
            @close="lightbox = null"
        />
    </div>
</template>
