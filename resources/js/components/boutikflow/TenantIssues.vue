<script setup lang="ts">
import { ArrowRight, ChevronDown, Camera, Plus, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import PaginationComponent from './PaginationComponent.vue';
import TenantIssueDetail from './TenantIssueDetail.vue';
import TenantReportProblem from './TenantReportProblem.vue';
import { btnPrimary, card, formatDate, inputCls } from './shared';
import {
    reports,
    type ReportStatus,
    type Severity,
} from './shopLogs';
import StatStrip from './StatStrip.vue';
import { useBoutikFlowStore } from './useBoutikFlowStore';

const props = defineProps<{ openId: string | null }>();
const emit = defineEmits<{ (e: 'update:openId', v: string | null): void }>();
const { tenantShops } = useBoutikFlowStore();
const reporting = ref(false);

const shopCode = (id: string) =>
    tenantShops.value.find((x) => x.id === id)?.code ?? '';
const shopZone = (id: string) =>
    tenantShops.value.find((x) => x.id === id)?.complexName ?? '';
const all = computed(() =>
    reports
        .filter((r) => tenantShops.value.some((x) => x.id === r.shopId))
        .sort((a, b) => b.at.localeCompare(a.at)),
);
const replies = (r: (typeof reports)[number]) =>
    (r.comments ?? []).filter((c) => !c.internal).length;

const STATUSES: ReportStatus[] = ['Open', 'In progress', 'Resolved'];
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
const TABS = ['All', ...STATUSES] as const;
type Tab = (typeof TABS)[number];
const tab = ref<Tab>('All');
const q = ref('');
const page = ref(1);
const PER = 8;
const showFilters = ref(false);
const shopF = ref('');
const sevF = ref('');
const activeFilterCount = computed(
    () => [shopF.value, sevF.value].filter(Boolean).length,
);
const tabCount = (t: Tab) =>
    t === 'All'
        ? all.value.length
        : all.value.filter((r) => r.status === t).length;
const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return all.value.filter(
        (r) =>
            (tab.value === 'All' || r.status === tab.value) &&
            (!shopF.value || r.shopId === shopF.value) &&
            (!sevF.value || r.severity === sevF.value) &&
            (!s ||
                `${r.title} ${r.category} ${shopCode(r.shopId)}`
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
watch([tab, q, shopF, sevF], () => {
    page.value = 1;
});
const resetFilters = () => {
    shopF.value = sevF.value = q.value = '';
    tab.value = 'All';
};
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
    <TenantIssueDetail
        v-if="openId"
        :key="openId"
        :issue-id="openId"
        @back="emit('update:openId', null)"
    />
    <div v-else class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
          <div>
            <p
                class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
            >
                {{ $t('Support') }}
            </p>
            <h1 class="text-[28px] font-semibold tracking-tight text-slate-900">
                {{ $t('Issues on my shops') }}
            </h1>
            <p class="text-sm text-slate-500">
                {{
                    $t(
                        'Report a problem in your shop, follow it and reply to the administration.',
                    )
                }}
            </p>
          </div>
          <button
              v-if="tenantShops.length"
              type="button"
              :class="btnPrimary"
              class="!rounded-xl"
              @click="reporting = true"
          >
              <Plus class="h-4 w-4" />{{ $t('Report a problem') }}
          </button>
        </div>
        <TenantReportProblem :open="reporting" @close="reporting = false" />

        <StatStrip
            :lead="{ label: 'Open issues', value: openCount }"
            :items="[
                {
                    label: 'High severity open',
                    value: highOpen,
                    tone: highOpen ? 'text-rose-600' : undefined,
                },
                {
                    label: 'Awaiting your reply',
                    value: awaiting,
                    tone: awaiting ? 'text-amber-600' : undefined,
                },
                {
                    label: 'Resolved',
                    value: tabCount('Resolved'),
                    tone: 'text-emerald-600',
                    onClick: () => (tab = 'Resolved'),
                },
                { label: 'Total', value: all.length },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{ $t('Issue log') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{
                        $t('Click an issue to read the conversation and reply.')
                    }}
                </p>
            </div>
            <div class="relative w-full sm:w-80">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                />
                <input
                    v-model="q"
                    :class="inputCls"
                    class="!pl-9"
                    :placeholder="$t('Issue, shop, category…')"
                />
            </div>
        </div>

        <section :class="card" class="w-full overflow-hidden">
            <div
                class="flex flex-wrap items-center gap-1 border-b border-slate-100 px-3.5"
            >
                <button
                    v-for="t in TABS"
                    :key="t"
                    class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                    :class="
                        tab === t
                            ? 'text-slate-900'
                            : 'text-slate-500 hover:text-slate-800'
                    "
                    @click="tab = t"
                >
                    {{ $t(t)
                    }}<span
                        class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                        >{{ tabCount(t) }}</span
                    >
                    <span
                        v-if="tab === t"
                        class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                    />
                </button>
                <button
                    type="button"
                    class="ml-auto flex h-8 items-center gap-1.5 px-1 text-[12.5px] font-medium whitespace-nowrap transition"
                    :class="
                        showFilters
                            ? 'text-bf-accent'
                            : 'text-slate-600 hover:text-slate-900'
                    "
                    @click="showFilters = !showFilters"
                >
                    {{ $t('Sort & filter') }}
                    <span
                        v-if="activeFilterCount"
                        class="grid h-[18px] min-w-[18px] place-items-center rounded-full bg-bf-accent px-1 text-[10.5px] font-semibold text-white"
                        >{{ activeFilterCount }}</span
                    >
                    <ChevronDown
                        class="h-4 w-4 transition-transform duration-300"
                        :class="showFilters ? 'rotate-180' : ''"
                    />
                </button>
            </div>
            <Transition name="bf-fade">
                <div
                    v-if="showFilters"
                    class="border-b border-slate-100 bg-slate-50/70 px-6 py-4"
                >
                    <div class="flex flex-wrap items-end gap-x-5 gap-y-4">
                        <div class="w-44">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('Shop') }}</label
                            ><select v-model="shopF" :class="inputCls">
                                <option value="">{{ $t('All shops') }}</option>
                                <option
                                    v-for="s in tenantShops"
                                    :key="s.id"
                                    :value="s.id"
                                >
                                    {{ s.code }}
                                </option>
                            </select>
                        </div>
                        <div class="w-40">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('Severity') }}</label
                            ><select v-model="sevF" :class="inputCls">
                                <option value="">{{ $t('Any') }}</option>
                                <option
                                    v-for="s in [
                                        'Low',
                                        'Medium',
                                        'High',
                                    ] as const"
                                    :key="s"
                                    :value="s"
                                >
                                    {{ $t(s) }}
                                </option>
                            </select>
                        </div>
                        <button
                            v-if="activeFilterCount || q || tab !== 'All'"
                            type="button"
                            class="ml-auto h-[38px] rounded-xl px-3 text-[12px] font-medium text-slate-500 transition hover:bg-slate-200/60 hover:text-slate-800"
                            @click="resetFilters"
                        >
                            {{ $t('Reset filters') }}
                        </button>
                    </div>
                </div>
            </Transition>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead
                        class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                    >
                        <tr>
                            <th class="p-3.5 pl-6 text-left">
                                {{ $t('Issue') }}
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Shop') }}</th>
                            <th class="p-3.5 text-left">
                                {{ $t('Severity') }}
                            </th>
                            <th class="p-3.5 text-left">
                                {{ $t('Reported') }}
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Replies') }}</th>
                            <th class="p-3.5 text-left">{{ $t('Status') }}</th>
                            <th class="w-14 p-3.5 pr-6" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="r in rows"
                            :key="r.id"
                            class="cursor-pointer transition hover:bg-slate-50/70"
                            @click="emit('update:openId', r.id)"
                        >
                            <td class="max-w-sm p-3.5 pl-6">
                                <p class="font-medium text-slate-900">
                                    {{ r.title }}
                                </p>
                                <p
                                    class="mt-0.5 flex items-center gap-2 text-xs text-slate-400"
                                >
                                    {{ $tr(r.category)
                                    }}<span
                                        v-if="r.photos?.length"
                                        class="inline-flex items-center gap-1"
                                        ><Camera class="h-3 w-3" />{{
                                            r.photos.length
                                        }}</span
                                    >
                                </p>
                            </td>
                            <td class="p-3.5">
                                <span
                                    class="rounded bg-slate-100 px-1.5 text-xs font-semibold text-slate-600 tabular-nums"
                                    >{{ shopCode(r.shopId) }}</span
                                >
                                <p class="mt-0.5 text-xs text-slate-400">
                                    {{ shopZone(r.shopId) }}
                                </p>
                            </td>
                            <td class="p-3.5">
                                <span
                                    class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                    :class="SEV[r.severity]"
                                    >{{ $t(r.severity) }}</span
                                >
                            </td>
                            <td class="p-3.5 text-slate-500 tabular-nums">
                                {{ formatDate(r.at) }}
                            </td>
                            <td class="p-3.5 text-slate-500 tabular-nums">
                                {{ replies(r) }}
                            </td>
                            <td class="p-3.5">
                                <span
                                    class="inline-flex items-center gap-2 text-[12.5px] font-medium text-slate-700"
                                    ><i
                                        class="h-2 w-2 rounded-full"
                                        :class="DOT[r.status]"
                                    />{{ $t(r.status) }}</span
                                >
                            </td>
                            <td class="p-3.5 pr-6 text-right">
                                <button
                                    class="grid h-8 w-8 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                    :title="$t('Open issue')"
                                    :aria-label="$t('Open issue')"
                                    @click.stop="emit('update:openId', r.id)"
                                >
                                    <ArrowRight class="h-4 w-4" />
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!rows.length">
                            <td
                                colspan="7"
                                class="p-10 text-center text-slate-500"
                            >
                                {{ $t('No issues match your filters.') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <PaginationComponent
                :current-page="page"
                :total-pages="pages"
                :total-items="filtered.length"
                :items-per-page="PER"
                @change-page="page = $event"
            />
        </section>
    </div>
</template>
