<script setup lang="ts">
import { transChoice } from 'laravel-vue-i18n';
import BulkDeleteButton from './BulkDeleteButton.vue';
import RowDeleteButton from './RowDeleteButton.vue';
import {
    Banknote,
    CalendarDays,
    ChevronDown,
    ClipboardList,
    Flag,
    HardHat,
    Pencil,
    Plus,
    Search,
    StickyNote,
    Store,
    Wrench,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import PaginationComponent from './PaginationComponent.vue';
import {
    OP_TYPES,
    PRIORITIES,
    STATUSES,
    createWorkOrder,
    isLate,
    saveChecklist,
    setOrderStatus,
    updateWorkOrder,
    workOrders,
    type OpStatus,
    type OpType,
    type Priority,
} from './operations';
import {
    TODAY,
    btnPrimary,
    card,
    formatDate,
    inputCls,
    labelCls,
} from './shared';
import SlideOver from './SlideOver.vue';
import StatStrip from './StatStrip.vue';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const { state, pushToast } = useBoutikFlowStore();

const fail = (m: string) => pushToast('Could not save', m, 'amber');

const shopOf = (id: string) => state.shops.find((s) => s.id === id);
// Only orders for shops the acting user can see
const orders = computed(() => workOrders.filter((w) => shopOf(w.shopId)));

const TABS = ['All', ...STATUSES] as const;
type Tab = (typeof TABS)[number];
const tab = ref<Tab>('All');
const q = ref('');
const page = ref(1);
const PER = 8;
const showFilters = ref(false);
const typeF = ref('');
const priorityF = ref('');
const zoneF = ref('');
const activeFilterCount = computed(
    () => [typeF.value, priorityF.value, zoneF.value].filter(Boolean).length,
);
const zoneOpts = computed(() =>
    [...new Set(state.shops.map((s) => s.complexName))].sort(),
);

const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return orders.value.filter((w) => {
        const shop = shopOf(w.shopId)!;
        return (
            (tab.value === 'All' || w.status === tab.value) &&
            (!typeF.value || w.type === typeF.value) &&
            (!priorityF.value || w.priority === priorityF.value) &&
            (!zoneF.value || shop.complexName === zoneF.value) &&
            (!s ||
                `${w.title} ${shop.code} ${w.vendor} ${w.type}`
                    .toLowerCase()
                    .includes(s))
        );
    });
});
const pages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / PER)),
);
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
watch([tab, q, typeF, priorityF, zoneF], () => {
    page.value = 1;
    expanded.value = new Set();
});
const tabCount = (t: Tab) =>
    t === 'All'
        ? orders.value.length
        : orders.value.filter((w) => w.status === t).length;

// ── Stats ──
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

// ── Expand + select ──
const expanded = ref<Set<string>>(new Set());
const toggle = (id: string) => {
    const n = new Set(expanded.value);
    n.has(id) ? n.delete(id) : n.add(id);
    expanded.value = n;
};
const selected = ref<Set<string>>(new Set());
const allIds = computed(() => filtered.value.map((w) => w.id));
const isAll = computed(
    () =>
        allIds.value.length > 0 &&
        allIds.value.every((i) => selected.value.has(i)),
);
const toggleSel = (id: string) => {
    const n = new Set(selected.value);
    n.has(id) ? n.delete(id) : n.add(id);
    selected.value = n;
};
const toggleAll = () => {
    selected.value = isAll.value ? new Set() : new Set(allIds.value);
};
const markDone = () => {
    const ids = [...selected.value];
    ids.forEach((id) => setOrderStatus(id, 'Done', fail));
    pushToast(
        transChoice(':a work order completed|:a work orders completed', ids.length, { a: String(ids.length) }),
        undefined,
        'emerald',
    );
    selected.value = new Set();
};

const prioTone: Record<Priority, string> = {
    Low: 'bg-slate-100 text-slate-600',
    Medium: 'bg-sky-50 text-sky-700',
    High: 'bg-amber-50 text-amber-700',
    Urgent: 'bg-rose-50 text-rose-700',
};
const statusDot: Record<OpStatus, string> = {
    Open: 'bg-slate-400',
    Scheduled: 'bg-bf-accent',
    'In progress': 'bg-[#FF9500]',
    Done: 'bg-emerald-500',
};
const checkProgress = (w: { checklist: { done: boolean }[] }) =>
    `${w.checklist.filter((c) => c.done).length}/${w.checklist.length}`;

// ── New work order ──
const modal = ref(false);
const blank = () => ({
    shopId: state.shops[0]?.id ?? '',
    type: 'Repair' as OpType,
    title: '',
    notes: '',
    priority: 'Medium' as Priority,
    vendor: '',
    scheduledFor: '',
    cost: 0,
});
const form = reactive(blank());
const editingId = ref<string | null>(null);
const openNew = () => {
    editingId.value = null;
    Object.assign(form, blank());
    modal.value = true;
};
const openEdit = (w: (typeof workOrders)[number]) => {
    editingId.value = w.id;
    Object.assign(form, {
        shopId: w.shopId,
        type: w.type,
        title: w.title,
        notes: w.notes ?? '',
        priority: w.priority,
        vendor: w.vendor ?? '',
        scheduledFor: w.scheduledFor ?? '',
        cost: w.cost,
    });
    modal.value = true;
};
const submit = () => {
    if (!form.shopId || !form.title.trim()) return;
    if (editingId.value) {
        updateWorkOrder(
            editingId.value,
            {
                title: form.title.trim(),
                notes: form.notes,
                priority: form.priority,
                vendor: form.vendor,
                scheduledFor: form.scheduledFor,
                cost: Number(form.cost) || 0,
            },
            fail,
        );
        modal.value = false;
        pushToast('Work order updated', form.title.trim(), 'emerald');
        return;
    }
    createWorkOrder(
        { ...form, title: form.title.trim(), cost: Number(form.cost) || 0 },
        fail,
    );
    modal.value = false;
    tab.value = 'All';
    pushToast(
        'Work order created',
        `${shopOf(form.shopId)?.code} · ${form.title.trim()}`,
        'emerald',
    );
};
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
                >
                    {{ $t('Operations') }}
                </p>
                <h1
                    class="text-[28px] font-semibold tracking-tight text-slate-900"
                >
                    {{ $t('Shop operations') }}
                </h1>
                <p class="text-sm text-slate-500">
                    {{
                        $t(
                            'Repairs, inspections, cleaning and move-in / move-out checks across your shops',
                        )
                    }}
                </p>
            </div>
            <button :class="btnPrimary" class="!rounded-xl" @click="openNew">
                <Plus class="h-4 w-4" />{{ $t('New work order') }}
            </button>
        </div>

        <StatStrip
            :lead="{
                label: 'Open work orders',
                value: open.length,
                note: $t(':a estimated', { a: formatFCFA(pipeline) }),
            }"
            :items="[
                {
                    label: 'Overdue',
                    value: late,
                    tone: late ? 'text-rose-600' : undefined,
                },
                {
                    label: 'High priority',
                    value: urgent,
                    tone: urgent ? 'text-amber-600' : undefined,
                },
                { label: 'Spent on completed work', value: formatFCFA(spend) },
                {
                    label: 'Completed',
                    value: tabCount('Done'),
                    tone: 'text-emerald-600',
                    onClick: () => (tab = 'Done'),
                },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{ $t('Work orders') }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{
                        $t(
                            'Open a row to update its status and tick off the checklist.',
                        )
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
                    :placeholder="$t('Title, shop, vendor…')"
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
                                >{{ $t('Type') }}</label
                            ><select v-model="typeF" :class="inputCls">
                                <option value="">{{ $t('All types') }}</option>
                                <option
                                    v-for="t in OP_TYPES"
                                    :key="t"
                                    :value="t"
                                >
                                    {{ $tr(t) }}
                                </option>
                            </select>
                        </div>
                        <div class="w-40">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('Priority') }}</label
                            ><select v-model="priorityF" :class="inputCls">
                                <option value="">{{ $t('Any') }}</option>
                                <option
                                    v-for="p in PRIORITIES"
                                    :key="p"
                                    :value="p"
                                >
                                    {{ $tr(p) }}
                                </option>
                            </select>
                        </div>
                        <div class="w-56">
                            <label
                                class="mb-1 block text-[11px] font-medium text-slate-500"
                                >{{ $t('Zone') }}</label
                            ><select v-model="zoneF" :class="inputCls">
                                <option value="">{{ $t('All zones') }}</option>
                                <option
                                    v-for="z in zoneOpts"
                                    :key="z"
                                    :value="z"
                                >
                                    {{ $tr(z) }}
                                </option>
                            </select>
                        </div>
                        <button
                            v-if="activeFilterCount || q || tab !== 'All'"
                            type="button"
                            class="ml-auto h-[38px] rounded-xl px-3 text-[12px] font-medium text-slate-500 transition hover:bg-slate-200/60 hover:text-slate-800"
                            @click="
                                typeF = priorityF = zoneF = '';
                                q = '';
                                tab = 'All';
                            "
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
                            <th class="w-12 p-3.5 pl-6">
                                <input
                                    type="checkbox"
                                    class="bf-check"
                                    :checked="isAll"
                                    :indeterminate="selected.size > 0 && !isAll"
                                    :disabled="!filtered.length"
                                    :aria-label="$t('Select all')"
                                    @change="toggleAll"
                                />
                            </th>
                            <th class="p-3.5 text-left">
                                {{ $t('Work order') }}
                            </th>
                            <th class="p-3.5 text-left">{{ $t('Shop') }}</th>
                            <th class="p-3.5 text-left">
                                {{ $t('Priority') }}
                            </th>
                            <th class="p-3.5 text-left">
                                {{ $t('Scheduled') }}
                            </th>
                            <th class="p-3.5 text-right">{{ $t('Cost') }}</th>
                            <th class="p-3.5 text-left">
                                {{ $t('Status') }}
                            </th>
                            <th class="w-12 p-3.5 pr-6" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template v-for="w in rows" :key="w.id">
                            <tr
                                class="cursor-pointer transition"
                                :class="
                                    expanded.has(w.id)
                                        ? 'bg-slate-50'
                                        : selected.has(w.id)
                                          ? 'bg-bf-accent/[0.04]'
                                          : 'hover:bg-slate-50/70'
                                "
                                @click="toggle(w.id)"
                            >
                                <td class="w-12 p-3.5 pl-6" @click.stop>
                                    <input
                                        type="checkbox"
                                        class="bf-check"
                                        :checked="selected.has(w.id)"
                                        :aria-label="$t('Select :a', { a: String(w.title) })"
                                        @change="toggleSel(w.id)"
                                    />
                                </td>
                                <td class="p-3.5">
                                    <div class="flex items-center gap-3">
                                        <div>
                                            <p
                                                class="font-medium text-slate-900"
                                            >
                                                {{ w.title }}
                                            </p>
                                            <p
                                                class="mt-0.5 text-xs text-slate-400"
                                            >
                                                {{ $tr(w.type)
                                                }}<template
                                                    v-if="w.checklist.length"
                                                >
                                                    · {{ checkProgress(w) }}
                                                    {{ $t('checks') }}</template
                                                >
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="rounded bg-slate-100 px-1.5 text-xs font-semibold text-slate-600 tabular-nums"
                                        >{{ shopOf(w.shopId)?.code }}</span
                                    >
                                    <p class="mt-0.5 text-xs text-slate-400">
                                        {{ shopOf(w.shopId)?.complexName }}
                                    </p>
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[11px] font-medium"
                                        :class="prioTone[w.priority]"
                                        >{{ $tr(w.priority) }}</span
                                    >
                                </td>
                                <td class="p-3.5">
                                    <p class="text-slate-700 tabular-nums">
                                        {{
                                            w.scheduledFor
                                                ? formatDate(w.scheduledFor)
                                                : '—'
                                        }}
                                    </p>
                                    <p
                                        v-if="isLate(w)"
                                        class="mt-0.5 text-xs font-medium text-rose-600"
                                    >
                                        {{ $t('Overdue') }}
                                    </p>
                                    <p
                                        v-else
                                        class="mt-0.5 text-xs text-slate-400"
                                    >
                                        {{ w.vendor || $t('Unassigned') }}
                                    </p>
                                </td>
                                <td
                                    class="p-3.5 text-right text-slate-700 tabular-nums"
                                >
                                    {{ w.cost ? formatFCFA(w.cost) : '—' }}
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="inline-flex items-center gap-2 text-[12.5px] font-medium text-slate-700"
                                        ><i
                                            class="h-2 w-2 rounded-full"
                                            :class="statusDot[w.status]"
                                        />{{ $t(w.status) }}</span
                                    >
                                </td>
                                <td class="p-3.5 pr-6 text-right" @click.stop>
                                    <div class="flex items-center justify-end gap-1">
                                    <button
                                        type="button"
                                        class="grid h-8 w-8 place-items-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-bf-accent"
                                        :aria-label="$t('Edit work order')"
                                        :title="$t('Edit work order')"
                                        @click="openEdit(w)"
                                    >
                                        <Pencil class="h-4 w-4" />
                                    </button>
                                    <RowDeleteButton type="workOrder" :id="w.id" :name="w.title" />
                                    </div>
                                </td>
                            </tr>
                            <Transition
                                name="bf-unfold"
                                :duration="{ enter: 380, leave: 200 }"
                            >
                                <tr v-if="expanded.has(w.id)">
                                    <td
                                        colspan="8"
                                        class="border-t border-slate-100 bg-slate-50 p-0"
                                    >
                                        <div class="bf-unfold-grid">
                                            <div class="bf-unfold-inner">
                                                <div class="px-6 pt-5 pb-6">
                                                    <div
                                                        class="mb-4 flex flex-wrap items-center justify-between gap-3"
                                                    >
                                                        <p
                                                            class="text-[13px] text-slate-500"
                                                        >
                                                            <span
                                                                class="font-medium text-slate-900"
                                                                >{{
                                                                    w.title
                                                                }}</span
                                                            >
                                                            ·
                                                            {{
                                                                $t(
                                                                    'Created :a',
                                                                    {
                                                                        a: formatDate(
                                                                            w.createdAt,
                                                                        ),
                                                                    },
                                                                )
                                                            }}<template
                                                                v-if="
                                                                    w.completedAt
                                                                "
                                                            >
                                                                ·
                                                                {{
                                                                    $t(
                                                                        'Completed :a',
                                                                        {
                                                                            a: formatDate(
                                                                                w.completedAt,
                                                                            ),
                                                                        },
                                                                    )
                                                                }}</template
                                                            >
                                                        </p>
                                                        <div
                                                            class="flex rounded-xl bg-white p-0.5 ring-1 ring-slate-200"
                                                        >
                                                            <button
                                                                v-for="s in STATUSES"
                                                                :key="s"
                                                                class="h-7 rounded-[10px] px-3 text-[12px] font-medium transition"
                                                                :class="
                                                                    w.status ===
                                                                    s
                                                                        ? 'bg-bf-accent text-white'
                                                                        : 'text-slate-600 hover:bg-slate-100'
                                                                "
                                                                @click.stop="
                                                                    setOrderStatus(
                                                                        w.id,
                                                                        s,
                                                                        fail,
                                                                    )
                                                                "
                                                            >
                                                                {{ $t(s) }}
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <div
                                                        class="grid grid-cols-1 gap-3 md:grid-cols-3"
                                                    >
                                                        <div
                                                            class="rounded-xl border border-slate-100 bg-white p-4"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                            >
                                                                {{
                                                                    $t(
                                                                        'Details',
                                                                    )
                                                                }}
                                                            </p>
                                                            <dl
                                                                class="space-y-2 text-[12.5px]"
                                                            >
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Type',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium"
                                                                    >
                                                                        {{
                                                                            $tr(w.type)
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Vendor',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium"
                                                                    >
                                                                        {{
                                                                            w.vendor ||
                                                                            '—'
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Shop',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium"
                                                                    >
                                                                        {{
                                                                            shopOf(
                                                                                w.shopId,
                                                                            )
                                                                                ?.code
                                                                        }}
                                                                        ·
                                                                        {{
                                                                            shopOf(
                                                                                w.shopId,
                                                                            )
                                                                                ?.floor
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                                <div
                                                                    class="flex justify-between"
                                                                >
                                                                    <dt
                                                                        class="text-slate-500"
                                                                    >
                                                                        {{
                                                                            $t(
                                                                                'Cost',
                                                                            )
                                                                        }}
                                                                    </dt>
                                                                    <dd
                                                                        class="font-medium tabular-nums"
                                                                    >
                                                                        {{
                                                                            w.cost
                                                                                ? formatFCFA(
                                                                                      w.cost,
                                                                                  )
                                                                                : '—'
                                                                        }}
                                                                    </dd>
                                                                </div>
                                                            </dl>
                                                        </div>
                                                        <div
                                                            class="rounded-xl border border-slate-100 bg-white p-4"
                                                        >
                                                            <p
                                                                class="mb-3 text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                            >
                                                                {{
                                                                    $t('Notes')
                                                                }}
                                                            </p>
                                                            <p
                                                                class="text-[12.5px] leading-relaxed text-slate-600"
                                                            >
                                                                {{
                                                                    w.notes ||
                                                                    $t(
                                                                        'No notes.',
                                                                    )
                                                                }}
                                                            </p>
                                                        </div>
                                                        <div
                                                            class="rounded-xl border border-slate-100 bg-white p-4"
                                                        >
                                                            <div
                                                                class="mb-3 flex items-center justify-between"
                                                            >
                                                                <p
                                                                    class="text-[10px] font-medium tracking-[0.18em] text-slate-400 uppercase"
                                                                >
                                                                    {{
                                                                        $t(
                                                                            'Checklist',
                                                                        )
                                                                    }}
                                                                </p>
                                                                <span
                                                                    v-if="
                                                                        w
                                                                            .checklist
                                                                            .length
                                                                    "
                                                                    class="text-[11px] text-slate-400 tabular-nums"
                                                                    >{{
                                                                        checkProgress(
                                                                            w,
                                                                        )
                                                                    }}</span
                                                                >
                                                            </div>
                                                            <ul
                                                                v-if="
                                                                    w.checklist
                                                                        .length
                                                                "
                                                                class="space-y-2"
                                                            >
                                                                <li
                                                                    v-for="c in w.checklist"
                                                                    :key="
                                                                        c.label
                                                                    "
                                                                >
                                                                    <label
                                                                        class="flex cursor-pointer items-center gap-2.5 text-[12.5px]"
                                                                        :class="
                                                                            c.done
                                                                                ? 'text-slate-400 line-through'
                                                                                : 'text-slate-700'
                                                                        "
                                                                        ><input
                                                                            v-model="
                                                                                c.done
                                                                            "
                                                                            type="checkbox"
                                                                            class="bf-check"
                                                                            @click.stop
                                                                            @change="
                                                                                saveChecklist(
                                                                                    w,
                                                                                    fail,
                                                                                )
                                                                            "
                                                                        />{{
                                                                            $tr(c.label)
                                                                        }}</label
                                                                    >
                                                                </li>
                                                            </ul>
                                                            <p
                                                                v-else
                                                                class="text-[12.5px] text-slate-400"
                                                            >
                                                                {{
                                                                    $t(
                                                                        'No checklist for this type of work.',
                                                                    )
                                                                }}
                                                            </p>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </Transition>
                        </template>
                        <tr v-if="!rows.length">
                            <td
                                colspan="8"
                                class="p-10 text-center text-slate-500"
                            >
                                {{ $t('No work orders match your filters.') }}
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
                @change-page="
                    page = $event;
                    expanded = new Set();
                "
            />
        </section>

        <Teleport to="body">
            <Transition name="bf-fade">
                <div
                    v-if="selected.size"
                    class="pointer-events-none fixed inset-x-0 bottom-8 z-40 flex justify-center px-5"
                >
                    <div
                        class="pointer-events-auto flex items-center gap-3 rounded-full bg-slate-900 py-1.5 pr-1.5 pl-5 text-white shadow-2xl"
                    >
                        <p class="text-[13px] tabular-nums">
                            <b>{{ selected.size }}</b> {{ $t('selected') }}
                        </p>
                        <div class="h-5 w-px bg-white/15" />
                        <button
                            class="h-8 rounded-xl bg-white px-4 text-[12.5px] font-medium text-slate-900 transition hover:bg-slate-100"
                            @click="markDone"
                        >
                            {{ $t('Mark as done') }}
                        </button>
                        <BulkDeleteButton type="workOrder" :ids="selected" @done="selected = new Set()" />
                        <button
                            class="grid h-8 w-8 place-items-center rounded-xl text-white/60 transition hover:bg-white/10 hover:text-white"
                            :aria-label="$t('Clear selection')"
                            @click="selected = new Set()"
                        >
                            ✕
                        </button>
                    </div>
                </div>
            </Transition>

            <SlideOver
                :open="modal"
                :title="editingId ? $t('Edit work order') : $t('New work order')"
                @close="modal = false"
            >
                <form id="wo-form" class="space-y-5" @submit.prevent="submit">
                    <section class="space-y-4">
                        <p
                            class="text-[11px] font-semibold tracking-wide text-slate-400 uppercase"
                        >
                            {{ $t('Job') }}
                        </p>
                        <div>
                            <label :class="labelCls">{{ $t('Shop') }}</label>
                            <div class="relative">
                                <Store
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><select
                                    v-model="form.shopId"
                                    required
                                    :disabled="!!editingId"
                                    :class="inputCls"
                                    class="!pl-9"
                                >
                                    <option
                                        v-for="s in state.shops"
                                        :key="s.id"
                                        :value="s.id"
                                    >
                                        {{ s.code }} · {{ s.complexName }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label :class="labelCls">{{ $t('Type') }}</label>
                            <div class="relative">
                                <Wrench
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><select
                                    v-model="form.type"
                                    :disabled="!!editingId"
                                    :class="inputCls"
                                    class="!pl-9"
                                >
                                    <option
                                        v-for="t in OP_TYPES"
                                        :key="t"
                                        :value="t"
                                    >
                                        {{ $tr(t) }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label :class="labelCls">{{ $t('Title') }}</label>
                            <div class="relative">
                                <ClipboardList
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><input
                                    v-model="form.title"
                                    required
                                    :placeholder="
                                        $t('Replace the shutter lock')
                                    "
                                    :class="inputCls"
                                    class="!pl-9"
                                />
                            </div>
                        </div>
                        <div>
                            <label :class="labelCls">{{
                                $t('Priority')
                            }}</label>
                            <div class="relative">
                                <Flag
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><select
                                    v-model="form.priority"
                                    :class="inputCls"
                                    class="!pl-9"
                                >
                                    <option
                                        v-for="p in PRIORITIES"
                                        :key="p"
                                        :value="p"
                                    >
                                        {{ $tr(p) }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label :class="labelCls">{{ $t('Notes') }}</label>
                            <div class="relative">
                                <StickyNote
                                    class="pointer-events-none absolute top-3 left-3 h-4 w-4 text-slate-400"
                                /><textarea
                                    v-model="form.notes"
                                    rows="3"
                                    :class="inputCls"
                                    class="resize-none !pl-9"
                                />
                            </div>
                        </div>
                    </section>
                    <section
                        class="space-y-4 border-t border-slate-200/70 pt-5"
                    >
                        <p
                            class="text-[11px] font-semibold tracking-wide text-slate-400 uppercase"
                        >
                            {{ $t('Schedule & cost') }}
                        </p>
                        <div>
                            <label :class="labelCls">{{
                                $t('Scheduled for')
                            }}</label>
                            <div class="relative">
                                <CalendarDays
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><input
                                    v-model="form.scheduledFor"
                                    type="date"
                                    :min="TODAY"
                                    :class="inputCls"
                                    class="!pl-9"
                                />
                            </div>
                        </div>
                        <div>
                            <label :class="labelCls">{{
                                $t('Vendor / technician')
                            }}</label>
                            <div class="relative">
                                <HardHat
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><input
                                    v-model="form.vendor"
                                    :class="inputCls"
                                    class="!pl-9"
                                />
                            </div>
                        </div>
                        <div>
                            <label :class="labelCls">{{
                                $t('Estimated cost (FCFA)')
                            }}</label>
                            <div class="relative">
                                <Banknote
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                                /><input
                                    v-model.number="form.cost"
                                    type="number"
                                    min="0"
                                    :class="inputCls"
                                    class="!pl-9 tabular-nums"
                                /><span
                                    class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-[11px] text-slate-400"
                                    >FCFA</span
                                >
                            </div>
                        </div>
                    </section>
                </form>
                <template #footer>
                    <button
                        type="submit"
                        form="wo-form"
                        :class="btnPrimary"
                        class="w-full !rounded-xl"
                    >
                        {{ editingId ? $t('Save changes') : $t('Create') }}
                    </button>
                </template>
            </SlideOver>
        </Teleport>
    </div>
</template>

<style scoped>
.bf-unfold-grid {
    display: grid;
    grid-template-rows: 1fr;
}
.bf-unfold-inner {
    overflow: hidden;
    min-height: 0;
}
.bf-unfold-enter-active,
.bf-unfold-leave-active {
    transition: opacity 0.3s ease;
}
.bf-unfold-enter-active .bf-unfold-grid,
.bf-unfold-leave-active .bf-unfold-grid {
    transition: grid-template-rows 0.38s cubic-bezier(0.22, 1, 0.36, 1);
}
.bf-unfold-enter-from,
.bf-unfold-leave-to {
    opacity: 0;
}
.bf-unfold-enter-from .bf-unfold-grid,
.bf-unfold-leave-to .bf-unfold-grid {
    grid-template-rows: 0fr;
}
</style>
