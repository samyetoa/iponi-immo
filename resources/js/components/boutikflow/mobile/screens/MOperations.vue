<script setup lang="ts">
import MSelectBar from '../MSelectBar.vue';
import MSelectToggle from '../MSelectToggle.vue';
import { useSelectMode } from '../useSelectMode';
import { ChevronDown, Plus, Search, SlidersHorizontal, X } from '@lucide/vue';
import { computed, onUnmounted, ref, watch } from 'vue';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import { openSheet, push, vibrate } from '../nav';
import { useServerPage } from '../serverData';
import { opF } from '../operationFilters';
import {
    STATUSES,
    isLate,
    hydrateOperations,
    onOrdersSaved,
    setOrderStatus,
    workOrders,
} from '../../operations';
import { saveChecklist } from '../../operations';
import type { OpStatus, Priority, WorkOrder } from '../../operations';
import { formatDate } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

// Shop operations = the desktop "Shop operations" page: repairs, inspections, cleaning and move-in / move-out checks.
const { state, pushToast } = useBoutikFlowStore();
const fail = (m: string) => pushToast('Could not save', m, 'amber');
// The same work orders as the desktop page, loaded when the screen opens and after every save.
const server = useServerPage<{ dbOrders: WorkOrder[] }>('/operations', 'manager/Operations', ['dbOrders']);
watch(server.data, (d) => d && hydrateOperations(d.dbOrders));
onOrdersSaved(() => void server.reload());
onUnmounted(() => onOrdersSaved(null));

const shopOf = (id: string) => state.shops.find((s) => s.id === id);
const orders = computed(() => workOrders.filter((w) => shopOf(w.shopId)));

const TABS = ['All', ...STATUSES] as const;
type Tab = (typeof TABS)[number];
const tab = ref<Tab>('All');
const q = ref('');
const PER = 8;
const page = ref(1);
const expanded = ref<Set<string>>(new Set());

const tabCount = (t: Tab) =>
    t === 'All'
        ? orders.value.length
        : orders.value.filter((w) => w.status === t).length;
const activeFilters = computed(
    () => [opF.type, opF.priority, opF.zone].filter(Boolean).length,
);

const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return orders.value.filter((w) => {
        const shop = shopOf(w.shopId)!;
        return (
            (tab.value === 'All' || w.status === tab.value) &&
            (!opF.type || w.type === opF.type) &&
            (!opF.priority || w.priority === opF.priority) &&
            (!opF.zone || shop.complexName === opF.zone) &&
            (!s ||
                `${w.title} ${shop.code} ${w.vendor} ${w.type}`
                    .toLowerCase()
                    .includes(s))
        );
    });
});
const total = computed(() => filtered.value.length);
const pages = computed(() => Math.max(1, Math.ceil(total.value / PER)));
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
const from = computed(() => (total.value ? (page.value - 1) * PER + 1 : 0));
const to = computed(() => Math.min(page.value * PER, total.value));
watch([tab, q, () => opF.type, () => opF.priority, () => opF.zone], () => {
    page.value = 1;
    expanded.value = new Set();
});
watch(pages, (n) => {
    if (page.value > n) page.value = n;
});
const goTo = (n: number) => {
    page.value = Math.min(Math.max(1, n), pages.value);
    expanded.value = new Set();
    vibrate(4);
    document
        .querySelector<HTMLElement>('.m-app .m-scroll')
        ?.scrollTo({ top: 0, behavior: 'smooth' });
};

// ── Stats (desktop strip) ──
const open = computed(() => orders.value.filter((w) => w.status !== 'Done'));
const late = computed(() => orders.value.filter(isLate).length);
const urgent = computed(
    () =>
        open.value.filter(
            (w) => w.priority === 'Urgent' || w.priority === 'High',
        ).length,
);
const spend = computed(() =>
    orders.value
        .filter((w) => w.status === 'Done')
        .reduce((a, w) => a + w.cost, 0),
);
const pipeline = computed(() => open.value.reduce((a, w) => a + w.cost, 0));

const toggle = (id: string) => {
    const n = new Set(expanded.value);
    n.has(id) ? n.delete(id) : n.add(id);
    expanded.value = n;
};
const setStatus = (id: string, s: OpStatus) => {
    setOrderStatus(id, s, fail);
    vibrate(8);
};

const PRIO: Record<Priority, { color: string; bg: string }> = {
    Low: { color: '#475569', bg: '#f1f5f9' },
    Medium: { color: '#0369a1', bg: '#e0f2fe' },
    High: { color: '#b45309', bg: '#fef3c7' },
    Urgent: { color: '#be123c', bg: '#ffe4e6' },
};
const STATUS_COLOR: Record<OpStatus, string> = {
    Open: '#94a3b8',
    Scheduled: '#0071e3',
    'In progress': '#FF9500',
    Done: '#22c55e',
};
const checks = (w: { checklist: { done: boolean }[] }) =>
    `${w.checklist.filter((c) => c.done).length}/${w.checklist.length}`;

const reset = () => {
    q.value = '';
    opF.type = opF.priority = opF.zone = '';
    tab.value = 'All';
};
function openFilters() {
    (document.activeElement as HTMLElement | null)?.blur();
    openSheet('OperationFilterSheet');
}

// Administrators: "Select" mode to delete one or several rows.
const sel = useSelectMode();
</script>

<template>
    <MPage :title="$t('Shop operations')">
        <template #trailing>
            <MSelectToggle :sel="sel" />
        </template>
        <!-- Search + filters -->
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
                    :placeholder="$t('Title, shop, vendor…')"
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
                    class="relative grid size-9 shrink-0 place-items-center rounded-lg transition active:bg-black/10"
                    :class="
                        activeFilters
                            ? 'bg-[#0071e3]/15 text-[#0071e3]'
                            : 'text-[#44474e]'
                    "
                    :aria-label="$t('Filters')"
                    @pointerdown.prevent
                    @click="openFilters"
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

        <!-- Status tabs -->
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
                    :style="{ background: STATUS_COLOR[t] }"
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
            <!-- Summary (desktop stat strip) -->
            <div
                class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5 pb-2.5 text-[12.5px] leading-5 text-[#737373]"
            >
                <span
                    ><b class="font-semibold text-[#171717] tabular-nums">{{
                        open.length
                    }}</b>
                    {{ $t('open') }} ·
                    <span class="tabular-nums">{{ formatFCFA(pipeline) }}</span>
                    {{ $t('estimated') }}</span
                >
                <span class="flex flex-wrap gap-x-3">
                    <span v-if="late" class="font-medium text-[#e11d48]"
                        >{{ late }} {{ $t('overdue') }}</span
                    >
                    <span v-if="urgent" class="font-medium text-[#d97706]"
                        >{{ urgent }} {{ $t('high priority') }}</span
                    >
                    <span
                        >{{ $t('Spent') }}
                        <b class="font-semibold text-[#171717] tabular-nums">{{
                            formatFCFA(spend)
                        }}</b></span
                    >
                </span>
            </div>

            <div v-if="rows.length" class="flex flex-col gap-2.5">
                <article
                    v-for="w in rows"
                    :class="sel.cls(w.id)"
                    @click.capture="sel.tap($event, w.id)"
                    :key="w.id"
                    class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                >
                    <button
                        class="m-ripple block w-full px-4 py-3.5 text-left active:bg-black/[.03]"
                        :aria-expanded="expanded.has(w.id)"
                        @click="toggle(w.id)"
                    >
                        <span class="flex items-start gap-2.5">
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block text-[15.5px] leading-5 font-bold break-words"
                                    >{{ w.title }}</span
                                >
                                <span
                                    class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[12.5px] text-[#737373]"
                                >
                                    <b
                                        class="rounded-md bg-[#f0f0f2] px-1.5 text-[11.5px] font-semibold text-[#171717] tabular-nums"
                                        >{{ shopOf(w.shopId)?.code }}</b
                                    >
                                    <span>{{
                                        shopOf(w.shopId)?.complexName
                                    }}</span>
                                    <span class="basis-full" />
                                    <span
                                        >{{ $t(w.type)
                                        }}<template v-if="w.checklist.length">
                                            · {{ checks(w) }}
                                            {{ $t('checks') }}</template
                                        ></span
                                    >
                                    <span
                                        class="inline-flex items-center gap-1.5"
                                        ><i
                                            class="size-2 rounded-full"
                                            :style="{
                                                background:
                                                    STATUS_COLOR[w.status],
                                            }"
                                        />{{ $t(w.status) }}</span
                                    >
                                </span>
                            </span>
                            <span
                                class="shrink-0 rounded-full px-2 py-px text-[11px] font-bold"
                                :style="{
                                    color: PRIO[w.priority].color,
                                    background: PRIO[w.priority].bg,
                                }"
                                >{{ $t(w.priority) }}</span
                            >
                        </span>
                        <span
                            class="mt-3 flex items-center justify-between gap-2 border-t border-[#f0f0f2] pt-2.5 text-[12.5px] text-[#737373] tabular-nums"
                        >
                            <span class="min-w-0 truncate"
                                ><span class="text-[#171717]">{{
                                    w.scheduledFor
                                        ? formatDate(w.scheduledFor)
                                        : '—'
                                }}</span
                                ><span
                                    v-if="isLate(w)"
                                    class="font-medium text-[#e11d48]"
                                >
                                    · {{ $t('Overdue') }}</span
                                ><template v-else>
                                    ·
                                    {{ w.vendor || $t('Unassigned') }}</template
                                ></span
                            >
                            <span
                                class="flex shrink-0 items-center gap-1 text-[13.5px] font-semibold text-[#171717]"
                                >{{ w.cost ? formatFCFA(w.cost) : '—'
                                }}<ChevronDown
                                    :size="15"
                                    class="text-[#a3a3a3] transition-transform duration-200"
                                    :class="
                                        expanded.has(w.id) ? 'rotate-180' : ''
                                    "
                            /></span>
                        </span>
                    </button>

                    <!-- Work order detail (status · details · notes · checklist) -->
                    <div
                        v-if="expanded.has(w.id)"
                        class="space-y-4 border-t border-[#f0f0f2] bg-[#fafafb] px-3.5 py-4"
                    >
                        <p class="text-[12.5px] text-[#737373]">
                            {{ $t('Created :a', { a: formatDate(w.createdAt) })
                            }}<template v-if="w.completedAt">
                                ·
                                {{
                                    $t('Completed :a', {
                                        a: formatDate(w.completedAt),
                                    })
                                }}</template
                            >
                        </p>

                        <div>
                            <p
                                class="mb-1.5 text-[11px] font-semibold tracking-wide text-[#737373] uppercase"
                            >
                                {{ $t('Status') }}
                            </p>
                            <div
                                class="grid grid-cols-2 gap-1.5 min-[400px]:grid-cols-4"
                            >
                                <button
                                    v-for="s in STATUSES"
                                    :key="s"
                                    class="min-h-10 rounded-xl px-1.5 text-[12.5px] font-semibold transition"
                                    :class="
                                        w.status === s
                                            ? 'bg-[#0071e3] text-white'
                                            : 'bg-white shadow-[0_0_0_1px_rgba(0,0,0,.08)] active:bg-black/5'
                                    "
                                    @click="setStatus(w.id, s)"
                                >
                                    {{ $t(s) }}
                                </button>
                            </div>
                        </div>

                        <dl
                            class="space-y-2 rounded-xl bg-white p-3 text-[13px] ring-1 ring-black/5"
                        >
                            <div class="flex justify-between gap-3">
                                <dt class="text-[#737373]">{{ $t('Type') }}</dt>
                                <dd class="font-medium">{{ $t(w.type) }}</dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-[#737373]">
                                    {{ $t('Vendor') }}
                                </dt>
                                <dd class="text-right font-medium">
                                    {{ w.vendor || '—' }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-[#737373]">{{ $t('Shop') }}</dt>
                                <dd class="text-right font-medium">
                                    {{ shopOf(w.shopId)?.code }} ·
                                    {{ shopOf(w.shopId)?.floor }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-[#737373]">{{ $t('Cost') }}</dt>
                                <dd class="font-medium tabular-nums">
                                    {{ w.cost ? formatFCFA(w.cost) : '—' }}
                                </dd>
                            </div>
                        </dl>

                        <div
                            class="rounded-xl bg-white p-3 ring-1 ring-black/5"
                        >
                            <p
                                class="mb-1 text-[11px] font-semibold tracking-wide text-[#737373] uppercase"
                            >
                                {{ $t('Notes') }}
                            </p>
                            <p class="text-[13px] leading-5 text-[#44474e]">
                                {{ w.notes || $t('No notes.') }}
                            </p>
                        </div>

                        <div
                            class="rounded-xl bg-white p-3 ring-1 ring-black/5"
                        >
                            <div class="mb-2 flex items-center justify-between">
                                <p
                                    class="text-[11px] font-semibold tracking-wide text-[#737373] uppercase"
                                >
                                    {{ $t('Checklist') }}
                                </p>
                                <span
                                    v-if="w.checklist.length"
                                    class="text-[12px] text-[#a3a3a3] tabular-nums"
                                    >{{ checks(w) }}</span
                                >
                            </div>
                            <ul v-if="w.checklist.length" class="space-y-1">
                                <li v-for="c in w.checklist" :key="c.label">
                                    <label
                                        class="flex min-h-10 cursor-pointer items-center gap-3 text-[13.5px]"
                                        :class="
                                            c.done
                                                ? 'text-[#a3a3a3] line-through'
                                                : 'text-[#171717]'
                                        "
                                    >
                                        <input
                                            v-model="c.done"
                                            @change="saveChecklist(w, fail)"
                                            type="checkbox"
                                            class="size-5 shrink-0 accent-[#0071e3]"
                                        />{{ $tr(c.label) }}
                                    </label>
                                </li>
                            </ul>
                            <p v-else class="text-[13px] text-[#a3a3a3]">
                                {{ $t('No checklist for this type of work.') }}
                            </p>
                        </div>

                        <button
                            class="m-ripple flex h-11 w-full items-center justify-center rounded-xl bg-white text-[14px] font-semibold text-[#0071e3] shadow-[0_0_0_1px_rgba(0,0,0,.1)]"
                            @click="push('MShopDetail', { id: w.shopId })"
                        >
                            {{ $t('Open shop') }}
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
                    {{ $t('No work orders match your filters.') }}
                </p>
                <button
                    class="mt-1 text-[14px] font-semibold text-[#0071e3]"
                    @click="reset"
                >
                    {{ $t('Reset filters') }}
                </button>
            </div>

            <MPager
                v-if="total > PER"
                :page="page"
                :pages="pages"
                :from="from"
                :to="to"
                :total="total"
                @go="goTo"
            />
        </section>

        <!-- FAB: New work order -->
        <template v-if="sel.on" #bottom>
            <MSelectBar :sel="sel" type="workOrder" :all-ids="rows.map((x) => x.id)" @deleted="server.reload()" />
        </template>
        <template v-else #bottom>
            <div class="pointer-events-none flex justify-end px-4 pb-4">
                <button
                    class="pointer-events-auto grid size-14 place-items-center rounded-full bg-[#0071e3] text-white shadow-[0_1px_3px_rgba(0,0,0,.3),0_4px_8px_3px_rgba(0,0,0,.15)] transition-colors active:bg-[#0062c4]"
                    :aria-label="$t('New work order')"
                    @click="openSheet('NewWorkOrderSheet')"
                >
                    <Plus :size="26" :stroke-width="2.2" />
                </button>
            </div>
        </template>
    </MPage>
</template>
