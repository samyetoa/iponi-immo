<script setup lang="ts">
import MSelectBar from '../MSelectBar.vue';
import MSelectToggle from '../MSelectToggle.vue';
import { useSelectMode } from '../useSelectMode';
import {
    ArrowRight,
    Camera,
    ChevronDown,
    Download,
    Plus,
    Search,
    SlidersHorizontal,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { isAdmin } from '../../access';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import { issF } from '../issueFilters';
import { openSheet, push } from '../nav';
import { TODAY, formatDate } from '../../shared';
import {
    reports,
    saveIssue,
    type ReportStatus,
    type Severity,
} from '../../shopLogs';
import { useBoutikFlowStore } from '../../useBoutikFlowStore';
import { users } from '../../usersData';
import { zones } from '../../zonesData';

// Desktop "Shop issues": the log of problems recorded per shop, with status updates.
const { state, getTenantById, pushToast } = useBoutikFlowStore();

const shopOf = (id: string) => state.shops.find((s) => s.id === id);
const userName = (id: string) => users.find((u) => u.id === id)?.name ?? '—';
const managerOf = (shopId: string) => {
    const z = zones.find((x) => x.id === shopOf(shopId)?.complexId);
    return users.find((u) => u.id === z?.managerId) ?? null;
};
const all = computed(() =>
    reports
        .filter((r) => shopOf(r.shopId))
        .sort((a, b) => b.at.localeCompare(a.at)),
);
type Issue = (typeof reports)[number];

const STATUSES: ReportStatus[] = ['Open', 'In progress', 'Resolved'];
const TABS = ['All', ...STATUSES] as const;
type Tab = (typeof TABS)[number];
const tab = ref<Tab>('All');
const q = ref('');
const page = ref(1);
const PER = 8;

const SEV: Record<Severity, { color: string; bg: string }> = {
    Low: { color: '#525252', bg: '#f0f0f2' },
    Medium: { color: '#b45309', bg: '#fef3c7' },
    High: { color: '#be123c', bg: '#ffe4e6' },
};
const DOT: Record<ReportStatus, string> = {
    Open: '#ef4444',
    'In progress': '#f59e0b',
    Resolved: '#16a34a',
};

const activeFilters = computed(
    () => [issF.shop, issF.cat, issF.sev].filter(Boolean).length,
);
const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return all.value.filter((r) => {
        const shop = shopOf(r.shopId)!;
        return (
            (tab.value === 'All' || r.status === tab.value) &&
            (!issF.shop || r.shopId === issF.shop) &&
            (!issF.cat || r.category === issF.cat) &&
            (!issF.sev || r.severity === issF.sev) &&
            (!s ||
                `${r.title} ${r.detail} ${shop.code} ${shop.complexName} ${userName(r.reportedBy)}`
                    .toLowerCase()
                    .includes(s))
        );
    });
});
const tabCount = (t: Tab) =>
    t === 'All'
        ? all.value.length
        : all.value.filter((r) => r.status === t).length;
const highOpen = computed(
    () =>
        all.value.filter(
            (r) => r.severity === 'High' && r.status !== 'Resolved',
        ).length,
);
const shopsAffected = computed(
    () =>
        new Set(
            all.value
                .filter((r) => r.status !== 'Resolved')
                .map((r) => r.shopId),
        ).size,
);
const openCount = computed(() => tabCount('Open') + tabCount('In progress'));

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
const expanded = ref<string | null>(null);
watch([tab, q, () => issF.shop, () => issF.cat, () => issF.sev], () => {
    page.value = 1;
    expanded.value = null;
});

const setStatus = (id: string, st: ReportStatus) => {
    const x = reports.find((r) => r.id === id);
    if (x) {
        x.status = st;
        x.resolvedAt = st === 'Resolved' ? TODAY : undefined;
        saveIssue(id, { status: st }, (m) => pushToast(m, undefined, 'amber'));
    }
};
const daysOpen = (r: Issue) =>
    Math.max(
        0,
        Math.round(
            (Date.parse(r.resolvedAt ?? TODAY) - Date.parse(r.at)) / 86400000,
        ),
    );

const exportCsv = () => {
    const csv = [
        [
            'Reported',
            'Shop',
            'Zone',
            'Issue',
            'Category',
            'Severity',
            'Status',
            'Reported by',
            'Resolved',
        ],
        ...filtered.value.map((r) => [
            r.at,
            shopOf(r.shopId)?.code,
            shopOf(r.shopId)?.complexName,
            r.title,
            r.category,
            r.severity,
            r.status,
            userName(r.reportedBy),
            r.resolvedAt ?? '',
        ]),
    ]
        .map((r) => r.map((c) => `"${c ?? ''}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = 'boutikflow-issues.csv';
    a.click();
    pushToast('Issues exported', 'boutikflow-issues.csv', 'indigo');
};

// Administrators: "Select" mode to delete one or several rows.
const sel = useSelectMode();
</script>

<template>
    <MPage :title="$t('Shop issues')">
        <template #trailing>
            <MSelectToggle :sel="sel" />
            <button :aria-label="$t('Export')" @click="exportCsv">
                <Download :size="21" />
            </button>
        </template>

        <div class="px-4">
            <div
                class="flex h-12 items-center gap-3 rounded-xl bg-[#e9eaee] pr-1.5 pl-4 transition-colors focus-within:bg-[#e1e3e8]"
            >
                <Search
                    :size="18"
                    :stroke-width="2.2"
                    class="shrink-0 text-[#44474e]"
                />
                <input
                    v-model="q"
                    :placeholder="$t('Issue, shop, reporter…')"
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
                <button
                    type="button"
                    data-no-ripple
                    class="relative grid size-9 shrink-0 place-items-center rounded-lg transition active:bg-black/10"
                    :class="
                        activeFilters
                            ? 'bg-[#0071e3]/15 text-[#0071e3]'
                            : 'text-[#44474e]'
                    "
                    :aria-label="$t('Filters')"
                    @pointerdown.prevent
                    @click="openSheet('IssueFilterSheet')"
                >
                    <SlidersHorizontal :size="18" :stroke-width="2.2" />
                    <span
                        v-if="activeFilters"
                        class="absolute top-0 right-0 grid size-4 place-items-center rounded-full bg-[#0071e3] text-[10px] font-bold text-white"
                        >{{ activeFilters }}</span
                    >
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
                    {{ $t('open') }} ·
                    {{
                        $t(':a shops affected', { a: String(shopsAffected) })
                    }}</span
                >
                <span v-if="highOpen" class="font-medium text-[#e11d48]"
                    >{{ highOpen }} {{ $t('high severity open') }}</span
                >
            </div>

            <div v-if="rows.length" class="flex flex-col gap-2.5">
                <article
                    v-for="r in rows"
                    :class="sel.cls(r.id)"
                    @click.capture="sel.tap($event, r.id)"
                    :key="r.id"
                    class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                >
                    <button
                        class="m-ripple block w-full px-4 py-3.5 text-left active:bg-black/[.03]"
                        :aria-expanded="expanded === r.id"
                        @click="expanded = expanded === r.id ? null : r.id"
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
                                <span class="min-w-0 truncate tabular-nums">{{
                                    formatDate(r.at)
                                }}</span>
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
                        <section v-if="isAdmin">
                            <h3
                                class="mb-1.5 text-[11.5px] font-semibold tracking-wide text-[#737373] uppercase"
                            >
                                {{ $t('Status') }}
                            </h3>
                            <div
                                class="grid grid-cols-3 gap-1 rounded-xl bg-white p-1 ring-1 ring-black/10"
                            >
                                <button
                                    v-for="s in STATUSES"
                                    :key="s"
                                    class="min-h-9 rounded-lg px-1 text-[12.5px] font-semibold transition"
                                    :class="
                                        r.status === s
                                            ? 'bg-[#0071e3] text-white'
                                            : 'text-[#44474e] active:bg-black/5'
                                    "
                                    @click="setStatus(r.id, s)"
                                >
                                    {{ $t(s) }}
                                </button>
                            </div>
                        </section>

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
                        </section>

                        <dl
                            class="divide-y divide-[#ececef] overflow-hidden rounded-xl bg-white text-[13px] ring-1 ring-black/5"
                        >
                            <div
                                class="flex justify-between gap-3 px-3.5 py-2.5"
                            >
                                <dt class="text-[#737373]">{{ $t('Zone') }}</dt>
                                <dd
                                    class="min-w-0 text-right font-medium break-words"
                                >
                                    {{ shopOf(r.shopId)?.complexName }}
                                </dd>
                            </div>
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
                                    {{ $t('Reported by') }}
                                </dt>
                                <dd
                                    class="flex min-w-0 items-center gap-2 font-medium"
                                >
                                    <AvatarInitialsComponent
                                        :name="userName(r.reportedBy)"
                                        size="xs"
                                        variant="soft"
                                        class="shrink-0"
                                    /><span class="truncate">{{
                                        userName(r.reportedBy)
                                    }}</span>
                                </dd>
                            </div>
                            <div
                                class="flex justify-between gap-3 px-3.5 py-2.5"
                            >
                                <dt class="text-[#737373]">
                                    {{ $t('Zone manager') }}
                                </dt>
                                <dd
                                    class="min-w-0 text-right font-medium break-words"
                                >
                                    {{ managerOf(r.shopId)?.name ?? '—' }}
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
                                    {{ $t('Occupant') }}
                                </dt>
                                <dd
                                    class="min-w-0 text-right font-medium break-words"
                                >
                                    {{
                                        getTenantById(
                                            shopOf(r.shopId)?.tenantId ?? null,
                                        )?.businessName ?? $t('Vacant')
                                    }}
                                </dd>
                            </div>
                            <div
                                class="flex justify-between gap-3 px-3.5 py-2.5"
                            >
                                <dt class="text-[#737373]">
                                    {{ $t('Reported') }}
                                </dt>
                                <dd class="text-right font-medium tabular-nums">
                                    {{ formatDate(r.at) }}
                                </dd>
                            </div>
                            <div
                                class="flex justify-between gap-3 px-3.5 py-2.5"
                            >
                                <dt class="text-[#737373]">
                                    {{
                                        r.resolvedAt
                                            ? $t('Resolved')
                                            : $t('Open for')
                                    }}
                                </dt>
                                <dd class="text-right font-medium tabular-nums">
                                    {{
                                        r.resolvedAt
                                            ? formatDate(r.resolvedAt)
                                            : $t(':a days', {
                                                  a: String(daysOpen(r)),
                                              })
                                    }}
                                </dd>
                            </div>
                            <div
                                v-if="r.resolvedAt"
                                class="flex justify-between gap-3 px-3.5 py-2.5"
                            >
                                <dt class="text-[#737373]">{{ $t('Took') }}</dt>
                                <dd class="font-medium tabular-nums">
                                    {{
                                        $t(':a days', {
                                            a: String(daysOpen(r)),
                                        })
                                    }}
                                </dd>
                            </div>
                        </dl>

                        <button
                            class="m-ripple flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#0071e3] text-[14px] font-semibold text-white active:bg-[#0062c4]"
                            @click="push('MIssueDetail', { issueId: r.id })"
                        >
                            {{ $t('Open issue') }}<ArrowRight :size="16" />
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

        <template v-if="sel.on" #bottom>
            <MSelectBar :sel="sel" type="issue" :all-ids="rows.map((x) => x.id)" />
        </template>
        <template v-else-if="isAdmin" #bottom>
            <div class="pointer-events-none flex justify-end px-4 pb-4">
                <button
                    data-no-ripple
                    class="pointer-events-auto grid size-14 place-items-center rounded-full bg-[#0071e3] text-white shadow-[0_1px_3px_rgba(0,0,0,.3),0_4px_8px_3px_rgba(0,0,0,.15)] transition-colors active:bg-[#0062c4]"
                    :aria-label="$t('Record an issue')"
                    @click="openSheet('RecordIssueSheet')"
                >
                    <Plus :size="26" :stroke-width="2.2" />
                </button>
            </div>
        </template>
    </MPage>
</template>
