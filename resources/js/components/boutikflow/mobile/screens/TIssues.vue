<script setup lang="ts">
import { ArrowRight, Camera, ChevronDown, Plus, Search, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import { openSheet, push, vibrate } from '../nav';
import { formatDate } from '../../shared';
import {
    reports,
    type ReportStatus,
    type Severity,
} from '../../shopLogs';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';

const { tenantShops } = useBoutikFlowStore();
type Report = (typeof reports)[number];

const shopOf = (id: string) => tenantShops.value.find((x) => x.id === id);
const all = computed(() =>
    reports
        .filter((r) => shopOf(r.shopId))
        .sort((a, b) => b.at.localeCompare(a.at)),
);
const thread = (r: Report) => (r.comments ?? []).filter((c) => !c.internal);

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
const TABS = ['All', 'Open', 'In progress', 'Resolved'] as const;
type Tab = (typeof TABS)[number];
const tab = ref<Tab>('All');
const q = ref('');
const page = ref(1);
const PER = 8;
const expanded = ref<string | null>(null);

const tabCount = (t: Tab) =>
    t === 'All'
        ? all.value.length
        : all.value.filter((r) => r.status === t).length;
const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return all.value.filter(
        (r) =>
            (tab.value === 'All' || r.status === tab.value) &&
            (!s ||
                `${r.title} ${r.category} ${shopOf(r.shopId)?.code}`
                    .toLowerCase()
                    .includes(s)),
    );
});
const pages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / PER)),
);
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
const from = computed(() =>
    filtered.value.length ? (page.value - 1) * PER + 1 : 0,
);
const to = computed(() => Math.min(page.value * PER, filtered.value.length));
watch([tab, q], () => {
    page.value = 1;
    expanded.value = null;
});

const openCount = computed(
    () => all.value.filter((r) => r.status !== 'Resolved').length,
);
const highOpen = computed(
    () =>
        all.value.filter(
            (r) => r.severity === 'High' && r.status !== 'Resolved',
        ).length,
);
const awaiting = computed(
    () =>
        all.value.filter(
            (r) =>
                r.status !== 'Resolved' &&
                !(r.comments ?? []).some((c) => c.by.startsWith('tenant:')),
        ).length,
);
</script>

<template>
    <MPage :title="$t('Shop issues')">
        <div class="px-4">
            <div
                class="flex h-12 items-center gap-3 rounded-xl bg-[#e9eaee] pr-3 pl-4 transition-colors focus-within:bg-[#e1e3e8]"
            >
                <Search
                    :size="18"
                    :stroke-width="2.2"
                    class="shrink-0 text-[#44474e]"
                />
                <input
                    v-model="q"
                    :placeholder="$t('Issue, shop, category…')"
                    class="min-w-0 flex-1 bg-transparent text-[16px] outline-none placeholder:text-[#5c5f66]"
                />
                <button
                    v-if="q"
                    type="button"
                    class="grid size-5 place-items-center rounded-full bg-[#44474e]/20"
                    :aria-label="$t('Clear')"
                    @click="q = ''"
                >
                    <X :size="12" :stroke-width="2.8" />
                </button>
            </div>
        </div>

        <div
            role="tablist"
            class="no-scrollbar mt-3 flex overflow-x-auto border-b border-[#e5e5e5]"
        >
            <button
                v-for="t in TABS"
                :key="t"
                role="tab"
                :aria-selected="tab === t"
                class="m-ripple relative flex h-12 shrink-0 items-center px-4 text-[14px] font-medium whitespace-nowrap transition-colors"
                :class="tab === t ? 'text-[#0071e3]' : 'text-[#737373]'"
                @click="tab = t"
            >
                <i
                    v-if="t !== 'All'"
                    class="mr-1.5 size-2 rounded-full"
                    :style="{ background: DOT[t] }"
                />{{ $t(t)
                }}<span
                    class="ml-1.5 text-[12px] tabular-nums"
                    :class="tab === t ? 'text-[#0071e3]' : 'text-[#a3a3a3]'"
                    >{{ tabCount(t) }}</span
                >
                <i
                    v-if="tab === t"
                    class="absolute inset-x-3 bottom-0 h-[3px] rounded-t-full bg-[#0071e3]"
                />
            </button>
        </div>

        <section class="px-4 pt-3">
            <div
                class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5 pb-2.5 text-[12.5px] leading-5 text-[#737373]"
            >
                <span
                    ><b class="font-semibold text-[#171717] tabular-nums">{{
                        openCount
                    }}</b>
                    {{ $t('open')
                    }}<template v-if="awaiting">
                        ·
                        <span class="font-medium text-[#b45309]"
                            >{{ awaiting }}
                            {{ $t('awaiting your reply') }}</span
                        ></template
                    ></span
                >
                <span v-if="highOpen" class="font-medium text-[#e11d48]"
                    >{{ highOpen }} {{ $t('high severity open') }}</span
                >
            </div>

            <div v-if="rows.length" class="flex flex-col gap-2.5">
                <article
                    v-for="r in rows"
                    :key="r.id"
                    class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                >
                    <button
                        class="m-ripple block w-full px-4 py-3.5 text-left active:bg-black/[.03]"
                        :aria-expanded="expanded === r.id"
                        @click="
                            (vibrate(4),
                            (expanded = expanded === r.id ? null : r.id))
                        "
                    >
                        <span class="flex items-start gap-2.5">
                            <span
                                class="min-w-0 flex-1 text-[15.5px] leading-5 font-bold break-words"
                                >{{ r.title }}</span
                            >
                            <span
                                class="shrink-0 rounded-full px-2 py-px text-[11px] font-bold"
                                :style="{
                                    color: SEV[r.severity].color,
                                    background: SEV[r.severity].bg,
                                }"
                                >{{ $t(r.severity) }}</span
                            >
                        </span>
                        <span
                            class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12.5px] text-[#737373]"
                        >
                            <b
                                class="rounded-md bg-[#f0f0f2] px-1.5 text-[11.5px] font-semibold text-[#171717] tabular-nums"
                                >{{ shopOf(r.shopId)?.code }}</b
                            >
                            <span>{{ shopOf(r.shopId)?.complexName }}</span>
                            <span
                                v-if="r.photos?.length"
                                class="inline-flex items-center gap-1"
                                ><Camera :size="13" />{{
                                    r.photos.length
                                }}</span
                            >
                        </span>
                        <span
                            class="mt-2.5 flex items-center justify-between gap-2 border-t border-[#f0f0f2] pt-2.5 text-[12.5px] text-[#737373]"
                        >
                            <span class="flex min-w-0 items-center gap-3">
                                <span
                                    class="inline-flex shrink-0 items-center gap-1.5 font-medium text-[#171717]"
                                    ><i
                                        class="size-2 rounded-full"
                                        :style="{ background: DOT[r.status] }"
                                    />{{ $t(r.status) }}</span
                                >
                                <span class="min-w-0 truncate tabular-nums"
                                    >{{ formatDate(r.at) }} ·
                                    {{ thread(r).length }}
                                    {{ $t('replies') }}</span
                                >
                            </span>
                            <ChevronDown
                                :size="16"
                                class="shrink-0 text-[#a3a3a3] transition-transform duration-200"
                                :class="expanded === r.id ? 'rotate-180' : ''"
                            />
                        </span>
                    </button>

                    <div
                        v-if="expanded === r.id"
                        class="space-y-4 border-t border-[#f0f0f2] bg-[#fafafb] px-4 py-4"
                    >
                        <section>
                            <h3
                                class="mb-1.5 text-[11.5px] font-semibold tracking-wide text-[#737373] uppercase"
                            >
                                {{ $t('Issue') }}
                            </h3>
                            <p
                                class="text-[13.5px] leading-5 break-words text-[#44474e]"
                            >
                                {{ r.detail || $t('No details were added.') }}
                            </p>
                            <div
                                v-if="r.photos?.length"
                                class="no-scrollbar mt-2.5 flex gap-2 overflow-x-auto"
                            >
                                <img
                                    v-for="(p, i) in r.photos"
                                    :key="i"
                                    :src="p"
                                    alt=""
                                    class="size-20 shrink-0 rounded-xl object-cover"
                                />
                            </div>
                        </section>

                        <dl
                            class="divide-y divide-[#ececef] overflow-hidden rounded-xl bg-white text-[13px] ring-1 ring-black/5"
                        >
                            <div
                                class="flex justify-between gap-3 px-3.5 py-2.5"
                            >
                                <dt class="text-[#737373]">
                                    {{ $t('Category') }}
                                </dt>
                                <dd class="font-medium">
                                    {{ $t(r.category) }}
                                </dd>
                            </div>
                            <div
                                class="flex justify-between gap-3 px-3.5 py-2.5"
                            >
                                <dt class="text-[#737373]">
                                    {{ $t('Floor') }}
                                </dt>
                                <dd class="font-medium">
                                    {{ shopOf(r.shopId)?.floor }}
                                </dd>
                            </div>
                            <div
                                class="flex justify-between gap-3 px-3.5 py-2.5"
                            >
                                <dt class="text-[#737373]">
                                    {{ $t('Reported') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ formatDate(r.at) }}
                                </dd>
                            </div>
                            <div
                                v-if="r.resolvedAt"
                                class="flex justify-between gap-3 px-3.5 py-2.5"
                            >
                                <dt class="text-[#737373]">
                                    {{ $t('Resolved') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ formatDate(r.resolvedAt) }}
                                </dd>
                            </div>
                        </dl>
                        <button
                            class="m-ripple flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#0071e3] text-[14px] font-semibold text-white active:bg-[#0062c4]"
                            @click="push('TIssueDetail', { issueId: r.id })"
                        >
                            {{ $t('Open issue') }}<ArrowRight :size="17" />
                        </button>
                    </div>
                </article>
            </div>

            <div
                v-else
                class="grid place-items-center gap-1 px-8 py-14 text-center"
            >
                <span
                    class="mb-2 grid size-12 place-items-center rounded-full bg-white shadow-[0_1px_2px_rgba(0,0,0,.06)]"
                    ><Search :size="22" class="text-[#737373]"
                /></span>
                <p class="text-[16px] font-bold">
                    {{ $t('No issues match your filters.') }}
                </p>
            </div>

            <MPager
                v-if="filtered.length > PER"
                :page="page"
                :pages="pages"
                :from="from"
                :to="to"
                :total="filtered.length"
                @go="
                    page = $event;
                    expanded = null;
                "
            />
        </section>

        <template v-if="tenantShops.length" #bottom>
            <div class="pointer-events-none flex justify-end px-4 pb-4">
                <button
                    data-no-ripple
                    class="pointer-events-auto flex h-14 items-center gap-2 rounded-full bg-[#0071e3] px-5 text-[15px] font-semibold text-white shadow-[0_1px_3px_rgba(0,0,0,.3),0_4px_8px_3px_rgba(0,0,0,.15)] transition-colors active:bg-[#0062c4]"
                    @click="openSheet('ReportProblemSheet')"
                >
                    <Plus :size="22" :stroke-width="2.2" />{{
                        $t('Report a problem')
                    }}
                </button>
            </div>
        </template>
    </MPage>
</template>
