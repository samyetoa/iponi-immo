<script setup lang="ts">
import RowDeleteButton from './RowDeleteButton.vue';
import { BellRing, ChevronDown, Search, Send, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AvatarInitialsComponent from './AvatarInitialsComponent.vue';
import PaginationComponent from './PaginationComponent.vue';
import {
    CHANNELS,
    LEVELS,
    balanceOf,
    dueForAuto,
    lastReminder,
    levelFor,
    reminderLog,
    reminderSettings,
    remindersFor,
    renderMessage,
    sendReminders,
    type Channel,
    type Level,
} from './reminders';
import {
    btnGhost,
    btnPrimary,
    card,
    formatDate,
    inputCls,
    labelCls,
} from './shared';
import StatStrip from './StatStrip.vue';
import { formatFCFA, useBoutikFlowStore } from './useBoutikFlowStore';

const { state, getTenantById, pushToast } = useBoutikFlowStore();
type Invoice = (typeof state.invoices)[number];

const TABS = [
    ['overdue', 'Overdue tenants'],
    ['log', 'Sent log'],
    ['schedule', 'Schedule & templates'],
] as const;
type Tab = (typeof TABS)[number][0];
const tab = ref<Tab>('overdue');

const q = ref('');
const page = ref(1);
const PER = 8;
const showFilters = ref(false);
const levelF = ref<'' | Level>('');
const remindedF = ref<'' | 'never' | 'sent'>('');
const activeFilterCount = computed(
    () => [levelF.value, remindedF.value].filter(Boolean).length,
);

const tenantName = (i: { tenantId: string }) =>
    getTenantById(i.tenantId)?.businessName ?? '—';
const overdue = computed(() =>
    state.invoices
        .filter((i) => i.status === 'Overdue' && balanceOf(i) > 0)
        .sort((a, b) => b.daysLate - a.daysLate),
);
const levelOf = (i: Invoice) => levelFor(i.daysLate);

const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return overdue.value.filter(
        (i) =>
            (!levelF.value || levelOf(i) === levelF.value) &&
            (!remindedF.value ||
                (remindedF.value === 'never') === !lastReminder(i.id)) &&
            (!s ||
                `${tenantName(i)} ${i.shopCode} ${i.invoiceNumber} ${i.periodLabel}`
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
watch([tab, q, levelF, remindedF], () => {
    page.value = 1;
});

const logRows = computed(() => {
    const s = q.value.trim().toLowerCase();
    return reminderLog.filter(
        (r) =>
            !s ||
            `${r.tenantName} ${r.shopCode} ${r.invoiceNumber} ${r.channel} ${r.level}`
                .toLowerCase()
                .includes(s),
    );
});
const logPages = computed(() =>
    Math.max(1, Math.ceil(logRows.value.length / PER)),
);
const logPage = computed(() =>
    logRows.value.slice((page.value - 1) * PER, page.value * PER),
);

// ── Stats ──
const overdueTotal = computed(() =>
    overdue.value.reduce((a, i) => a + balanceOf(i), 0),
);
const tenantsOverdue = computed(
    () => new Set(overdue.value.map((i) => i.tenantId)).size,
);
const neverReminded = computed(
    () => overdue.value.filter((i) => !lastReminder(i.id)).length,
);
const finals = computed(
    () => overdue.value.filter((i) => levelOf(i) === 'Final notice').length,
);
const sentCount = computed(
    () => new Set(reminderLog.map((r) => `${r.invoiceId}|${r.sentAt}`)).size,
);

// ── Selection ──
const selected = ref<Set<string>>(new Set());
const allIds = computed(() => filtered.value.map((i) => i.id));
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

const levelBadge: Record<Level, string> = {
    Friendly: 'bg-sky-50 text-sky-700',
    Firm: 'bg-amber-50 text-amber-700',
    'Final notice': 'bg-rose-50 text-rose-700',
};

// ── Compose ──
const composeOpen = ref(false);
const targets = ref<Invoice[]>([]);
const channels = ref<Channel[]>([]);
const tone = ref<'auto' | Level>('auto');
const custom = ref('');
const editing = ref(false);

const openCompose = (list: Invoice[]) => {
    if (!list.length) {
        pushToast(
            'No overdue invoices',
            'Nothing to remind right now',
            'indigo',
        );
        return;
    }
    targets.value = list;
    channels.value = [...reminderSettings.channels];
    tone.value = 'auto';
    editing.value = false;
    custom.value = '';
    composeOpen.value = true;
};
const sample = computed(() => targets.value[0]);
const preview = computed(() => {
    const i = sample.value;
    if (!i) return '';
    return renderMessage(
        tone.value === 'auto' ? levelOf(i) : tone.value,
        i,
        tenantName(i),
    );
});
watch(
    preview,
    (p) => {
        if (!editing.value) custom.value = p;
    },
    { immediate: true },
);
const toggleChannel = (c: Channel) => {
    channels.value = channels.value.includes(c)
        ? channels.value.filter((x) => x !== c)
        : [...channels.value, c];
};

const send = () => {
    if (!channels.value.length) {
        pushToast(
            'Pick a channel',
            'Choose at least one way to reach the tenant',
            'amber',
        );
        return;
    }
    const single = targets.value.length === 1 && editing.value;
    const n = sendReminders(targets.value, getTenantById, {
        channels: channels.value,
        level: tone.value,
        message: single ? custom.value : undefined,
    });
    pushToast(
        `${n} reminder${n > 1 ? 's' : ''} sent`,
        `via ${channels.value.join(' + ')}`,
        'emerald',
    );
    composeOpen.value = false;
    selected.value = new Set();
};

const selectedInvoices = computed(() =>
    overdue.value.filter((i) => selected.value.has(i.id)),
);
const autoQueue = computed(() => dueForAuto(state.invoices));
const runAuto = () => {
    const list = autoQueue.value;
    const n = sendReminders(list, getTenantById, { by: 'Automatic' });
    pushToast(
        n
            ? `${n} automatic reminder${n > 1 ? 's' : ''} sent`
            : 'Nothing to send',
        n
            ? 'Each tenant got the template for their days late'
            : 'Every overdue tenant already has their current reminder',
        n ? 'emerald' : 'indigo',
    );
};
const toggleSettingChannel = (c: Channel) => {
    const l = reminderSettings.channels;
    reminderSettings.channels = l.includes(c)
        ? l.filter((x) => x !== c)
        : [...l, c];
};

const exportLog = () => {
    const csv = [
        [
            'Sent',
            'Tenant',
            'Shop',
            'Invoice',
            'Channel',
            'Level',
            'Amount',
            'By',
        ],
        ...reminderLog.map((r) => [
            r.sentAt,
            r.tenantName,
            r.shopCode,
            r.invoiceNumber,
            r.channel,
            r.level,
            r.amount,
            r.by,
        ]),
    ]
        .map((r) => r.map((c) => `"${c}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = 'boutikflow-reminders.csv';
    a.click();
};
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-[12px] font-semibold tracking-wide text-bf-accent uppercase"
                >
                    {{ $t('Billing') }}
                </p>
                <h1
                    class="text-[28px] font-semibold tracking-tight text-slate-900"
                >
                    {{ $t('Reminders') }}
                </h1>
                <p class="text-sm text-slate-500">
                    {{
                        $t(
                            'Chase overdue tenants by SMS, email or WhatsApp, manually or on a schedule',
                        )
                    }}
                </p>
            </div>
            <div class="flex gap-2">
                <button
                    :class="btnGhost"
                    class="!rounded-xl"
                    @click="tab = 'schedule'"
                >
                    {{ $t('Schedule') }}
                </button>
                <button
                    :class="btnPrimary"
                    class="!rounded-xl"
                    @click="
                        openCompose(
                            selectedInvoices.length
                                ? selectedInvoices
                                : overdue,
                        )
                    "
                >
                    <Send class="h-4 w-4" />{{
                        selectedInvoices.length
                            ? $t('Remind selected')
                            : $t('Remind all overdue')
                    }}
                </button>
            </div>
        </div>

        <StatStrip
            :lead="{
                label: 'Overdue balance',
                value: formatFCFA(overdueTotal),
                tone: 'text-rose-600',
            }"
            :items="[
                {
                    label: 'Overdue tenants',
                    value: tenantsOverdue,
                    note: overdue.length + ' invoices',
                },
                {
                    label: 'Never reminded',
                    value: neverReminded,
                    tone: neverReminded ? 'text-amber-600' : undefined,
                    onClick: () => {
                        tab = 'overdue';
                        remindedF = 'never';
                    },
                },
                {
                    label: 'Final notices due',
                    value: finals,
                    tone: finals ? 'text-rose-600' : undefined,
                    onClick: () => {
                        tab = 'overdue';
                        levelF = 'Final notice';
                    },
                },
                { label: 'Reminders sent', value: sentCount },
            ]"
        />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2
                    class="text-[16px] font-semibold tracking-[-0.01em] text-slate-900"
                >
                    {{
                        tab === 'log'
                            ? $t('Sent reminders')
                            : tab === 'schedule'
                              ? $t('Automatic reminders')
                              : $t('Overdue tenants')
                    }}
                </h2>
                <p class="mt-1 text-[12.5px] text-slate-500">
                    {{
                        tab === 'schedule'
                            ? $t(
                                  'Choose when reminders go out and what they say.',
                              )
                            : $t(
                                  'Tone escalates with days late: friendly, then firm, then a final notice.',
                              )
                    }}
                </p>
            </div>
            <div v-if="tab !== 'schedule'" class="relative w-full sm:w-80">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                />
                <input
                    v-model="q"
                    :class="inputCls"
                    class="!pl-9"
                    :placeholder="$t('Tenant, shop, invoice…')"
                />
            </div>
        </div>

        <section :class="card" class="w-full overflow-hidden">
            <div
                class="flex flex-wrap items-center gap-1 border-b border-slate-100 px-3.5"
            >
                <button
                    v-for="t in TABS"
                    :key="t[0]"
                    class="relative inline-flex items-center gap-2 px-3 py-3.5 text-[13px] font-medium whitespace-nowrap transition"
                    :class="
                        tab === t[0]
                            ? 'text-slate-900'
                            : 'text-slate-500 hover:text-slate-800'
                    "
                    @click="tab = t[0]"
                >
                    {{ $t(t[1])
                    }}<span
                        v-if="t[0] !== 'schedule'"
                        class="rounded-full bg-slate-100 px-1.5 text-[11px] tabular-nums"
                        >{{
                            t[0] === 'overdue'
                                ? overdue.length
                                : reminderLog.length
                        }}</span
                    >
                    <span
                        v-if="tab === t[0]"
                        class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-bf-accent"
                    />
                </button>
                <button
                    v-if="tab === 'overdue'"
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
                <button
                    v-if="tab === 'log' && reminderLog.length"
                    type="button"
                    class="ml-auto h-8 px-1 text-[12.5px] font-medium text-slate-600 transition hover:text-slate-900"
                    @click="exportLog"
                >
                    {{ $t('Export') }}
                </button>
            </div>

            <!-- Overdue -->
            <template v-if="tab === 'overdue'">
                <Transition name="bf-fade">
                    <div
                        v-if="showFilters"
                        class="border-b border-slate-100 bg-slate-50/70 px-6 py-4"
                    >
                        <div class="flex flex-wrap items-end gap-x-5 gap-y-4">
                            <div class="w-48">
                                <label
                                    class="mb-1 block text-[11px] font-medium text-slate-500"
                                    >{{ $t('Level') }}</label
                                ><select v-model="levelF" :class="inputCls">
                                    <option value="">
                                        {{ $t('All levels') }}
                                    </option>
                                    <option
                                        v-for="l in LEVELS"
                                        :key="l"
                                        :value="l"
                                    >
                                        {{ l }}
                                    </option>
                                </select>
                            </div>
                            <div class="w-48">
                                <label
                                    class="mb-1 block text-[11px] font-medium text-slate-500"
                                    >{{ $t('Reminded') }}</label
                                ><select v-model="remindedF" :class="inputCls">
                                    <option value="">{{ $t('Any') }}</option>
                                    <option value="never">
                                        {{ $t('Never reminded') }}
                                    </option>
                                    <option value="sent">
                                        {{ $t('Already reminded') }}
                                    </option>
                                </select>
                            </div>
                            <button
                                v-if="activeFilterCount || q"
                                type="button"
                                class="ml-auto h-[38px] rounded-xl px-3 text-[12px] font-medium text-slate-500 transition hover:bg-slate-200/60 hover:text-slate-800"
                                @click="
                                    levelF = '';
                                    remindedF = '';
                                    q = '';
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
                                        :indeterminate="
                                            selected.size > 0 && !isAll
                                        "
                                        :disabled="!filtered.length"
                                        :aria-label="$t('Select all')"
                                        @change="toggleAll"
                                    />
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Tenant') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Invoice') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Days late') }}
                                </th>
                                <th class="p-3.5 text-right">
                                    {{ $t('Balance') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Last reminder') }}
                                </th>
                                <th class="w-28 p-3.5 pr-6" />
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="i in rows"
                                :key="i.id"
                                class="transition"
                                :class="
                                    selected.has(i.id)
                                        ? 'bg-bf-accent/[0.04]'
                                        : 'hover:bg-slate-50/70'
                                "
                            >
                                <td class="w-12 p-3.5 pl-6">
                                    <input
                                        type="checkbox"
                                        class="bf-check"
                                        :checked="selected.has(i.id)"
                                        :aria-label="`Select ${i.invoiceNumber}`"
                                        @change="toggleSel(i.id)"
                                    />
                                </td>
                                <td class="p-3.5">
                                    <div class="flex items-center gap-2.5">
                                        <AvatarInitialsComponent
                                            :name="tenantName(i)"
                                            size="sm"
                                            variant="soft"
                                        />
                                        <div>
                                            <p
                                                class="font-medium text-slate-900"
                                            >
                                                {{ tenantName(i) }}
                                            </p>
                                            <p class="text-xs text-slate-400">
                                                {{
                                                    getTenantById(i.tenantId)
                                                        ?.phone
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-3.5">
                                    <p
                                        class="font-medium text-slate-800 tabular-nums"
                                    >
                                        {{ i.invoiceNumber }}
                                    </p>
                                    <p
                                        class="mt-0.5 flex items-center gap-1.5 text-xs text-slate-400"
                                    >
                                        <span
                                            class="rounded bg-slate-100 px-1.5 font-semibold text-slate-600 tabular-nums"
                                            >{{ i.shopCode }}</span
                                        >{{ i.periodLabel }}
                                    </p>
                                </td>
                                <td class="p-3.5">
                                    <p
                                        class="font-semibold text-rose-600 tabular-nums"
                                    >
                                        {{ i.daysLate }}d
                                    </p>
                                    <span
                                        class="mt-0.5 inline-block rounded-full px-2 py-0.5 text-[11px] font-medium"
                                        :class="levelBadge[levelOf(i)]"
                                        >{{ levelOf(i) }}</span
                                    >
                                </td>
                                <td
                                    class="p-3.5 text-right font-semibold text-slate-900 tabular-nums"
                                >
                                    {{ formatFCFA(balanceOf(i)) }}
                                </td>
                                <td class="p-3.5">
                                    <template v-if="lastReminder(i.id)"
                                        ><p class="text-slate-700 tabular-nums">
                                            {{
                                                formatDate(
                                                    lastReminder(i.id)!.sentAt,
                                                )
                                            }}
                                        </p>
                                        <p
                                            class="mt-0.5 text-xs text-slate-400"
                                        >
                                            {{ lastReminder(i.id)!.level }} ·
                                            {{ remindersFor(i.id).length }}×
                                        </p></template
                                    >
                                    <span
                                        v-else
                                        class="text-xs font-medium text-amber-600"
                                        >{{ $t('Never reminded') }}</span
                                    >
                                </td>
                                <td class="p-3.5 pr-6 text-right">
                                    <button
                                        class="h-8 rounded-xl border border-slate-200 bg-white px-3.5 text-[12.5px] font-medium text-slate-700 transition hover:bg-slate-50"
                                        @click="openCompose([i])"
                                    >
                                        {{ $t('Remind') }}
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="!rows.length">
                                <td
                                    colspan="7"
                                    class="p-10 text-center text-slate-500"
                                >
                                    {{
                                        overdue.length
                                            ? $t(
                                                  'No overdue tenants match your filters.',
                                              )
                                            : $t(
                                                  'No overdue tenants. Everyone is up to date.',
                                              )
                                    }}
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
            </template>

            <!-- Log -->
            <template v-else-if="tab === 'log'">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead
                            class="bg-slate-50 text-[11px] tracking-wide text-slate-500 uppercase"
                        >
                            <tr>
                                <th class="p-3.5 pl-6 text-left">
                                    {{ $t('Sent') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Tenant') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Channel') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Level') }}
                                </th>
                                <th class="p-3.5 text-left">
                                    {{ $t('Message') }}
                                </th>
                                <th class="p-3.5 text-right">
                                    {{ $t('Amount') }}
                                </th>
                                <th class="p-3.5 pr-6 text-left">
                                    {{ $t('By') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="r in logPage"
                                :key="r.id"
                                class="hover:bg-slate-50/70"
                            >
                                <td
                                    class="p-3.5 pl-6 text-slate-700 tabular-nums"
                                >
                                    {{ formatDate(r.sentAt) }}
                                </td>
                                <td class="p-3.5">
                                    <p class="font-medium text-slate-900">
                                        {{ r.tenantName }}
                                    </p>
                                    <p class="text-xs text-slate-400">
                                        {{ r.shopCode }} · {{ r.invoiceNumber }}
                                    </p>
                                </td>
                                <td class="p-3.5 text-slate-700">
                                    {{ r.channel }}
                                </td>
                                <td class="p-3.5">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[11px] font-medium"
                                        :class="levelBadge[r.level]"
                                        >{{ r.level }}</span
                                    >
                                </td>
                                <td
                                    class="max-w-xs truncate p-3.5 text-slate-500"
                                    :title="r.message"
                                >
                                    {{ r.message }}
                                </td>
                                <td class="p-3.5 text-right tabular-nums">
                                    {{ formatFCFA(r.amount) }}
                                </td>
                                <td class="p-3.5 pr-6 text-slate-500">
                                    <div class="flex items-center justify-between gap-2">
                                        <span>{{ r.by }}</span>
                                        <RowDeleteButton type="reminder" :id="r.id" :name="`${r.tenantName} · ${r.invoiceNumber}`" />
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!logPage.length">
                                <td
                                    colspan="7"
                                    class="p-10 text-center text-slate-500"
                                >
                                    {{ $t('No reminders sent yet.') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <PaginationComponent
                    :current-page="page"
                    :total-pages="logPages"
                    :total-items="logRows.length"
                    :items-per-page="PER"
                    @change-page="page = $event"
                />
            </template>

            <!-- Schedule & templates -->
            <div
                v-else
                class="grid grid-cols-1 gap-x-10 gap-y-8 p-6 lg:grid-cols-2"
            >
                <div class="space-y-6">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-[14px] font-semibold text-slate-900">
                                {{ $t('Send reminders automatically') }}
                            </p>
                            <p class="mt-0.5 text-[12.5px] text-slate-500">
                                {{
                                    $t(
                                        'Each overdue tenant gets the template matching their days late, once per level.',
                                    )
                                }}
                            </p>
                        </div>
                        <button
                            type="button"
                            role="switch"
                            :aria-checked="reminderSettings.auto"
                            class="relative h-6 w-11 shrink-0 rounded-full transition"
                            :class="
                                reminderSettings.auto
                                    ? 'bg-bf-accent'
                                    : 'bg-slate-300'
                            "
                            @click="
                                reminderSettings.auto = !reminderSettings.auto
                            "
                        >
                            <span
                                class="absolute top-0.5 left-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform"
                                :class="
                                    reminderSettings.auto ? 'translate-x-5' : ''
                                "
                            />
                        </button>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label :class="labelCls">{{
                                $t('Friendly after')
                            }}</label>
                            <div class="relative">
                                <input
                                    v-model.number="
                                        reminderSettings.friendlyAfter
                                    "
                                    type="number"
                                    min="1"
                                    :class="inputCls"
                                    class="tabular-nums"
                                />
                            </div>
                        </div>
                        <div>
                            <label :class="labelCls">{{
                                $t('Firm after')
                            }}</label
                            ><input
                                v-model.number="reminderSettings.firmAfter"
                                type="number"
                                min="1"
                                :class="inputCls"
                                class="tabular-nums"
                            />
                        </div>
                        <div>
                            <label :class="labelCls">{{
                                $t('Final after')
                            }}</label
                            ><input
                                v-model.number="reminderSettings.finalAfter"
                                type="number"
                                min="1"
                                :class="inputCls"
                                class="tabular-nums"
                            />
                        </div>
                    </div>
                    <p class="-mt-3 text-[11.5px] text-slate-400">
                        {{ $t('Days late. For example 1 / 7 / 15.') }}
                    </p>
                    <div>
                        <label :class="labelCls">{{
                            $t('Default channels')
                        }}</label>
                        <div class="flex flex-wrap gap-5 pt-1">
                            <label
                                v-for="c in CHANNELS"
                                :key="c"
                                class="flex cursor-pointer items-center gap-2 text-[13px] text-slate-700"
                                ><input
                                    type="checkbox"
                                    class="bf-check"
                                    :checked="
                                        reminderSettings.channels.includes(c)
                                    "
                                    @change="toggleSettingChannel(c)"
                                />{{ c }}</label
                            >
                        </div>
                    </div>
                    <div class="border-t border-slate-200/70 pt-5">
                        <p class="text-[13px] text-slate-600">
                            {{
                                autoQueue.length
                                    ? $t(
                                          ':a invoice(s) are waiting for an automatic reminder.',
                                          { a: String(autoQueue.length) },
                                      )
                                    : $t('No automatic reminders are waiting.')
                            }}
                        </p>
                        <button
                            :class="btnGhost"
                            class="mt-3 !rounded-xl"
                            @click="runAuto"
                        >
                            <BellRing class="h-4 w-4" />{{
                                $t('Run automatic reminders now')
                            }}
                        </button>
                        <p
                            class="mt-3 text-[11.5px] leading-relaxed text-slate-400"
                        >
                            {{
                                $t(
                                    'Reminders are sent by SMS and email to the tenant. The server also sends automatic reminders every day to tenants who still owe money. WhatsApp is not connected yet.',
                                )
                            }}
                        </p>
                    </div>
                </div>
                <div class="space-y-5">
                    <div v-for="l in LEVELS" :key="l">
                        <div class="mb-1 flex items-center justify-between">
                            <label :class="labelCls" class="!mb-0">{{
                                l
                            }}</label
                            ><span
                                class="rounded-full px-2 py-0.5 text-[11px] font-medium"
                                :class="levelBadge[l]"
                                >{{
                                    l === 'Friendly'
                                        ? `${reminderSettings.friendlyAfter}d+`
                                        : l === 'Firm'
                                          ? `${reminderSettings.firmAfter}d+`
                                          : `${reminderSettings.finalAfter}d+`
                                }}</span
                            >
                        </div>
                        <textarea
                            v-model="reminderSettings.templates[l]"
                            rows="3"
                            :class="inputCls"
                            class="resize-none leading-relaxed"
                        />
                    </div>
                    <p class="text-[11.5px] text-slate-400">
                        {{ $t('Variables') }}:
                        <code class="rounded bg-slate-100 px-1"
                            >{tenant}</code
                        > <code class="rounded bg-slate-100 px-1"
                            >{shop}</code
                        > <code class="rounded bg-slate-100 px-1"
                            >{period}</code
                        > <code class="rounded bg-slate-100 px-1"
                            >{days}</code
                        > <code class="rounded bg-slate-100 px-1"
                            >{amount}</code
                        > <code class="rounded bg-slate-100 px-1"
                            >{invoice}</code
                        >
                    </p>
                </div>
            </div>
        </section>

        <!-- Bulk bar -->
        <Teleport to="body">
            <Transition name="bf-fade">
                <div
                    v-if="selected.size && tab === 'overdue'"
                    class="pointer-events-none fixed inset-x-0 bottom-8 z-40 flex justify-center px-5"
                >
                    <div
                        class="pointer-events-auto flex items-center gap-3 rounded-full bg-slate-900 py-1.5 pr-1.5 pl-5 text-white shadow-2xl"
                    >
                        <p class="text-[13px] tabular-nums">
                            <b>{{ selected.size }}</b> {{ $t('selected')
                            }}<span class="text-white/60">
                                ·
                                {{
                                    formatFCFA(
                                        selectedInvoices.reduce(
                                            (a, i) => a + balanceOf(i),
                                            0,
                                        ),
                                    )
                                }}</span
                            >
                        </p>
                        <div class="h-5 w-px bg-white/15" />
                        <button
                            class="h-8 rounded-xl bg-white px-4 text-[12.5px] font-medium text-slate-900 transition hover:bg-slate-100"
                            @click="openCompose(selectedInvoices)"
                        >
                            {{ $t('Send reminders') }}
                        </button>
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

            <!-- Compose -->
            <Transition name="bf-fade">
                <div
                    v-if="composeOpen"
                    class="fixed inset-0 z-[60] grid place-items-center bg-black/30 p-4 backdrop-blur-sm"
                    @click.self="composeOpen = false"
                >
                    <div
                        class="w-full max-w-lg rounded-2xl border border-slate-200 bg-bf-surface p-6 shadow-2xl"
                    >
                        <div class="flex items-start justify-between">
                            <div>
                                <h2 class="text-lg font-semibold">
                                    {{
                                        targets.length === 1
                                            ? $t('Remind :a', {
                                                  a: tenantName(targets[0]),
                                              })
                                            : $t('Remind :a tenants', {
                                                  a: String(targets.length),
                                              })
                                    }}
                                </h2>
                                <p class="text-sm text-slate-500">
                                    {{
                                        formatFCFA(
                                            targets.reduce(
                                                (a, i) => a + balanceOf(i),
                                                0,
                                            ),
                                        )
                                    }}
                                    {{ $t('overdue in total') }}
                                </p>
                            </div>
                            <button
                                type="button"
                                class="rounded-xl p-1.5 hover:bg-slate-100"
                                @click="composeOpen = false"
                            >
                                <X class="h-5 w-5" />
                            </button>
                        </div>
                        <div class="mt-5 space-y-4">
                            <div>
                                <label :class="labelCls">{{
                                    $t('Channels')
                                }}</label>
                                <div class="flex flex-wrap gap-5 pt-1">
                                    <label
                                        v-for="c in CHANNELS"
                                        :key="c"
                                        class="flex cursor-pointer items-center gap-2 text-[13px] text-slate-700"
                                        ><input
                                            type="checkbox"
                                            class="bf-check"
                                            :checked="channels.includes(c)"
                                            @change="toggleChannel(c)"
                                        />{{ c }}</label
                                    >
                                </div>
                            </div>
                            <div>
                                <label :class="labelCls">{{
                                    $t('Tone')
                                }}</label>
                                <select
                                    v-model="tone"
                                    :class="inputCls"
                                    @change="editing = false"
                                >
                                    <option value="auto">
                                        {{ $t('Automatic (by days late)') }}
                                    </option>
                                    <option
                                        v-for="l in LEVELS"
                                        :key="l"
                                        :value="l"
                                    >
                                        {{ l }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <label :class="labelCls">{{
                                    targets.length > 1
                                        ? $t(
                                              'Message preview (personalised for each tenant)',
                                          )
                                        : $t('Message')
                                }}</label>
                                <textarea
                                    v-model="custom"
                                    rows="4"
                                    :readonly="targets.length > 1"
                                    :class="inputCls"
                                    class="resize-none leading-relaxed"
                                    @input="editing = true"
                                />
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-2">
                            <button
                                class="!rounded-xl"
                                type="button"
                                :class="btnGhost"
                                @click="composeOpen = false"
                            >
                                {{ $t('Cancel') }}
                            </button>
                            <button
                                type="button"
                                :class="btnPrimary"
                                @click="send"
                            >
                                <Send class="h-4 w-4 !rounded-xl" />{{
                                    $t('Send')
                                }}
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>
