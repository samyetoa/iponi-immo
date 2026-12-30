<script setup lang="ts">
import { tr } from '@/lib/locale';
import { trans, transChoice } from 'laravel-vue-i18n';
import {
    ChevronDown,
    Download,
    Search,
    SlidersHorizontal,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import MPage from '../MPage.vue';
import MPager from '../MPager.vue';
import { activityF } from '../activityFilters';
import { openSheet, push, vibrate } from '../nav';
import {
    ACT_KINDS,
    actColor,
    actLabel,
    useActivityEvents,
} from './activityData';
import type { ActEv, ActKind } from './activityData';
import { TODAY, daysBetween, formatDate } from '../../shared';
import { formatFCFA, useBoutikFlowStore } from '../../useBoutikFlowStore';

const { state, getTenantById, pushToast } = useBoutikFlowStore();
const events = useActivityEvents();
const q = ref('');
const PER = 8;
const page = ref(1);
const expanded = ref<string | null>(null);
const key = (e: ActEv) => `${e.kind}|${e.ref}|${e.at}`;

const activeFilters = computed(
    () =>
        [activityF.tenant, activityF.shop, activityF.from, activityF.to].filter(
            Boolean,
        ).length,
);
const filtered = computed(() => {
    const s = q.value.trim().toLowerCase();
    return events.value.filter(
        (e) =>
            (activityF.kind === 'all' || e.kind === activityF.kind) &&
            (!activityF.tenant || e.who === activityF.tenant) &&
            (!activityF.shop || e.shop === activityF.shop) &&
            (!activityF.from || e.at.slice(0, 10) >= activityF.from) &&
            (!activityF.to || e.at.slice(0, 10) <= activityF.to) &&
            (!s ||
                `${e.title} ${e.who} ${e.shop} ${e.ref}`
                    .toLowerCase()
                    .includes(s)),
    );
});
const total = computed(() => filtered.value.length);
const pages = computed(() => Math.max(1, Math.ceil(total.value / PER)));
const rows = computed(() =>
    filtered.value.slice((page.value - 1) * PER, page.value * PER),
);
const from = computed(() => (total.value ? (page.value - 1) * PER + 1 : 0));
const to = computed(() => Math.min(page.value * PER, total.value));
watch(
    [
        q,
        () => activityF.kind,
        () => activityF.tenant,
        () => activityF.shop,
        () => activityF.from,
        () => activityF.to,
    ],
    () => {
        page.value = 1;
        expanded.value = null;
    },
);
watch(pages, (n) => {
    if (page.value > n) page.value = n;
});
const goTo = (n: number) => {
    page.value = Math.min(Math.max(1, n), pages.value);
    expanded.value = null;
    vibrate(4);
    document
        .querySelector<HTMLElement>('.m-app .m-scroll')
        ?.scrollTo({ top: 0, behavior: 'smooth' });
};
const reset = () => {
    q.value =
        activityF.tenant =
        activityF.shop =
        activityF.from =
        activityF.to =
            '';
    activityF.kind = 'all';
};

const count = (k: ActKind) => events.value.filter((e) => e.kind === k).length;
const within = (days: number) =>
    events.value.filter((e) => {
        const n = daysBetween(e.at, TODAY);
        return n >= 0 && n <= days;
    }).length;
const collected = computed(() =>
    events.value
        .filter((e) => e.kind === 'payment')
        .reduce((a, e) => a + (e.amount ?? 0), 0),
);
const toggle = (e: ActEv) => {
    vibrate(4);
    expanded.value = expanded.value === key(e) ? null : key(e);
};
const ago = (iso: string) => {
    const n = daysBetween(iso, TODAY);
    return n === 0
        ? trans('today')
        : n > 0
          ? transChoice(':a day ago|:a days ago', n, { a: String(n) })
          : transChoice('in :a day|in :a days', -n, { a: String(-n) });
};
const related = (e: ActEv) =>
    events.value
        .filter((x) => x.shop === e.shop && key(x) !== key(e))
        .slice(0, 4);
const tenantTotals = (e: ActEv) => {
    const inv = state.invoices.filter(
        (i) => {
            const t = getTenantById(i.tenantId);
            // Older log lines name the company.
            return !!t && [t.contactName, t.businessName].includes(e.who);
        },
    );
    const due = inv.reduce((a, i) => a + i.amountDue, 0);
    const paid = inv.reduce((a, i) => a + i.amountPaid, 0);
    return {
        due,
        paid,
        pct: due ? Math.min(100, Math.round((paid / due) * 100)) : 0,
    };
};

const exportCsv = () => {
    const csv = [
        ['Date', 'Type', 'Event', 'Tenant', 'Shop', 'Amount', 'Reference'],
        ...filtered.value.map((e) => [
            e.at,
            actLabel(e.kind),
            e.title,
            e.who,
            e.shop,
            e.amount ?? '',
            e.ref,
        ]),
    ]
        .map((r) => r.map((c) => `"${tr(c)}"`).join(','))
        .join('\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv' }));
    a.download = 'boutikflow-activity.csv';
    a.click();
    pushToast('Activity exported', 'boutikflow-activity.csv', 'indigo');
};
function openFilters() {
    (document.activeElement as HTMLElement | null)?.blur();
    openSheet('ActivityFilterSheet');
}
</script>

<template>
    <MPage :title="$t('Activity log')">
        <template #trailing>
            <button
                class="grid size-10 place-items-center rounded-full active:bg-black/10"
                :aria-label="$t('Export')"
                @click="exportCsv"
            >
                <Download :size="22" :stroke-width="2.1" />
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
                    :placeholder="$t('Tenant, shop, reference…')"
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

        <div
            role="tablist"
            class="no-scrollbar mt-3 flex overflow-x-auto border-b border-[#e5e5e5]"
        >
            <button
                v-for="k in [
                    { k: 'all', label: 'All', color: '' },
                    ...ACT_KINDS,
                ]"
                :key="k.k"
                role="tab"
                :aria-selected="activityF.kind === k.k"
                class="m-ripple relative flex h-12 shrink-0 items-center gap-1.5 px-4 text-[14px] font-medium whitespace-nowrap transition-colors"
                :class="
                    activityF.kind === k.k ? 'text-[#0071e3]' : 'text-[#737373]'
                "
                @click="activityF.kind = k.k"
            >
                <i
                    v-if="k.color"
                    class="size-2 rounded-full"
                    :style="{ background: k.color }"
                />{{ $t(k.label)
                }}<span
                    class="text-[12px] tabular-nums"
                    :class="
                        activityF.kind === k.k
                            ? 'text-[#0071e3]'
                            : 'text-[#a3a3a3]'
                    "
                    >{{
                        k.k === 'all' ? events.length : count(k.k as ActKind)
                    }}</span
                >
                <i
                    v-if="activityF.kind === k.k"
                    class="absolute inset-x-3 bottom-0 h-[3px] rounded-t-full bg-[#0071e3]"
                />
            </button>
        </div>

        <section class="px-4 pt-3">
            <div
                class="flex h-2 w-full overflow-hidden rounded-full bg-[#e5e5e5]"
            >
                <button
                    v-for="k in ACT_KINDS"
                    :key="k.k"
                    type="button"
                    class="h-full transition-opacity"
                    :aria-label="$t(k.label)"
                    :style="{
                        background: k.color,
                        width:
                            Math.max(
                                events.length
                                    ? (count(k.k) / events.length) * 100
                                    : 0,
                                1,
                            ) + '%',
                    }"
                    :class="
                        activityF.kind !== 'all' && activityF.kind !== k.k
                            ? 'opacity-25'
                            : ''
                    "
                    @click="
                        activityF.kind = activityF.kind === k.k ? 'all' : k.k
                    "
                />
            </div>
            <div
                class="flex flex-wrap items-baseline justify-between gap-x-3 pt-2 pb-2 text-[12.5px] text-[#737373]"
            >
                <span class="tabular-nums"
                    >{{ events.length }} {{ $t('events') }} · {{ within(30) }}
                    {{ $t('last 30 days') }}</span
                >
                <span
                    >{{ $t('Collected in log') }}
                    <b class="font-semibold text-[#65a30d] tabular-nums">{{
                        formatFCFA(collected)
                    }}</b></span
                >
            </div>

            <div v-if="rows.length" class="flex flex-col gap-2">
                <article
                    v-for="e in rows"
                    :key="key(e)"
                    class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(0,0,0,.05),0_4px_12px_-8px_rgba(0,0,0,.14)]"
                >
                    <button
                        class="m-ripple block w-full px-3.5 py-3 text-left active:bg-black/[.03]"
                        :aria-expanded="expanded === key(e)"
                        @click="toggle(e)"
                    >
                        <span class="flex items-center gap-3">
                            <i
                                class="size-2.5 shrink-0 rounded-full"
                                :style="{ background: actColor(e.kind) }"
                            />
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-[15px] leading-5 font-bold"
                                    >{{ $t(e.title) }}</span
                                >
                                <span
                                    class="block truncate text-[12.5px] text-[#737373]"
                                    >{{ $tr(e.who) }}</span
                                >
                            </span>
                            <span class="flex shrink-0 flex-col items-end">
                                <b
                                    class="text-[14px] leading-5 tabular-nums"
                                    :style="{
                                        color:
                                            e.kind === 'payment'
                                                ? '#65a30d'
                                                : e.kind === 'overdue'
                                                  ? '#ef4444'
                                                  : undefined,
                                    }"
                                    >{{
                                        e.amount
                                            ? (e.kind === 'payment'
                                                  ? '+ '
                                                  : '') + formatFCFA(e.amount)
                                            : '—'
                                    }}</b
                                >
                                <span
                                    class="text-[11.5px] text-[#737373] tabular-nums"
                                    >{{ formatDate(e.at) }}</span
                                >
                            </span>
                        </span>
                        <span
                            class="mt-2.5 flex items-center gap-2 border-t border-[#f0f0f2] pt-2 text-[12px] text-[#737373]"
                        >
                            <b
                                class="rounded-md bg-[#f0f0f2] px-1.5 text-[11.5px] font-semibold text-[#171717] tabular-nums"
                                >{{ e.shop }}</b
                            >
                            <span
                                class="min-w-0 flex-1 truncate tabular-nums"
                                >{{ e.ref }}</span
                            >
                            <ChevronDown
                                :size="16"
                                class="shrink-0 transition-transform"
                                :class="expanded === key(e) ? 'rotate-180' : ''"
                            />
                        </span>
                    </button>

                    <div
                        v-if="expanded === key(e)"
                        class="space-y-3 border-t border-[#f0f0f2] bg-[#fafafb] px-3.5 py-3 text-[12.5px]"
                    >
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                            <div>
                                <dt class="text-[#737373]">{{ $t('Type') }}</dt>
                                <dd
                                    class="flex items-center gap-1.5 font-medium"
                                >
                                    <i
                                        class="size-2 rounded-full"
                                        :style="{
                                            background: actColor(e.kind),
                                        }"
                                    />{{ $t(actLabel(e.kind)) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">
                                    {{ $t('Reference') }}
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ e.ref }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">{{ $t('Date') }}</dt>
                                <dd class="font-medium tabular-nums">
                                    {{ formatDate(e.at) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">{{ $t('When') }}</dt>
                                <dd class="font-medium">{{ $t(ago(e.at)) }}</dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">{{ $t('Shop') }}</dt>
                                <dd class="font-medium tabular-nums">
                                    {{ e.shop }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[#737373]">
                                    {{ $t('Amount') }}
                                </dt>
                                <dd class="font-semibold tabular-nums">
                                    {{ e.amount ? formatFCFA(e.amount) : '—' }}
                                </dd>
                            </div>
                        </dl>
                        <p class="text-[12px] leading-snug text-[#737373]">
                            {{
                                e.kind === 'payment'
                                    ? $t('Settled and receipted.')
                                    : e.kind === 'overdue'
                                      ? $t(
                                            'Awaiting payment past its due date.',
                                        )
                                      : e.kind === 'due'
                                        ? $t('Issued and awaiting payment.')
                                        : $t('Lease began on this date.')
                            }}
                        </p>
                        <div>
                            <p
                                class="mb-1 text-[11px] font-semibold tracking-wide text-[#737373] uppercase"
                            >
                                {{ $t('Tenant account') }} · {{ $tr(e.who) }}
                            </p>
                            <div class="flex justify-between">
                                <span class="text-[#737373]">{{
                                    $t('Billed')
                                }}</span
                                ><b class="tabular-nums">{{
                                    formatFCFA(tenantTotals(e).due)
                                }}</b>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-[#737373]">{{
                                    $t('Paid')
                                }}</span
                                ><b class="tabular-nums">{{
                                    formatFCFA(tenantTotals(e).paid)
                                }}</b>
                            </div>
                            <div class="mt-1.5 h-1.5 rounded-full bg-[#e5e5e5]">
                                <div
                                    class="h-full rounded-full bg-[#0071e3]"
                                    :style="{
                                        width: tenantTotals(e).pct + '%',
                                    }"
                                />
                            </div>
                            <p class="mt-1 text-[11.5px] text-[#737373]">
                                {{
                                    $t(':a% collected', {
                                        a: String(tenantTotals(e).pct),
                                    })
                                }}
                            </p>
                        </div>
                        <div>
                            <p
                                class="mb-1 text-[11px] font-semibold tracking-wide text-[#737373] uppercase"
                            >
                                {{ $t('History · :a', { a: String(e.shop) }) }}
                            </p>
                            <p v-if="!related(e).length" class="text-[#737373]">
                                {{ $t('Nothing else recorded.') }}
                            </p>
                            <div
                                v-for="(r, i) in related(e)"
                                :key="i"
                                class="flex items-start gap-2 py-1"
                            >
                                <i
                                    class="mt-1.5 size-1.5 shrink-0 rounded-full"
                                    :style="{ background: actColor(r.kind) }"
                                />
                                <span class="min-w-0 flex-1"
                                    ><span class="flex justify-between gap-2"
                                        ><b class="font-medium">{{
                                            $t(r.title)
                                        }}</b
                                        ><span
                                            class="shrink-0 text-[11px] text-[#737373]"
                                            >{{ formatDate(r.at) }}</span
                                        ></span
                                    ><span class="text-[11.5px] text-[#737373]"
                                        >{{ $tr(r.who)
                                        }}<template v-if="r.amount">
                                            ·
                                            {{ formatFCFA(r.amount) }}</template
                                        ></span
                                    ></span
                                >
                            </div>
                        </div>
                        <button
                            v-if="e.receiptId"
                            class="m-ripple h-10 w-full rounded-xl bg-[#0071e3] text-[13.5px] font-semibold text-white"
                            @click="push('MReceiptDetail', { id: e.receiptId })"
                        >
                            {{ $t('Open receipt') }}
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
                    {{ $t('No activity matches your filters.') }}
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
    </MPage>
</template>
