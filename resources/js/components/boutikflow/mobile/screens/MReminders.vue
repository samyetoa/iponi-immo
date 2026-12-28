<script setup lang="ts">
import {
    BellRing,
    Check,
    Phone,
    Search,
    Send,
    SlidersHorizontal,
    X,
} from '@lucide/vue';
import { computed, ref, toRef, watch } from 'vue';
import AvatarInitialsComponent from '../../AvatarInitialsComponent.vue';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import { openSheet, vibrate } from '../nav';
import { remF } from '../reminderFilters';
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
    sendReminders,
} from '../../reminders';
import type { Channel, Level } from '../../reminders';
import { formatDate } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

// Reminders = the desktop "Reminders" page: chase overdue tenants by SMS, email or WhatsApp, manually or on a schedule.
const { state, getTenantById, pushToast } = useBoutikFlowStore();
type Invoice = (typeof state.invoices)[number];

const TABS = [
    ['overdue', 'Overdue'],
    ['log', 'Sent log'],
    ['schedule', 'Schedule'],
] as const;
type Tab = (typeof TABS)[number][0];
const tab = ref<Tab>('overdue');
const q = ref('');
const PER = 8;
const page = ref(1);
const levelF = toRef(remF, 'level');
const remindedF = toRef(remF, 'reminded');
const activeFilters = computed(
    () => [levelF.value, remindedF.value].filter(Boolean).length,
);
function openFilters() {
    (document.activeElement as HTMLElement | null)?.blur();
    openSheet('ReminderFilterSheet');
}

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
const list = computed(() =>
    tab.value === 'log' ? logRows.value : filtered.value,
);
const total = computed(() => list.value.length);
const pages = computed(() => Math.max(1, Math.ceil(total.value / PER)));
const slice = computed(() =>
    list.value.slice((page.value - 1) * PER, page.value * PER),
);
const overdueRows = computed(() => slice.value as Invoice[]);
const logPageRows = computed(() => slice.value as typeof reminderLog);
const from = computed(() => (total.value ? (page.value - 1) * PER + 1 : 0));
const to = computed(() => Math.min(page.value * PER, total.value));
watch([tab, q, levelF, remindedF], () => {
    page.value = 1;
});
watch(pages, (n) => {
    if (page.value > n) page.value = n;
});
const goTo = (n: number) => {
    page.value = Math.min(Math.max(1, n), pages.value);
    vibrate(4);
    document
        .querySelector<HTMLElement>('.m-app .m-scroll')
        ?.scrollTo({ top: 0, behavior: 'smooth' });
};

// ── Stats (desktop strip) ──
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
const toggleSel = (id: string) => {
    const n = new Set(selected.value);
    n.has(id) ? n.delete(id) : n.add(id);
    selected.value = n;
    vibrate(6);
};
const selectedInvoices = computed(() =>
    overdue.value.filter((i) => selected.value.has(i.id)),
);

const compose = (ids: string[]) => {
    if (!ids.length)
        return pushToast(
            'No overdue invoices',
            'Nothing to remind right now',
            'indigo',
        );
    openSheet('ComposeReminderSheet', { invoiceIds: ids });
};
const remindAll = () =>
    compose(
        (selectedInvoices.value.length
            ? selectedInvoices.value
            : overdue.value
        ).map((i) => i.id),
    );

// ── Schedule ──
const autoQueue = computed(() => dueForAuto(state.invoices));
const runAuto = () => {
    const n = sendReminders(autoQueue.value, getTenantById, {
        by: 'Automatic',
    });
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

const LEVEL_STYLE: Record<Level, { color: string; bg: string }> = {
    Friendly: { color: '#0369a1', bg: '#e0f2fe' },
    Firm: { color: '#b45309', bg: '#fef3c7' },
    'Final notice': { color: '#be123c', bg: '#ffe4e6' },
};
const field =
    'h-12 w-full rounded-xl bg-[#e9eaee] px-4 text-[16px] outline-none transition-colors focus:bg-[#e1e3e8] tabular-nums';
const label = 'mb-1.5 block text-[13px] font-medium text-[#44474e]';
</script>

<template>
    <MPage :title="$t('Reminders')">
        <!-- Search (hidden on the schedule tab) -->
        <div v-if="tab !== 'schedule'" class="px-4">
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
                    :placeholder="$t('Tenant, shop, invoice…')"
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
                    v-if="tab === 'overdue'"
                    type="button"
                    data-no-ripple
                    class="relative -mr-1.5 grid size-9 shrink-0 place-items-center rounded-lg transition active:bg-black/10"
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

        <!-- Tabs -->
        <div role="tablist" class="mt-3 flex border-b border-[#e5e5e5]">
            <button
                v-for="t in TABS"
                :key="t[0]"
                role="tab"
                :aria-selected="tab === t[0]"
                class="m-ripple relative h-12 flex-1 px-2 text-[14px] font-medium whitespace-nowrap transition-colors"
                :class="tab === t[0] ? 'text-[#0071e3]' : 'text-[#737373]'"
                @click="tab = t[0]"
            >
                {{ $t(t[1])
                }}<span
                    v-if="t[0] !== 'schedule'"
                    class="ml-1.5 text-[12px] tabular-nums"
                    :class="tab === t[0] ? 'text-[#0071e3]' : 'text-[#a3a3a3]'"
                    >{{
                        t[0] === 'overdue' ? overdue.length : reminderLog.length
                    }}</span
                >
                <i
                    v-if="tab === t[0]"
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
                    >{{ $t('Overdue balance') }}
                    <b class="font-semibold text-[#ef4444] tabular-nums">{{
                        formatFCFA(overdueTotal)
                    }}</b></span
                >
                <span
                    >{{ $t(':a tenants', { a: String(tenantsOverdue) }) }} ·
                    {{ $t(':a invoices', { a: String(overdue.length) }) }}</span
                >
                <span
                    v-if="tab === 'overdue'"
                    class="flex basis-full flex-wrap gap-x-3"
                >
                    <span
                        :class="
                            neverReminded ? 'font-medium text-[#d97706]' : ''
                        "
                        >{{ neverReminded }} {{ $t('never reminded') }}</span
                    >
                    <span :class="finals ? 'font-medium text-[#e11d48]' : ''"
                        >{{ finals }} {{ $t('final notices due') }}</span
                    >
                    <span>{{ sentCount }} {{ $t('reminders sent') }}</span>
                </span>
            </div>

            <!-- ── Overdue tenants ── -->
            <template v-if="tab === 'overdue'">
                <div v-if="overdueRows.length" class="flex flex-col gap-2.5">
                    <article
                        v-for="i in overdueRows"
                        :key="i.id"
                        class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                        :class="
                            selected.has(i.id) ? 'ring-2 ring-[#0071e3]' : ''
                        "
                    >
                        <div class="px-3.5 pt-3 pb-3">
                            <div class="flex items-start gap-3">
                                <button
                                    data-no-ripple
                                    class="grid size-10 shrink-0 place-items-center rounded-full"
                                    :aria-label="$t('Select')"
                                    :aria-pressed="selected.has(i.id)"
                                    @click="toggleSel(i.id)"
                                >
                                    <span
                                        v-if="selected.has(i.id)"
                                        class="grid size-10 place-items-center rounded-full bg-[#0071e3] text-white"
                                        ><Check :size="20" :stroke-width="2.6"
                                    /></span>
                                    <AvatarInitialsComponent
                                        v-else
                                        :name="tenantName(i)"
                                        size="md"
                                        variant="soft"
                                    />
                                </button>
                                <div class="min-w-0 flex-1">
                                    <p
                                        class="text-[15px] leading-5 font-bold break-words"
                                    >
                                        {{ tenantName(i) }}
                                    </p>
                                    <p
                                        v-if="getTenantById(i.tenantId)?.phone"
                                        class="mt-0.5 flex items-center gap-1 text-[12px] text-[#737373] tabular-nums"
                                    >
                                        <Phone :size="12" />{{
                                            getTenantById(i.tenantId)?.phone
                                        }}
                                    </p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p
                                        class="text-[15px] leading-5 font-bold tabular-nums"
                                    >
                                        {{ formatFCFA(balanceOf(i)) }}
                                    </p>
                                    <span
                                        class="mt-0.5 inline-block rounded-full px-2 py-px text-[11px] font-bold"
                                        :style="{
                                            color: LEVEL_STYLE[levelOf(i)]
                                                .color,
                                            background:
                                                LEVEL_STYLE[levelOf(i)].bg,
                                        }"
                                        >{{ $t(levelOf(i)) }}</span
                                    >
                                </div>
                            </div>

                            <div
                                class="mt-2.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12.5px] text-[#737373]"
                            >
                                <b
                                    class="rounded-md bg-[#f0f0f2] px-1.5 text-[11.5px] font-semibold text-[#171717] tabular-nums"
                                    >{{ i.shopCode }}</b
                                >
                                <span class="tabular-nums"
                                    >{{ i.invoiceNumber }} ·
                                    {{ i.periodLabel }}</span
                                >
                                <span
                                    class="font-semibold text-[#ef4444] tabular-nums"
                                    >{{ i.daysLate }}d {{ $t('late') }}</span
                                >
                            </div>

                            <div
                                class="mt-3 flex items-center justify-between gap-2 border-t border-[#f0f0f2] pt-2.5"
                            >
                                <p
                                    class="min-w-0 text-[12px] leading-4 text-[#737373]"
                                >
                                    <template v-if="lastReminder(i.id)"
                                        ><span
                                            class="block text-[#171717] tabular-nums"
                                            >{{ $t('Last reminder') }} ·
                                            {{
                                                formatDate(
                                                    lastReminder(i.id)!.sentAt,
                                                )
                                            }}</span
                                        ><span class="tabular-nums"
                                            >{{
                                                $t(lastReminder(i.id)!.level)
                                            }}
                                            ·
                                            {{
                                                remindersFor(i.id).length
                                            }}×</span
                                        ></template
                                    >
                                    <span
                                        v-else
                                        class="font-medium text-[#d97706]"
                                        >{{ $t('Never reminded') }}</span
                                    >
                                </p>
                                <button
                                    data-no-ripple
                                    class="flex h-10 shrink-0 items-center gap-1.5 rounded-xl bg-[#0071e3]/10 px-4 text-[13.5px] font-semibold text-[#0071e3] transition-colors active:bg-[#0071e3]/20"
                                    @click="compose([i.id])"
                                >
                                    <Send :size="15" />{{ $t('Remind') }}
                                </button>
                            </div>
                        </div>
                    </article>
                </div>

                <div
                    v-else
                    class="grid place-items-center gap-1 px-8 py-14 text-center"
                >
                    <span
                        class="mb-2 grid size-12 place-items-center rounded-full bg-white shadow-[0_1px_2px_rgba(0,0,0,.06)]"
                        ><Check :size="22" class="text-[#16a34a]"
                    /></span>
                    <p class="text-[16px] font-bold">
                        {{
                            overdue.length
                                ? $t('No overdue tenants match your filters.')
                                : $t(
                                      'No overdue tenants. Everyone is up to date.',
                                  )
                        }}
                    </p>
                </div>
            </template>

            <!-- ── Sent log ── -->
            <template v-else-if="tab === 'log'">
                <div v-if="logPageRows.length" class="flex flex-col gap-2.5">
                    <article
                        v-for="r in logPageRows"
                        :key="r.id"
                        class="rounded-2xl bg-white px-3.5 py-3 shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p
                                    class="text-[15px] leading-5 font-bold break-words"
                                >
                                    {{ r.tenantName }}
                                </p>
                                <p
                                    class="mt-0.5 text-[12.5px] text-[#737373] tabular-nums"
                                >
                                    {{ r.shopCode }} · {{ r.invoiceNumber }}
                                </p>
                            </div>
                            <div class="shrink-0 text-right">
                                <p
                                    class="text-[14.5px] leading-5 font-bold tabular-nums"
                                >
                                    {{ formatFCFA(r.amount) }}
                                </p>
                                <span
                                    class="mt-0.5 inline-block rounded-full px-2 py-px text-[11px] font-bold"
                                    :style="{
                                        color: LEVEL_STYLE[r.level].color,
                                        background: LEVEL_STYLE[r.level].bg,
                                    }"
                                    >{{ $t(r.level) }}</span
                                >
                            </div>
                        </div>
                        <p
                            class="mt-2 line-clamp-2 text-[12.5px] leading-5 text-[#737373]"
                        >
                            {{ r.message }}
                        </p>
                        <p
                            class="mt-2 flex items-center justify-between border-t border-[#f0f0f2] pt-2 text-[12px] text-[#737373] tabular-nums"
                        >
                            <span
                                >{{ formatDate(r.sentAt) }} ·
                                {{ r.channel }}</span
                            ><span>{{ $t('By') }} {{ r.by }}</span>
                        </p>
                    </article>
                </div>
                <div
                    v-else
                    class="grid place-items-center gap-1 px-8 py-14 text-center"
                >
                    <span
                        class="mb-2 grid size-12 place-items-center rounded-full bg-white shadow-[0_1px_2px_rgba(0,0,0,.06)]"
                        ><Send :size="22" class="text-[#737373]"
                    /></span>
                    <p class="text-[16px] font-bold">
                        {{ $t('No reminders sent yet.') }}
                    </p>
                </div>
            </template>

            <!-- ── Schedule & templates ── -->
            <div v-else class="space-y-4">
                <div
                    class="rounded-2xl bg-white p-4 shadow-[0_1px_2px_rgba(0,0,0,.05)]"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-[15px] font-semibold">
                                {{ $t('Send reminders automatically') }}
                            </p>
                            <p
                                class="mt-0.5 text-[12.5px] leading-5 text-[#737373]"
                            >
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
                            class="relative h-8 w-14 shrink-0 rounded-full transition-colors"
                            :class="
                                reminderSettings.auto
                                    ? 'bg-[#0071e3]'
                                    : 'bg-[#c9cbd1]'
                            "
                            @click="
                                reminderSettings.auto = !reminderSettings.auto;
                                vibrate(8);
                            "
                        >
                            <span
                                class="absolute top-1 left-1 size-6 rounded-full bg-white shadow transition-transform"
                                :class="
                                    reminderSettings.auto ? 'translate-x-6' : ''
                                "
                            />
                        </button>
                    </div>

                    <div class="mt-4 grid grid-cols-3 gap-2.5">
                        <div>
                            <label :class="label">{{
                                $t('Friendly after')
                            }}</label
                            ><input
                                v-model.number="reminderSettings.friendlyAfter"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                :class="field"
                            />
                        </div>
                        <div>
                            <label :class="label">{{ $t('Firm after') }}</label
                            ><input
                                v-model.number="reminderSettings.firmAfter"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                :class="field"
                            />
                        </div>
                        <div>
                            <label :class="label">{{ $t('Final after') }}</label
                            ><input
                                v-model.number="reminderSettings.finalAfter"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                :class="field"
                            />
                        </div>
                    </div>
                    <p class="mt-1.5 text-[12px] text-[#737373]">
                        {{ $t('Days late. For example 1 / 7 / 15.') }}
                    </p>

                    <p :class="label" class="mt-4">
                        {{ $t('Default channels') }}
                    </p>
                    <div class="grid grid-cols-3 gap-2">
                        <button
                            v-for="c in CHANNELS"
                            :key="c"
                            type="button"
                            class="min-h-11 rounded-xl px-1.5 text-[13.5px] font-semibold transition"
                            :class="
                                reminderSettings.channels.includes(c)
                                    ? 'bg-[#0071e3]/10 text-[#0071e3] shadow-[inset_0_0_0_1.5px_#0071e3]'
                                    : 'bg-white shadow-[0_0_0_1px_rgba(0,0,0,.08)]'
                            "
                            @click="toggleSettingChannel(c)"
                        >
                            {{ c }}
                        </button>
                    </div>

                    <div class="mt-4 border-t border-[#f0f0f2] pt-4">
                        <p class="text-[13px] text-[#44474e]">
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
                            class="m-ripple mt-3 flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-white text-[14px] font-semibold text-[#0071e3] shadow-[0_0_0_1px_rgba(0,0,0,.1)]"
                            @click="runAuto"
                        >
                            <BellRing :size="17" />{{
                                $t('Run automatic reminders now')
                            }}
                        </button>
                        <p
                            class="mt-3 text-[11.5px] leading-relaxed text-[#a3a3a3]"
                        >
                            {{
                                $t(
                                    'Reminders are sent by SMS and email to the tenant. The server also sends automatic reminders every day to tenants who still owe money. WhatsApp is not connected yet.',
                                )
                            }}
                        </p>
                    </div>
                </div>

                <div
                    class="space-y-4 rounded-2xl bg-white p-4 shadow-[0_1px_2px_rgba(0,0,0,.05)]"
                >
                    <div v-for="l in LEVELS" :key="l">
                        <div class="mb-1.5 flex items-center justify-between">
                            <label
                                class="text-[13px] font-medium text-[#44474e]"
                                :for="`tpl-${l}`"
                                >{{ $t(l) }}</label
                            >
                            <span
                                class="rounded-full px-2 py-px text-[11px] font-bold tabular-nums"
                                :style="{
                                    color: LEVEL_STYLE[l].color,
                                    background: LEVEL_STYLE[l].bg,
                                }"
                                >{{
                                    l === 'Friendly'
                                        ? reminderSettings.friendlyAfter
                                        : l === 'Firm'
                                          ? reminderSettings.firmAfter
                                          : reminderSettings.finalAfter
                                }}d+</span
                            >
                        </div>
                        <textarea
                            :id="`tpl-${l}`"
                            v-model="reminderSettings.templates[l]"
                            rows="4"
                            class="w-full resize-none rounded-xl bg-[#e9eaee] px-4 py-3 text-[15px] leading-relaxed transition-colors outline-none focus:bg-[#e1e3e8]"
                        />
                    </div>
                    <p class="text-[12px] leading-5 text-[#737373]">
                        {{ $t('Variables') }}:
                        <code class="rounded bg-[#f0f0f2] px-1"
                            >{tenant}</code
                        > <code class="rounded bg-[#f0f0f2] px-1"
                            >{shop}</code
                        > <code class="rounded bg-[#f0f0f2] px-1"
                            >{period}</code
                        > <code class="rounded bg-[#f0f0f2] px-1"
                            >{days}</code
                        > <code class="rounded bg-[#f0f0f2] px-1"
                            >{amount}</code
                        > <code class="rounded bg-[#f0f0f2] px-1"
                            >{invoice}</code
                        >
                    </p>
                </div>
            </div>

            <MPager
                v-if="tab !== 'schedule' && total > PER"
                :page="page"
                :pages="pages"
                :from="from"
                :to="to"
                :total="total"
                @go="goTo"
            />
        </section>

        <!-- Floating action: remind selected / all overdue -->
        <template v-if="tab === 'overdue' && overdue.length" #bottom>
            <div class="pointer-events-none flex justify-end px-4 pb-4">
                <button
                    data-no-ripple
                    class="pointer-events-auto relative grid size-14 place-items-center rounded-full bg-[#0071e3] text-white shadow-[0_1px_3px_rgba(0,0,0,.3),0_4px_8px_3px_rgba(0,0,0,.15)] transition-colors active:bg-[#0062c4]"
                    :aria-label="
                        selectedInvoices.length
                            ? $t('Remind :a selected', {
                                  a: String(selectedInvoices.length),
                              })
                            : $t('Remind all overdue')
                    "
                    @click="remindAll"
                >
                    <Send :size="24" :stroke-width="2" />
                    <span
                        v-if="selectedInvoices.length"
                        class="absolute top-1 right-1 grid h-[18px] min-w-[18px] place-items-center rounded-full bg-white px-1 text-[11px] leading-none font-bold text-[#0071e3] tabular-nums"
                        >{{ selectedInvoices.length }}</span
                    >
                </button>
            </div>
        </template>
    </MPage>
</template>
